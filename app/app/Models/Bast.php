<?php

namespace App\Models;

use App\Enums\AcceptanceStatus;
use App\Enums\BastBasis;
use App\Enums\DocumentType;
use App\Enums\ForumProcessedAction;
use App\Models\Concerns\AppendOnly;
use App\Services\Sealing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

#[Fillable(['acceptance_submission_id', 'number', 'revision', 'basis', 'has_contract_basis', 'baseline_hash', 'prd_chain_hash', 'exclusions_snapshot', 'warranty_starts_on', 'warranty_ends_on', 'pdf_file_id', 'content_sha256', 'issued_at'])]
class Bast extends Model
{
    use AppendOnly, HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'basis' => BastBasis::class,
            'has_contract_basis' => 'boolean',
            'exclusions_snapshot' => 'array',
            'warranty_starts_on' => 'date',
            'warranty_ends_on' => 'date',
            'issued_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AcceptanceSubmission, $this>
     */
    public function acceptanceSubmission(): BelongsTo
    {
        return $this->belongsTo(AcceptanceSubmission::class, 'acceptance_submission_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'bast_id');
    }

    /**
     * Issue the BAST for an accepted or deemed-accepted submission. It is never edited afterwards;
     * a correction would be a new revision (AC-M15-08).
     */
    public static function issueFor(AcceptanceSubmission $submission): self
    {
        $basis = match ($submission->status) {
            AcceptanceStatus::Diterima => BastBasis::Diterima,
            AcceptanceStatus::DeemedAccepted => BastBasis::Deemed,
            default => throw new LogicException('BAST hanya untuk pengajuan yang diterima atau dianggap diterima.'),
        };

        if ($existing = $submission->basts()->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($submission, $basis): self {
            $project = $submission->milestone->project;
            $version = $submission->prdVersion;
            $baseline = $project->baselines()->where('prd_version_id', $version->getKey())->first()
                ?? $project->baselines()->orderByDesc('number')->first();
            $issuedAt = now();
            $warrantyDays = (int) Setting::get(Setting::WarrantyDays);

            $exclusions = $version->prdScopeItems()->orderBy('position')->get()
                ->map(fn (PrdScopeItem $item): array => ['type' => $item->type->value, 'label' => $item->type->getLabel(), 'text' => $item->text])
                ->values()
                ->all();

            $payload = [
                'document' => 'bast',
                'project' => $project->code,
                'milestone' => $submission->milestone->name,
                'basis' => $basis->value,
                'acceptance_criteria' => $submission->acceptanceCriteria()->map(fn (PrdValue $value): array => [
                    'ac_code' => $value->ac_code,
                    'lineage_key' => $value->lineage_key,
                    'text' => $value->acceptanceCriterionText(),
                ])->values()->all(),
                'extras' => $submission->acceptanceExtras()->with('forumThread')->get()->where('kind', ForumProcessedAction::Bonus)->map(fn (AcceptanceExtra $extra): array => [
                    'title' => $extra->forumThread->title,
                    'done_criteria' => $extra->forumThread->done_criteria ?? [],
                ])->values()->all(),
                'change_requests' => $submission->acceptanceExtras()->with('forumThread')->get()->where('kind', ForumProcessedAction::ChangeRequest)->map(fn (AcceptanceExtra $extra): array => [
                    'title' => $extra->forumThread->title,
                    'note' => $extra->forumThread->processed_reason,
                    'done_criteria' => $extra->forumThread->done_criteria ?? [],
                    'amount' => (int) $extra->forumThread->cr_amount,
                ])->values()->all(),
                'exclusions' => $exclusions,
                'baseline_hash' => $baseline?->baseline_hash,
                'prd_chain_hash' => $version->chain_hash,
                'issued_on' => $issuedAt->toDateString(),
            ];

            return self::query()->create([
                'acceptance_submission_id' => $submission->getKey(),
                'number' => DocumentSequence::issue(DocumentType::Bast, $issuedAt),
                'revision' => 0,
                'basis' => $basis,
                'has_contract_basis' => $basis === BastBasis::Diterima || $project->hasSealedContract(),
                'baseline_hash' => (string) $baseline?->baseline_hash,
                'prd_chain_hash' => (string) $version->chain_hash,
                'exclusions_snapshot' => $payload,
                'warranty_starts_on' => $issuedAt->toDateString(),
                'warranty_ends_on' => $warrantyDays > 0 ? $issuedAt->copy()->addDays($warrantyDays)->toDateString() : null,
                'content_sha256' => Sealing::hash(Sealing::canonicalJson($payload)),
                'issued_at' => $issuedAt,
            ]);
        });
    }

    /**
     * @return list<array{type: string, label: string, text: string}>
     */
    public function exclusions(): array
    {
        return $this->exclusions_snapshot['exclusions'] ?? [];
    }
}
