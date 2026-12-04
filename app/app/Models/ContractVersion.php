<?php

namespace App\Models;

use LogicException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Carbon\CarbonInterface;
use App\Services\Sealing;
use App\Enums\PrdVersionStatus;
use App\Enums\DocumentType;
use App\Enums\ClauseSource;
use App\Enums\ApprovalParty;
use App\Enums\ContractVersionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['contract_id', 'version', 'number', 'status', 'prd_version_id', 'prd_chain_hash', 'draft_data', 'revision_note', 'sent_at', 'payload_json', 'content_sha256', 'prev_chain_hash', 'chain_hash', 'pdf_file_id', 'sealed_at'])]
class ContractVersion extends Model
{
    use HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => ContractVersionStatus::class,
            'payload_json' => 'array',
            'draft_data' => 'array',
            'sent_at' => 'datetime',
            'sealed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }

    /**
     * The PRD that is Lampiran A today: the latest sealed revision, since a sealed revision approved by the PIC
     * replaces the attachment without an amendment (PSL-03).
     */
    public function effectivePrdVersion(): ?PrdVersion
    {
        return $this->contract->project->latestSealedPrdVersion() ?? $this->prdVersion;
    }

    /**
     * True when the PRD was revised and sealed after this sealed contract referenced it.
     */
    public function hasNewerPrd(): bool
    {
        $effective = $this->effectivePrdVersion();

        return $this->status === ContractVersionStatus::Tersegel && $effective !== null && $effective->getKey() !== $this->prd_version_id;
    }

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function prdVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'prd_version_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    /**
     * @return HasMany<ContractClause, $this>
     */
    public function contractClauses(): HasMany
    {
        return $this->hasMany(ContractClause::class, 'contract_version_id');
    }

    /**
     * @return HasMany<Baseline, $this>
     */
    public function baselines(): HasMany
    {
        return $this->hasMany(Baseline::class, 'contract_version_id');
    }

    public const ConsentText = 'Saya telah membaca seluruh isi Perjanjian ini beserta Lampiran A (PRD) yang dirujuk, dan menyetujuinya atas nama pihak yang saya wakili. Persetujuan ini mengikat isi dokumen sesuai kode hash yang tertera.';

    /**
     * Sealed versions are frozen: nothing changes except being marked as replaced by an amendment (AC-M10-09).
     */
    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            $sealed = $version->getOriginal('status') === ContractVersionStatus::Tersegel
                || $version->getOriginal('status') === ContractVersionStatus::Tersegel->value;

