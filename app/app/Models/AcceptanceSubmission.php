<?php

namespace App\Models;

use App\Enums\AcceptanceStatus;
use App\Enums\ForumProcessedAction;
use App\Enums\OutboxStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

#[Fillable(['milestone_id', 'prd_version_id', 'staging_url', 'access_notes', 'fix_notes', 'period_days', 'notified_at', 'deadline_at', 'notification_status', 'status', 'responded_at', 'responded_by_pic_id'])]
class AcceptanceSubmission extends Model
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
            'period_days' => 'integer',
            'notified_at' => 'datetime',
            'deadline_at' => 'datetime',
            'notification_status' => OutboxStatus::class,
            'status' => AcceptanceStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Milestone, $this>
     */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class, 'milestone_id');
    }

    /**
     * @return BelongsTo<PrdVersion, $this>
     */
    public function prdVersion(): BelongsTo
    {
        return $this->belongsTo(PrdVersion::class, 'prd_version_id');
    }

    /**
     * @return BelongsTo<Pic, $this>
     */
    public function respondedByPic(): BelongsTo
    {
        return $this->belongsTo(Pic::class, 'responded_by_pic_id');
    }

    /**
     * @return HasMany<AcceptanceRejection, $this>
     */
    public function acceptanceRejections(): HasMany
    {
        return $this->hasMany(AcceptanceRejection::class, 'acceptance_submission_id');
    }

    /**
     * @return HasMany<Bast, $this>
     */
    public function bast(): ?Bast
    {
        return $this->basts()->first();
    }

    public function basts(): HasMany
    {
        return $this->hasMany(Bast::class, 'acceptance_submission_id');
    }

    /**
     * @return MorphMany<Evidence, $this>
     */
    public function evidences(): MorphMany
    {
        return $this->morphMany(Evidence::class, 'evidenceable');
    }

    /**
     * Submit finished features for the client to test (M15).
     *
     * @param  array{name: string, payment_term_id?: string|null, feature_lineage_keys: list<string>, extra_thread_ids?: list<string>, staging_url: string, access_notes?: string|null, evidences?: list<array{ac_lineage_key: string, files?: list<string>, note?: string|null}>}  $data
     */
    public static function submit(Project $project, User $admin, array $data): self
    {
        $version = $project->latestSealedPrdVersion();

        throw_if($version === null, ValidationException::withMessages(['feature_lineage_keys' => 'PRD proyek ini belum tersegel.']));

        $keys = array_values(array_unique($data['feature_lineage_keys'] ?? []));

        throw_if($keys === [] && ($data['extra_thread_ids'] ?? []) === [] && ($data['change_request_ids'] ?? []) === [], ValidationException::withMessages(['feature_lineage_keys' => 'Pilih minimal satu fitur, change request, atau tambahan bonus.']));

        $busy = $keys !== [] && MilestoneFeature::query()
            ->whereIn('feature_lineage_key', $keys)
            ->whereHas('milestone', fn (Builder $query): Builder => $query
                ->where('project_id', $project->getKey())
                ->whereHas('acceptanceSubmissions', fn (Builder $query): Builder => $query->whereIn('status', [AcceptanceStatus::Menunggu, AcceptanceStatus::Diterima, AcceptanceStatus::DeemedAccepted])))
            ->exists();

        throw_if($busy, ValidationException::withMessages(['feature_lineage_keys' => 'Ada fitur yang sedang menunggu tanggapan atau sudah diterima.']));

        return DB::transaction(function () use ($project, $admin, $data, $keys, $version): self {
            $milestone = $project->milestones()->create([
                'name' => $data['name'],
                'payment_term_id' => $keys === [] ? null : ($data['payment_term_id'] ?? $project->plannedTermFor($keys)),
                'position' => $project->milestones()->count() + 1,
            ]);

            foreach ($keys as $key) {
                $milestone->milestoneFeatures()->create(['feature_lineage_key' => $key]);
            }

            return self::openRound($milestone, $version, $admin, $data);
        });
    }

    /**
     * Acceptance criteria of the submitted features, as of the sealed PRD version.
     *
     * @return Collection<int, PrdValue>
     */
    public function acceptanceCriteria(): Collection
    {
        $features = $this->milestone->milestoneFeatures()->pluck('feature_lineage_key');

        return PrdValue::query()
            ->whereHas('prdVariable.prdFeature', fn (Builder $query): Builder => $query
                ->where('prd_version_id', $this->prd_version_id)
                ->whereIn('lineage_key', $features))
            ->whereNotNull('ac_code')
            ->with('prdVariable.prdFeature')
            ->get()
            ->filter(fn (PrdValue $value): bool => $value->isAcceptanceCriterion())
            ->sortBy('ac_code', SORT_NATURAL)
            ->values();
    }

    /**
     * A bonus-only submission has no acceptance criteria, so it can only be accepted (with notes).
     */
    public function hasAcceptanceCriteria(): bool
    {
        return $this->milestone->milestoneFeatures()->exists();
    }

    public function isAwaitingResponse(): bool
    {
        return $this->status === AcceptanceStatus::Menunggu;
    }

    public function accept(Pic $pic): void
    {
        throw_unless($this->isAwaitingResponse(), LogicException::class, 'Pengajuan ini tidak sedang menunggu tanggapan.');

        DB::transaction(function () use ($pic): void {
            $this->update([
                'status' => AcceptanceStatus::Diterima,
                'responded_at' => now(),
                'responded_by_pic_id' => $pic->getKey(),
            ]);

            Bast::issueFor($this);
        });
    }

    /**
     * Reject with one reason per failing AC; a reason must point at an AC of this submission (AC-M15-03).
     *
     * @param  list<array{ac_lineage_key: string, reason: string}>  $rejections
     */
    public function reject(Pic $pic, array $rejections): void
    {
        throw_unless($this->isAwaitingResponse(), LogicException::class, 'Pengajuan ini tidak sedang menunggu tanggapan.');

        $criteria = $this->acceptanceCriteria()->pluck('lineage_key')->all();
        $rejections = array_values(array_filter($rejections, fn (array $rejection): bool => filled($rejection['ac_lineage_key'] ?? null) && filled($rejection['reason'] ?? null)));

        throw_if($rejections === [], ValidationException::withMessages(['rejections' => 'Pilih AC yang tidak sesuai beserta alasannya.']));

        foreach ($rejections as $rejection) {
            throw_unless(in_array($rejection['ac_lineage_key'], $criteria, true), ValidationException::withMessages(['rejections' => 'AC yang dipilih bukan bagian dari pengajuan ini.']));
        }

        DB::transaction(function () use ($pic, $rejections): void {
            foreach ($rejections as $rejection) {
                $this->acceptanceRejections()->create([
                    'ac_lineage_key' => $rejection['ac_lineage_key'],
                    'reason' => $rejection['reason'],
                ]);
            }

            $this->update([
                'status' => AcceptanceStatus::Ditolak,
                'responded_at' => now(),
                'responded_by_pic_id' => $pic->getKey(),
            ]);
        });
    }

    public function cancel(): void
    {
        throw_unless($this->isAwaitingResponse(), LogicException::class, 'Hanya pengajuan yang menunggu tanggapan yang bisa dibatalkan.');

        $this->update(['status' => AcceptanceStatus::Batal]);
    }

    /**
     * Mark silent submissions as deemed accepted at their deadline, not at the time the job runs
     * (AC-M15-05). Undelivered notices never count (AC-M15-10).
     */
    public static function processDeemedAcceptance(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $count = 0;

        self::query()
            ->where('status', AcceptanceStatus::Menunggu)
            ->where('notification_status', OutboxStatus::Terkirim)
            ->where('deadline_at', '<=', $now)
            ->each(function (self $submission) use (&$count): void {
                $submission->update([
                    'status' => AcceptanceStatus::DeemedAccepted,
                    'responded_at' => $submission->deadline_at,
                ]);
                $count++;
            });

        return $count;
    }

    /**
     * @return HasMany<AcceptanceExtra, $this>
     */
    public function acceptanceExtras(): HasMany
    {
        return $this->hasMany(AcceptanceExtra::class);
    }

    /**
     * Bonus and change-request decisions that are not yet part of a waiting or accepted submission.
     *
     * @return Builder<ForumThread>
     */
    public static function deliverableRequests(Project $project): Builder
    {
        return ForumThread::query()
            ->where('project_id', $project->getKey())
            ->whereIn('processed_action', [ForumProcessedAction::Bonus, ForumProcessedAction::ChangeRequest])
            ->whereNotIn('id', AcceptanceExtra::query()
                ->whereHas('acceptanceSubmission', fn (Builder $query): Builder => $query->whereIn('status', [AcceptanceStatus::Menunggu, AcceptanceStatus::Diterima, AcceptanceStatus::DeemedAccepted]))
                ->select('forum_thread_id'));
    }

    /**
     * @return Builder<ForumThread>
     */
    public static function deliverableBonusThreads(Project $project): Builder
    {
        return self::deliverableRequests($project)->where('processed_action', ForumProcessedAction::Bonus);
    }

    /**
     * @return Builder<ForumThread>
     */
    public static function deliverableChangeRequests(Project $project): Builder
    {
        return self::deliverableRequests($project)->where('processed_action', ForumProcessedAction::ChangeRequest);
    }

    /**
     * The client's remark on a bonus item; it does not change the submission's status.
     */
    public function noteExtra(string $extraId, string $note): void
    {
        throw_unless($this->isAwaitingResponse(), LogicException::class, 'Pengajuan ini tidak sedang menunggu tanggapan.');

        $this->acceptanceExtras()->findOrFail($extraId)->update(['client_note' => $note, 'client_noted_at' => now()]);
    }

    /**
     * Open a new round (submission) for a milestone: deadline, extras and evidence.
     *
     * @param  array<string, mixed>  $data
     */
    private static function openRound(Milestone $milestone, PrdVersion $version, User $admin, array $data): self
    {
        $project = $milestone->project;

        $period = (int) Setting::get(Setting::AcceptancePeriodDays);
        $notifiedAt = now();

        $submission = $milestone->acceptanceSubmissions()->create([
            'fix_notes' => $data['fix_notes'] ?? null,
            'prd_version_id' => $version->getKey(),
            'staging_url' => $data['staging_url'],
            'access_notes' => $data['access_notes'] ?? null,
            'period_days' => $period,
            'notified_at' => $notifiedAt,
            'deadline_at' => $notifiedAt->copy()->addWeekdays($period),
            'notification_status' => OutboxStatus::Terkirim,
            'status' => AcceptanceStatus::Menunggu,
        ]);

        $deliverable = self::deliverableRequests($project)->get()->keyBy('id');

        foreach (array_unique([...($data['extra_thread_ids'] ?? []), ...($data['change_request_ids'] ?? [])]) as $threadId) {
            $thread = $deliverable->get($threadId);

            throw_if($thread === null, ValidationException::withMessages(['extra_thread_ids' => 'Tambahan harus permintaan bonus atau change request yang belum diserahkan.']));

            $submission->acceptanceExtras()->create(['forum_thread_id' => $threadId, 'kind' => $thread->processed_action]);
        }

        $criteria = $submission->acceptanceCriteria()->pluck('lineage_key')->all();

        foreach ($data['evidences'] ?? [] as $evidence) {
            if (! in_array($evidence['ac_lineage_key'] ?? null, $criteria, true)) {
                continue;
            }

            foreach ($evidence['files'] ?? [] as $path) {
                $submission->evidences()->create([
                    'ac_lineage_key' => $evidence['ac_lineage_key'],
                    'file_id' => StoredFile::fromDisk('local', $path, $admin, $submission)->getKey(),
                    'note' => $evidence['note'] ?? null,
                    'created_by_type' => $admin->getMorphClass(),
                    'created_by_id' => $admin->getKey(),
                ]);
            }

            if (($evidence['files'] ?? []) === [] && filled($evidence['note'] ?? null)) {
                $submission->evidences()->create([
                    'ac_lineage_key' => $evidence['ac_lineage_key'],
                    'note' => $evidence['note'],
                    'created_by_type' => $admin->getMorphClass(),
                    'created_by_id' => $admin->getKey(),
                ]);
            }
        }

        return $submission;
    }

    /**
     * Rejected: fix, then submit the same milestone again as a new round. The rejected
     * round stays untouched as history.
     *
     * @param  array{staging_url: string, access_notes?: string|null, fix_notes: string, extra_thread_ids?: list<string>, evidences?: list<array<string, mixed>>}  $data
     */
    public function resubmit(User $admin, array $data): self
    {
        throw_unless($this->status === AcceptanceStatus::Ditolak, LogicException::class, 'Hanya pengajuan yang ditolak yang bisa diajukan ulang.');
        throw_unless($this->isLatestRound(), LogicException::class, 'Milestone ini sudah punya putaran yang lebih baru.');
        throw_if(blank($data['fix_notes'] ?? null), ValidationException::withMessages(['fix_notes' => 'Jelaskan apa yang sudah diperbaiki.']));

        return DB::transaction(fn (): self => self::openRound($this->milestone, $this->prdVersion, $admin, [
            ...$data,
            'extra_thread_ids' => array_values(array_unique([...$this->acceptanceExtras()->pluck('forum_thread_id')->all(), ...($data['extra_thread_ids'] ?? [])])),
        ]));
    }

    public function isLatestRound(): bool
    {
        return $this->milestone->acceptanceSubmissions()->where('id', '>', $this->getKey())->doesntExist();
    }

    public function roundNumber(): int
    {
        return $this->milestone->acceptanceSubmissions()->where('id', '<=', $this->getKey())->count();
    }
}
