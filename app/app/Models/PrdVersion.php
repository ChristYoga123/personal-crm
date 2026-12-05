<?php

namespace App\Models;

use App\Enums\ApprovalParty;
use App\Enums\BriefItemKind;
use App\Enums\ClientQuestionStatus;
use App\Enums\ForumThreadLabel;
use App\Enums\ForumThreadStatus;
use App\Enums\PaymentTermType;
use App\Enums\PrdFeatureStatus;
use App\Enums\PrdVersionStatus;
use App\Services\Sealing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

#[Fillable(['prd_id', 'label', 'major', 'minor', 'status', 'superseded_reason', 'payload_json', 'content_sha256', 'prev_chain_hash', 'chain_hash', 'pdf_file_id', 'sent_for_review_at', 'proposed_final_at', 'sealed_at', 'created_by'])]
class PrdVersion extends Model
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
            'major' => 'integer',
            'minor' => 'integer',
            'status' => PrdVersionStatus::class,
            'sent_for_review_at' => 'datetime',
            'proposed_final_at' => 'datetime',
            'sealed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Prd, $this>
     */
    public function prd(): BelongsTo
    {
        return $this->belongsTo(Prd::class, 'prd_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PrdFeature, $this>
     */
    public function prdFeatures(): HasMany
    {
        return $this->hasMany(PrdFeature::class, 'prd_version_id');
    }

    /**
     * @return HasMany<PrdScopeItem, $this>
     */
    public function prdScopeItems(): HasMany
    {
        return $this->hasMany(PrdScopeItem::class, 'prd_version_id');
    }

    /**
     * @return HasMany<PrdNfr, $this>
     */
    public function prdNfrs(): HasMany
    {
        return $this->hasMany(PrdNfr::class, 'prd_version_id');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'prd_version_id');
    }

    /**
     * @return HasMany<ContractVersion, $this>
     */
    public function contractVersions(): HasMany
    {
        return $this->hasMany(ContractVersion::class, 'prd_version_id');
    }

    /**
     * @return HasMany<Baseline, $this>
     */
    public function baselines(): HasMany
    {
        return $this->hasMany(Baseline::class, 'prd_version_id');
    }

    /**
     * @return HasMany<AcceptanceSubmission, $this>
     */
    public function acceptanceSubmissions(): HasMany
    {
        return $this->hasMany(AcceptanceSubmission::class, 'prd_version_id');
    }

    /**
     * Words that make an acceptance criterion untestable unless backed by a number.
     */
    public const VagueWords = ['cepat', 'menarik', 'optimal', 'modern', 'user friendly', 'mudah', 'bagus', 'nyaman'];

    public function isEditable(): bool
    {
        return $this->status === PrdVersionStatus::Draf;
    }

    /**
     * Recompute AC codes (AC-feature-variable-value) and each feature's completeness after an edit.
     */
    public function refreshDerivedState(): void
    {
        $features = $this->prdFeatures()->orderBy('position')->with([
            'prdVariables' => fn ($query) => $query->orderBy('position'),
            'prdVariables.prdValues' => fn ($query) => $query->orderBy('position'),
        ])->get();

        foreach ($features->values() as $featureIndex => $feature) {
            $isComplete = $feature->prdVariables->isNotEmpty();

            foreach ($feature->prdVariables->values() as $variableIndex => $variable) {
                $isComplete = $isComplete && $variable->prdValues->isNotEmpty();

                foreach ($variable->prdValues->values() as $valueIndex => $value) {
                    $isComplete = $isComplete && ! $value->isAmbiguous();

                    $value->updateQuietly([
                        'ac_code' => $value->isAcceptanceCriterion()
                            ? sprintf('AC-%d-%d-%d', $featureIndex + 1, $variableIndex + 1, $valueIndex + 1)
                            : null,
                    ]);
                }
            }

            $feature->updateQuietly([
                'status' => $isComplete ? PrdFeatureStatus::Lengkap : PrdFeatureStatus::Incomplete,
            ]);
        }
    }

    /**
     * Everything that still blocks this version from being sent for review or proposed as final.
     *
     * @return array{total_values: int, decided_values: int, acceptance_criteria: int, ambiguous: list<string>, vague: list<string>, missing_verification: list<string>, errors: list<string>, is_complete: bool}
     */
    public function completenessReport(): array
    {
        $features = $this->prdFeatures()->orderBy('position')->with([
            'prdVariables' => fn ($query) => $query->orderBy('position'),
            'prdVariables.prdValues' => fn ($query) => $query->orderBy('position'),
            'prdVariables.prdValues.clientQuestion',
        ])->get();

        $report = [
            'total_values' => 0,
            'decided_values' => 0,
            'acceptance_criteria' => 0,
            'ambiguous' => [],
            'vague' => [],
            'missing_verification' => [],
            'errors' => [],
        ];

        if ($features->isEmpty()) {
            $report['errors'][] = 'Belum ada fitur.';
        }

        if (! $this->prdScopeItems()->exists()) {
            $report['errors'][] = 'Out of scope masih kosong.';
        }

        $vaguePattern = '/\b('.implode('|', array_map(preg_quote(...), self::VagueWords)).')\b/iu';

        foreach ($features as $feature) {
            if ($feature->prdVariables->isEmpty()) {
                $report['errors'][] = "Fitur \"{$feature->title}\" belum punya variabel kemungkinan.";
            }

            foreach ($feature->prdVariables as $variable) {
                if ($variable->prdValues->isEmpty()) {
                    $report['errors'][] = "Variabel \"{$variable->name}\" di \"{$feature->title}\" belum punya nilai.";
                }

                foreach ($variable->prdValues as $value) {
                    $where = "{$feature->title} · {$variable->name} = {$value->value_label}";
                    $report['total_values']++;

                    if ($value->isAmbiguous()) {
                        $report['ambiguous'][] = $value->clientQuestion !== null ? "{$where} (ditanyakan ke klien)" : $where;

                        continue;
                    }

                    $report['decided_values']++;

                    if (! $value->isAcceptanceCriterion()) {
                        continue;
                    }

                    $report['acceptance_criteria']++;

                    if (preg_match($vaguePattern, (string) $value->decision) === 1 && preg_match('/\d/', (string) $value->decision) !== 1) {
                        $report['vague'][] = "{$where}: \"{$value->decision}\"";
                    }

                    if (blank($value->verification_method)) {
                        $report['missing_verification'][] = $where;
                    }
                }
            }
        }

        $report['is_complete'] = $report['total_values'] > 0
            && $report['ambiguous'] === []
            && $report['vague'] === []
            && $report['missing_verification'] === []
            && $report['errors'] === [];

        return $report;
    }

    /**
     * Send this draft to the client for discussion. Incomplete drafts may be sent; the
     * completeness gate applies when proposing a final version (AC-M06-08).
     */
    public function sendForReview(): void
    {
        throw_unless($this->isEditable(), LogicException::class, 'Hanya draf yang bisa dikirim untuk diskusi.');

        $this->update([
            'status' => PrdVersionStatus::Review,
            'sent_for_review_at' => now(),
        ]);
    }

    /**
     * Copy this version into a new draft (v0.1 → v0.2) with the same lineage keys, so comments,
     * tickets and tasks keep pointing at the same items. This version becomes superseded.
     */
    public function createNextDraft(): self
    {
        throw_if($this->isEditable(), LogicException::class, 'Versi ini masih draf; ubah saja langsung.');

        return DB::transaction(function (): self {
            $next = $this->replicate([
                'payload_json', 'content_sha256', 'prev_chain_hash', 'chain_hash', 'pdf_file_id',
                'sent_for_review_at', 'proposed_final_at', 'sealed_at', 'superseded_reason',
            ]);
            $next->fill([
                'minor' => $this->minor + 1,
                'label' => sprintf('v%d.%d', $this->major, $this->minor + 1),
                'status' => PrdVersionStatus::Draf,
                'created_by' => auth()->id(),
            ])->save();

            foreach ($this->prdFeatures()->with('prdVariables.prdValues.clientQuestion')->get() as $feature) {
                $newFeature = $feature->replicate()->fill(['prd_version_id' => $next->getKey()]);
                $newFeature->save();

                foreach ($feature->prdVariables as $variable) {
                    $newVariable = $variable->replicate()->fill(['prd_feature_id' => $newFeature->getKey()]);
                    $newVariable->save();

                    foreach ($variable->prdValues as $value) {
                        $newValue = $value->replicate()->fill(['prd_variable_id' => $newVariable->getKey()]);
                        $value->clientQuestion?->applyAnswerTo($newValue);
                        $newValue->save();

                        if ($value->clientQuestion !== null) {
                            $value->clientQuestion->replicate()->fill(['prd_value_id' => $newValue->getKey()])->save();
                        }
                    }
                }
            }

            foreach ([...$this->prdScopeItems, ...$this->prdNfrs] as $item) {
                $item->replicate()->fill(['prd_version_id' => $next->getKey()])->save();
            }

            if ($this->status !== PrdVersionStatus::Tersegel) {
                $this->update([
                    'status' => PrdVersionStatus::Superseded,
                    'superseded_reason' => "Diganti {$next->label}",
                ]);
            }

            $this->prd->update(['current_version_id' => $next->getKey()]);

            return $next;
        });
    }

    /**
     * Turn candidate-feature points from the project's briefs into empty features of this draft.
     *
     * @param  list<string>  $briefItemIds
     */
    public function importBriefItems(array $briefItemIds): int
    {
        throw_unless($this->isEditable(), LogicException::class, 'Hanya draf yang bisa diubah.');

        return DB::transaction(function () use ($briefItemIds): int {
            $items = BriefItem::query()
                ->whereKey($briefItemIds)
                ->where('kind', BriefItemKind::KandidatFitur)
                ->whereNull('imported_to_feature_id')
                ->whereRelation('brief', 'project_id', $this->prd->project_id)
                ->get();

            $position = (int) $this->prdFeatures()->max('position');

            foreach ($items as $item) {
                $feature = $this->prdFeatures()->create([
                    'title' => Str::limit($item->text, 250, ''),
                    'description' => $item->text,
                    'position' => ++$position,
                ]);

                $item->update(['imported_to_feature_id' => $feature->getKey()]);
            }

            return $items->count();
        });
    }

    /**
     * Add a comment to this version, on the version itself or on one of its parts.
     */
    public function addComment(User $author, string $body, ?Model $target = null, ?Comment $parent = null): Comment
    {
        $target ??= $parent?->commentable ?? $this;

        if ($parent?->resolved_at !== null) {
            $parent->update(['resolved_at' => null, 'resolved_by' => null]);
        }

        return $this->comments()->create([
            'commentable_type' => $target->getMorphClass(),
            'commentable_id' => $target->getKey(),
            'target_lineage_key' => $target->getAttribute('lineage_key'),
            'parent_id' => $parent?->getKey(),
            'author_type' => $author->getMorphClass(),
            'author_id' => $author->getKey(),
            'body' => $body,
        ]);
    }

    /**
     * Clients may only comment on versions sent for discussion.
     */
    public function acceptsClientComments(): bool
    {
        return $this->status === PrdVersionStatus::Review;
    }

    /**
     * Resolve a commentable part by morph alias and key, only if it belongs to this version.
     */
    public function findPart(string $type, string $id): Model
    {
        return match ($type) {
            'prd_version' => $this->getKey() === $id ? $this : throw (new ModelNotFoundException)->setModel(self::class, [$id]),
            'prd_feature' => $this->prdFeatures()->findOrFail($id),
            'prd_variable' => PrdVariable::query()->whereRelation('prdFeature', 'prd_version_id', $this->getKey())->findOrFail($id),
            'prd_value' => PrdValue::query()->whereRelation('prdVariable.prdFeature', 'prd_version_id', $this->getKey())->findOrFail($id),
            'prd_scope_item' => $this->prdScopeItems()->findOrFail($id),
            'prd_nfr' => $this->prdNfrs()->findOrFail($id),
            default => throw (new ModelNotFoundException)->setModel($type, [$id]),
        };
    }

    public const ConsentText = 'Saya telah membaca seluruh isi PRD ini, termasuk kriteria penerimaan dan daftar yang tidak dikerjakan, dan menyetujuinya sebagai dasar pengerjaan proyek. Perubahan setelah persetujuan ini mengikuti prosedur change request.';

    /**
     * @return MorphMany<Approval, $this>
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    /**
     * Approvals that still count: not revoked and bound to the current content hash.
     *
     * @return MorphMany<Approval, $this>
     */
    public function validApprovals(): MorphMany
    {
        return $this->approvals()
            ->whereNull('revoked_at')
            ->where('content_sha256', $this->content_sha256 ?? '');
    }

    public function picApproval(): ?Approval
    {
        return $this->validApprovals()->where('party', ApprovalParty::Pic)->with('pic')->first();
    }

    public function previousSealedVersion(): ?self
    {
        return self::query()
            ->where('prd_id', $this->prd_id)
            ->where('status', PrdVersionStatus::Tersegel)
            ->whereKeyNot($this->getKey())
            ->where(fn ($query) => $query
                ->where('major', '<', $this->major)
                ->orWhere(fn ($query) => $query->where('major', $this->major)->where('minor', '<', $this->minor)))
            ->orderByDesc('major')
            ->orderByDesc('minor')
            ->first();
    }

    /**
     * Everything that must be settled before this version can be proposed as final (AC-M06-09).
     *
     * @return list<string>
     */
    public function finalBlockers(): array
    {
        $blockers = [];

        if ($this->status !== PrdVersionStatus::Review) {
            $blockers[] = 'Hanya versi yang sedang didiskusikan yang bisa diusulkan final.';
        }

        if (! $this->prd->project->skip_prd_gate) {
            $report = $this->completenessReport();

            foreach ($report['errors'] as $error) {
                $blockers[] = $error;
            }

            if ($report['ambiguous'] !== []) {
                $blockers[] = count($report['ambiguous']).' nilai belum diputuskan.';
            }
        }

        foreach ($this->milestonePlanProblems() as $problem) {
            $blockers[] = $problem;
        }

        $openComments = $this->comments()->whereNull('parent_id')->whereNull('resolved_at')->count();
        if ($openComments > 0) {
            $blockers[] = "{$openComments} komentar belum ditandai selesai.";
        }

        $openQuestions = ClientQuestion::query()
            ->whereRelation('prdValue.prdVariable.prdFeature', 'prd_version_id', $this->getKey())
            ->where('status', ClientQuestionStatus::Terbuka)
            ->count();
        if ($openQuestions > 0) {
            $blockers[] = "{$openQuestions} pertanyaan ke klien belum dijawab.";
        }

        $openRequests = $this->prd->project->forumThreads()
            ->where('label', ForumThreadLabel::Kebutuhan)
            ->where('status', ForumThreadStatus::Terbuka)
            ->count();
        if ($openRequests > 0) {
            $blockers[] = "{$openRequests} permintaan klien belum diputuskan.";
        }

        return $blockers;
    }

    /**
     * Freeze the content as a final candidate; from here on approvals bind to its hash.
     */
    public function proposeFinal(): void
    {
        $blockers = $this->finalBlockers();

        throw_if($blockers !== [], ValidationException::withMessages(['version' => $blockers]));

        $payload = Sealing::canonicalJson(Sealing::prdPayload($this));

        $this->update([
            'status' => PrdVersionStatus::KandidatFinal,
            'payload_json' => $payload,
            'content_sha256' => Sealing::hash($payload),
            'proposed_final_at' => now(),
        ]);
    }

    /**
     * Withdraw a candidate. Existing approvals lapse with it and work continues in a new draft (AC-M06-10, AC-M09-06).
     */
    public function cancelCandidate(string $reason): self
    {
        throw_unless($this->status === PrdVersionStatus::KandidatFinal, LogicException::class, 'Hanya kandidat final yang bisa dibatalkan.');

        return DB::transaction(function () use ($reason): self {
            $next = $this->createNextDraft();

            $this->update(['superseded_reason' => "Kandidat dibatalkan: {$reason}"]);

            return $next;
        });
    }

    /**
     * The client's approval. Any one assigned PIC is enough (AC-M09-09); approving twice returns the same row (AC-M09-03).
     */
    public function approveByPic(Pic $pic, User $user, string $expectedContentSha256, string $ip, string $userAgent): Approval
    {
        throw_unless($this->status === PrdVersionStatus::KandidatFinal, LogicException::class, 'Versi ini tidak sedang menunggu persetujuan.');
        $this->ensureContentUnchanged($expectedContentSha256);

        return DB::transaction(function () use ($pic, $user, $ip, $userAgent): Approval {
            $existing = $this->picApproval();

            if ($existing !== null) {
                return $existing;
            }

            return $this->recordApproval(ApprovalParty::Pic, $user, $pic, $ip, $userAgent);
        });
    }

    /**
     * The client withdraws its approval. The candidate is cancelled, so a new version is needed before approving again.
     */
    public function revokePicApproval(Pic $pic, string $reason): self
    {
        throw_if(blank($reason), ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']));

        $approval = $this->picApproval();

        throw_unless($approval !== null && $this->status === PrdVersionStatus::KandidatFinal, LogicException::class, 'Tidak ada persetujuan yang bisa dibatalkan.');

        return DB::transaction(function () use ($approval, $reason, $pic): self {
            $approval->update(['revoked_at' => now(), 'revoke_reason' => $reason]);

            return $this->cancelCandidate("persetujuan dibatalkan oleh {$pic->name}: {$reason}");
        });
    }

    /**
     * The admin's approval, which seals the version in the same transaction (AC-M09-07/08).
     */
    public function approveByAdmin(User $user, string $expectedContentSha256, string $ip, string $userAgent): Approval
    {
        throw_unless($this->status === PrdVersionStatus::KandidatFinal, LogicException::class, 'Versi ini tidak sedang menunggu persetujuan.');
        $this->ensureContentUnchanged($expectedContentSha256);
        throw_if($this->picApproval() === null, ValidationException::withMessages(['version' => 'PIC klien belum menyetujui versi ini. Urutannya PIC dulu, lalu admin.']));

        return DB::transaction(function () use ($user, $ip, $userAgent): Approval {
            $approval = $this->recordApproval(ApprovalParty::Admin, $user, null, $ip, $userAgent);

            $this->seal();

            return $approval;
        });
    }

    /**
     * Lock the version into the hash chain and record a new baseline (AC-M07-05).
     */
    public function seal(): void
    {
        $parties = $this->validApprovals()->pluck('party')->map(fn (ApprovalParty $party): string => $party->value);

        throw_unless($parties->contains('pic') && $parties->contains('admin'), LogicException::class, 'Segel butuh persetujuan PIC dan admin.');

        $sealedCount = self::query()->where('prd_id', $this->prd_id)->where('status', PrdVersionStatus::Tersegel)->count();
        $previous = $this->previousSealedVersionBeforeRelabel();

        $this->fill([
            'major' => $sealedCount + 1,
            'minor' => 0,
            'label' => sprintf('v%d.0', $sealedCount + 1),
            'status' => PrdVersionStatus::Tersegel,
            'prev_chain_hash' => $previous?->chain_hash,
            'chain_hash' => Sealing::chainHash($previous?->chain_hash, $this->content_sha256),
            'sealed_at' => now(),
        ])->save();

        $project = $this->prd->project;
        $number = $project->baselines()->count() + 1;

        $project->baselines()->create([
            'number' => $number,
            'prd_version_id' => $this->getKey(),
            'contract_value' => $project->contract_value,
            'start_date' => $project->start_date,
            'end_date' => $project->end_date,
            'baseline_hash' => Sealing::hash(Sealing::canonicalJson([
                'number' => $number,
                'prd_chain_hash' => $this->chain_hash,
                'contract_value' => $project->contract_value,
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
            ])),
            'locked_at' => now(),
        ]);
    }

    private function previousSealedVersionBeforeRelabel(): ?self
    {
        return self::query()
            ->where('prd_id', $this->prd_id)
            ->where('status', PrdVersionStatus::Tersegel)
            ->orderByDesc('major')
            ->orderByDesc('minor')
            ->first();
    }

    private function ensureContentUnchanged(string $expectedContentSha256): void
    {
        throw_unless(
            hash_equals((string) $this->content_sha256, $expectedContentSha256),
            ValidationException::withMessages(['version' => 'Isi PRD berubah sejak halaman dibuka. Muat ulang halaman lalu periksa lagi.']),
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

    /**
     * Features grouped by the milestone term they are billed under.
     *
     * @return Collection<int, array{term: PaymentTerm, features: Collection<int, PrdFeature>}>
     */
    public function milestonePlan(): Collection
    {
        $features = $this->prdFeatures()->orderBy('position')->get();

        return $this->prd->project->paymentTerms()
            ->where('type', '!=', PaymentTermType::Dp)
            ->orderBy('position')
            ->get()
            ->map(fn (PaymentTerm $term): array => ['term' => $term, 'features' => $features->where('payment_term_id', $term->getKey())->values()]);
    }

    /**
     * When the project has milestone terms, every feature needs a term and every term needs a feature.
     *
     * @return list<string>
     */
    public function milestonePlanProblems(): array
    {
        $plan = $this->milestonePlan();

        if ($plan->isEmpty()) {
            return [];
        }

        $problems = [];
        $unplanned = $this->prdFeatures()->whereNull('payment_term_id')->pluck('title');

        if ($unplanned->isNotEmpty()) {
            $problems[] = 'Fitur belum masuk termin mana pun: '.$unplanned->join(', ').'.';
        }

        foreach ($plan as $row) {
            if ($row['features']->isEmpty()) {
                $problems[] = "Termin {$row['term']->label} belum punya fitur, jadi tidak akan bisa ditagih.";
            }
        }

        return $problems;
    }
}