            if ($sealed && array_diff(array_keys($version->getDirty()), ['status', 'updated_at']) !== []) {
                throw new LogicException('Kontrak tersegel tidak bisa diubah. Buat amandemen.');
            }
        });
    }

    /**
     * @return MorphMany<Approval, $this>
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    /**
     * @return MorphMany<Approval, $this>
     */
    public function validApprovals(): MorphMany
    {
        return $this->approvals()->whereNull('revoked_at')->where('content_sha256', $this->content_sha256 ?? '');
    }

    public function picApproval(): ?Approval
    {
        return $this->validApprovals()->where('party', ApprovalParty::Pic)->with('pic')->first();
    }

    public function isEditable(): bool
    {
        return $this->status === ContractVersionStatus::Draf;
    }

    public function isAmendment(): bool
    {
        return $this->version > 1;
    }

    /**
     * Start the project's contract from the clause library, tied to the latest sealed PRD (AC-M10-03).
     */
    public static function startFor(Project $project): self
    {
        $prd = $project->latestSealedPrdVersion();

        throw_if($prd === null, ValidationException::withMessages(['contract' => 'PRD harus disegel dulu sebelum membuat kontrak.']));
        throw_if($project->contract() !== null, ValidationException::withMessages(['contract' => 'Proyek ini sudah punya kontrak. Gunakan amandemen untuk perubahan.']));

        Clause::ensureDefaults();

        return DB::transaction(function () use ($project, $prd): self {
            $contract = $project->contracts()->create(['template_code' => 'pks-standar']);
            $client = $project->client;
            $pic = $project->pics()->wherePivotNull('revoked_at')->first();

            $version = $contract->contractVersions()->create([
                'version' => 1,
                'status' => ContractVersionStatus::Draf,
                'prd_version_id' => $prd->getKey(),
                'prd_chain_hash' => (string) $prd->chain_hash,
                'draft_data' => [
                    'client_name' => $client->name,
                    'client_representative' => $pic?->name,
                    'client_title' => null,
                    'client_address' => $client->address,
                    'city' => ((array) Setting::get(Setting::ContractDefaults))['city'] ?? null,
                ],
            ]);

            foreach (Clause::query()->with('currentVersion')->orderBy('code')->get() as $position => $clause) {
                $version->contractClauses()->create([
                    'clause_version_id' => $clause->current_version_id,
                    'position' => $position + 1,
                    'rendered_text' => '',
                    'source' => ClauseSource::Pustaka,
                    'needs_lawyer_review' => $clause->needsLawyerReview(),
                ]);
            }

            $contract->update(['current_version_id' => $version->getKey()]);

            return $version;
        });
    }

    /**
     * An optional clause may be dropped freely; a required one only with a recorded reason (AC-M10-02).
     */
    public function setClauseUsed(ContractClause $clause, bool $used, ?string $reason = null): void
    {
        throw_unless($this->isEditable(), LogicException::class, 'Hanya draf yang bisa diubah.');
        throw_unless($clause->contract_version_id === $this->getKey(), LogicException::class, 'Pasal bukan milik kontrak ini.');

        $required = $clause->clauseVersion->clause->is_required;

        throw_if(! $used && $required && blank($reason), ValidationException::withMessages(['reason' => 'Pasal wajib hanya bisa dihapus dengan alasan.']));

        $clause->update(['waived_reason' => $used ? null : ($required ? $reason : ($reason ?: 'Tidak dipakai'))]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(array $data): void
    {
        throw_unless($this->isEditable(), LogicException::class, 'Hanya draf yang bisa diubah.');

        $this->update(['draft_data' => [...($this->draft_data ?? []), ...Arr::only($data, self::DraftFields)]]);
    }

    public const DraftFields = ['client_name', 'client_representative', 'client_title', 'client_address', 'city'];

    /**
     * The provider is the business itself (Pengaturan → Usaha), never typed per contract.
     *
     * @return array{name: string, representative: string, title: string, address: string}
     */
    public static function provider(): array
    {
        $business = (array) Setting::get(Setting::BusinessProfile);

        return [
            'name' => (string) ($business['name'] ?? ''),
            'representative' => (string) ($business['signer'] ?? ''),
            'title' => (string) ($business['signer_title'] ?? ''),
            'address' => (string) ($business['address'] ?? ''),
        ];
    }

    public static function latePenaltyPercent(): string
    {
        return (string) (((array) Setting::get(Setting::ContractDefaults))['late_penalty_percent'] ?? '');
    }

    /**
     * Values for the clause placeholders, from the draft data, the project, its terms and the sealed PRD.
     *
     * @return array<string, string>
     */
    public function placeholderValues(): array
    {
        $project = $this->contract->project;
        $data = $this->draft_data ?? [];
        $rupiah = fn (int|float $amount): string => 'Rp '.number_format((float) $amount, 0, ',', '.');
        $date = fn (?CarbonInterface $value): string => $value?->translatedFormat('d F Y') ?? '';
        $prd = $project->latestSealedPrdVersion() ?? $this->prdVersion;
        $provider = self::provider();

        $terms = $project->paymentTerms()->orderBy('position')->get()
            ->map(fn (PaymentTerm $term, int $index): string => '   '.chr(97 + $index).'. '.$term->label.': '.(int) $term->percent.'% ('.$rupiah($project->contract_value * $term->percent / 100).')')
            ->join("\n");

        return [
            'penyedia.nama' => $provider['name'],
            'penyedia.wakil' => $provider['representative'],
            'penyedia.jabatan' => $provider['title'],
            'penyedia.alamat' => $provider['address'],
            'klien.nama' => (string) ($data['client_name'] ?? ''),
            'klien.wakil' => (string) ($data['client_representative'] ?? ''),
            'klien.jabatan' => (string) ($data['client_title'] ?? ''),
            'klien.alamat' => (string) ($data['client_address'] ?? ''),
            'proyek.nama' => $project->name,
            'proyek.mulai' => $date($project->start_date),
            'proyek.selesai' => $date($project->end_date),
            'nilai' => $project->contract_value > 0 ? $rupiah($project->contract_value) : '',
            'termin' => $terms,
            'prd.versi' => (string) $prd?->label,
            'prd.hash' => (string) $prd?->chain_hash,
            'penerimaan.hari' => (string) Setting::get(Setting::AcceptancePeriodDays),
            'garansi.hari' => (string) Setting::get(Setting::WarrantyDays),
            'jatuh_tempo.hari' => (string) Setting::get(Setting::InvoiceDueDays),
            'denda' => self::latePenaltyPercent(),
            'kota' => (string) ($data['city'] ?? ''),
        ];
    }

    /**
     * Clause text with placeholders filled; an empty value stays visible as [kosong: …] so it is caught before sending.
     */
    public function render(string $body, ?array $values = null): string
    {
        $values ??= $this->placeholderValues();

        return (string) preg_replace_callback('/\{\{\s*([a-z_.]+)\s*\}\}/', fn (array $match): string => filled($values[$match[1]] ?? null) ? $values[$match[1]] : '[kosong: '.$match[1].']', $body);
    }

    /**
     * Clauses in use, with text: frozen text once sent, live preview while drafting.
     *
     * @return Collection<int, array{clause: ContractClause, number: int, code: string, title: string, text: string}>
     */
    public function articles(): Collection
    {
        $values = $this->isEditable() ? $this->placeholderValues() : null;
        $number = 0;

        return $this->contractClauses()->with('clauseVersion.clause')->orderBy('position')->get()
            ->map(function (ContractClause $clause) use ($values, &$number): array {
                $used = $clause->waived_reason === null;

                return [
                    'clause' => $clause,
                    'number' => $used ? ++$number : 0,
                    'code' => $clause->clauseVersion->clause->code,
                    'title' => $clause->clauseVersion->clause->title,
                    'text' => $used ? ($values !== null ? $this->render($clause->clauseVersion->body, $values) : $clause->rendered_text) : '',
                ];
            });
    }

    /**
     * What must be fixed before sending to the client (AC-M10-01/03/05/06).
     *
     * @return list<string>
     */
    public function sendBlockers(): array
    {
        $project = $this->contract->project;
        $blockers = [];

        if ($project->latestSealedPrdVersion() === null) {
            $blockers[] = 'PRD belum disegel.';
        }

        $provider = self::provider();

        if (blank($provider['name']) || blank($provider['representative']) || blank($provider['address'])) {
            $blockers[] = 'Lengkapi data usaha (nama, penanda tangan, alamat) di Pengaturan → Usaha.';
        }

        if ($project->contract_value <= 0) {
            $blockers[] = 'Nilai kontrak proyek belum diisi.';
        }

        if ((int) $project->paymentTerms()->sum('percent') !== 100) {
            $blockers[] = 'Total termin pembayaran belum 100%.';
        }

        if ($project->start_date && $project->end_date && $project->end_date->lt($project->start_date)) {
            $blockers[] = 'Tanggal selesai proyek sebelum tanggal mulai.';
        }

        $empty = $this->articles()->filter(fn (array $article): bool => str_contains($article['text'], '[kosong: '))->pluck('code');

        if ($empty->isNotEmpty()) {
            $blockers[] = 'Masih ada isian kosong di pasal '.$empty->join(', ').'.';
        }

        return $blockers;
    }

    /**
     * Freeze the text, hash it, and send it to the client for approval.
     */
    public function send(): void
    {
        throw_unless($this->isEditable(), LogicException::class, 'Hanya draf yang bisa dikirim.');

        $blockers = $this->sendBlockers();
        throw_if($blockers !== [], ValidationException::withMessages(['contract' => $blockers]));

        DB::transaction(function (): void {
            $project = $this->contract->project;
            $prd = $project->latestSealedPrdVersion();
            $this->fill(['prd_version_id' => $prd->getKey(), 'prd_chain_hash' => (string) $prd->chain_hash]);
            $values = $this->placeholderValues();

            foreach ($this->contractClauses()->with('clauseVersion.clause.currentVersion')->get() as $clause) {
                $latest = $clause->clauseVersion->clause->currentVersion;

                $clause->update([
                    'clause_version_id' => $latest->getKey(),
                    'rendered_text' => $clause->waived_reason === null ? $this->render($latest->body, $values) : '',
                    'needs_lawyer_review' => $clause->clauseVersion->clause->needsLawyerReview(),
                ]);
            }

            $previous = $this->previousSealedVersion();
            $data = $this->draft_data ?? [];

            $payload = [
                'schema' => 'yoga-crm/contract/v1',
                'doc_type' => $this->isAmendment() ? 'AMANDEMEN' : 'PERJANJIAN_KERJA_SAMA',
                'contract_number' => $this->number ?? DocumentSequence::issue(DocumentType::Kontrak),
                'version' => $this->version,
                'amends_chain_hash' => $previous?->chain_hash,
                'parties' => [
                    'provider' => self::provider(),
                    'client' => ['name' => $data['client_name'] ?? null, 'representative' => $data['client_representative'] ?? null, 'title' => $data['client_title'] ?? null, 'address' => $data['client_address'] ?? null],
                ],
                'project' => [
                    'code' => $project->code,
                    'name' => $project->name,
                    'start_date' => $project->start_date?->toDateString(),
                    'end_date' => $project->end_date?->toDateString(),
                ],
                'commercials' => [
                    'currency' => 'IDR',
                    'contract_value' => (int) $project->contract_value,
                    'late_payment_penalty_percent_per_month' => self::latePenaltyPercent(),
                    'payment_terms' => $project->paymentTerms()->orderBy('position')->get()->map(fn (PaymentTerm $term): array => ['label' => $term->label, 'type' => $term->type->value, 'percent' => (int) $term->percent])->all(),
                ],
                'clauses' => $this->articles()->filter(fn (array $article): bool => $article['number'] > 0)->map(fn (array $article): array => [
                    'number' => $article['number'],
                    'code' => $article['code'],
                    'version' => $article['clause']->clauseVersion->version,
                    'title' => $article['title'],
                    'text' => $article['clause']->rendered_text,
                ])->values()->all(),
                'waived' => $this->contractClauses()->whereNotNull('waived_reason')->with('clauseVersion.clause')->get()
                    ->filter(fn (ContractClause $clause): bool => $clause->clauseVersion->clause->is_required)
                    ->map(fn (ContractClause $clause): array => ['code' => $clause->clauseVersion->clause->code, 'reason' => $clause->waived_reason])->values()->all(),
                'annexes' => [[
                    'code' => 'LAMP-A',
                    'title' => 'Dokumen Kebutuhan (PRD) '.$prd->label,
                    'prd_content_sha256' => $prd->content_sha256,
                    'prd_chain_hash' => $prd->chain_hash,
                ]],
            ];

            $this->fill([
                'number' => $payload['contract_number'],
                'status' => ContractVersionStatus::Review,
                'payload_json' => $payload,
                'content_sha256' => Sealing::hash(Sealing::canonicalJson($payload)),
                'sent_at' => now(),
                'revision_note' => null,
            ])->save();
        });
    }

    /**
     * Back to drafting: the client asked for changes, or the admin pulls it back. Approvals on the old text lapse.
     */
    public function returnToDraft(string $reason): void
    {
        throw_unless($this->status === ContractVersionStatus::Review, LogicException::class, 'Kontrak tidak sedang menunggu persetujuan.');
        throw_if(blank($reason), ValidationException::withMessages(['reason' => 'Tulis apa yang perlu diubah.']));

        DB::transaction(function () use ($reason): void {
            $this->validApprovals()->update(['revoked_at' => now(), 'revoke_reason' => $reason]);

            $this->update([
                'status' => ContractVersionStatus::Draf,
                'payload_json' => null,
                'content_sha256' => null,
                'revision_note' => $reason,
            ]);
        });
    }

    public function approveByPic(Pic $pic, User $user, string $expectedContentSha256, string $ip, string $userAgent): Approval
    {
        throw_unless($this->status === ContractVersionStatus::Review, LogicException::class, 'Kontrak tidak sedang menunggu persetujuan.');
        $this->ensureContentUnchanged($expectedContentSha256);

        return $this->picApproval() ?? $this->recordApproval(ApprovalParty::Pic, $user, $pic, $ip, $userAgent);
    }

    /**
     * The admin signs last, which seals the version into the contract's chain.
     */
    public function approveByAdmin(User $user, string $expectedContentSha256, string $ip, string $userAgent): Approval
    {
        throw_unless($this->status === ContractVersionStatus::Review, LogicException::class, 'Kontrak tidak sedang menunggu persetujuan.');
        $this->ensureContentUnchanged($expectedContentSha256);
        throw_if($this->picApproval() === null, ValidationException::withMessages(['contract' => 'PIC klien belum menyetujui kontrak ini. Urutannya PIC dulu, lalu admin.']));

        $prd = $this->prdVersion;
        throw_unless($prd->status === PrdVersionStatus::Tersegel && $prd->chain_hash === $this->prd_chain_hash, ValidationException::withMessages(['contract' => 'PRD yang dirujuk tidak cocok lagi dengan PRD tersegel. Kembalikan ke draf dan kirim ulang.']));

        return DB::transaction(function () use ($user, $ip, $userAgent): Approval {
            $approval = $this->recordApproval(ApprovalParty::Admin, $user, null, $ip, $userAgent);
            $previous = $this->previousSealedVersion();

            $this->fill([
                'status' => ContractVersionStatus::Tersegel,
                'prev_chain_hash' => $previous?->chain_hash,
                'chain_hash' => Sealing::chainHash($previous?->chain_hash, $this->content_sha256),
                'sealed_at' => now(),
            ])->save();

            $previous?->update(['status' => ContractVersionStatus::Superseded]);
            $this->contract->update(['current_version_id' => $this->getKey()]);

            $project = $this->contract->project;
            $number = $project->baselines()->count() + 1;

            $project->baselines()->create([
                'number' => $number,
                'prd_version_id' => $this->prd_version_id,
                'contract_version_id' => $this->getKey(),
                'contract_value' => $project->contract_value,
                'start_date' => $project->start_date,
                'end_date' => $project->end_date,
                'baseline_hash' => Sealing::hash(Sealing::canonicalJson([
                    'number' => $number,
                    'prd_chain_hash' => $this->prd_chain_hash,
                    'contract_chain_hash' => $this->chain_hash,
                    'contract_value' => $project->contract_value,
                    'start_date' => $project->start_date?->toDateString(),
                    'end_date' => $project->end_date?->toDateString(),
                ])),
                'locked_at' => now(),
            ]);

            return $approval;
        });
    }

    /**
     * An amendment: a new draft built from the sealed text, chained to it once sealed (AC-M10-09).
     */
    public function amend(): self
    {
        throw_unless($this->status === ContractVersionStatus::Tersegel, LogicException::class, 'Amandemen hanya dari kontrak tersegel.');
        throw_if($this->contract->contractVersions()->whereIn('status', [ContractVersionStatus::Draf, ContractVersionStatus::Review])->exists(), ValidationException::withMessages(['contract' => 'Sudah ada amandemen yang sedang disusun.']));

        return DB::transaction(function (): self {
            $baseNumber = (string) $this->contract->contractVersions()->where('version', 1)->value('number');

            $next = $this->contract->contractVersions()->create([
                'version' => $this->version + 1,
                'number' => $baseNumber.'-A'.$this->version,
                'status' => ContractVersionStatus::Draf,
                'prd_version_id' => $this->prd_version_id,
                'prd_chain_hash' => $this->prd_chain_hash,
                'draft_data' => $this->draft_data,
            ]);

            foreach ($this->contractClauses()->orderBy('position')->get() as $clause) {
                $next->contractClauses()->create([
                    ...$clause->only(['clause_version_id', 'position', 'variables', 'waived_reason', 'source', 'needs_lawyer_review']),
                    'rendered_text' => '',
                ]);
            }

            return $next;
        });
    }

    public function previousSealedVersion(): ?self
    {
        return self::query()
            ->where('contract_id', $this->contract_id)
            ->whereKeyNot($this->getKey())
            ->whereIn('status', [ContractVersionStatus::Tersegel, ContractVersionStatus::Superseded])
            ->where('version', '<', $this->version)
            ->orderByDesc('version')
            ->first();
    }

    private function ensureContentUnchanged(string $expectedContentSha256): void
    {
        throw_unless(
            hash_equals((string) $this->content_sha256, $expectedContentSha256),
            ValidationException::withMessages(['contract' => 'Isi kontrak berubah sejak halaman dibuka. Muat ulang halaman lalu periksa lagi.']),
        );
    }

    private function recordApproval(ApprovalParty $party, User $user, ?Pic $pic, string $ip, string $userAgent): Approval
    {
        $previous = $this->approvals()->latest('approved_at')->value('chain_hash');

        return $this->approvals()->create([
            'party' => $party,
            'pic_id' => $pic?->getKey(),
            'user_id' => $user->getKey(),
            'consent_text' => self::ConsentText,
            'consent_text_sha256' => hash('sha256', self::ConsentText),
            'content_sha256' => $this->content_sha256,
            'chain_hash' => Sealing::chainHash($previous, $this->content_sha256.$party->value.$user->getKey()),
            'ip' => $ip,
            'user_agent' => $userAgent,
            'approved_at' => now(),
        ]);
    }
}
