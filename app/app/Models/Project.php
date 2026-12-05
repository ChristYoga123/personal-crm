<?php

namespace App\Models;

use App\Enums\AcceptanceStatus;
use App\Enums\ApprovalParty;
use App\Enums\BriefItemKind;
use App\Enums\ContractVersionStatus;
use App\Enums\DescriptionSource;
use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PrdVersionStatus;
use App\Enums\ProjectStatus;
use App\Enums\TaskType;
use App\Enums\TicketStatus;
use Carbon\CarbonInterface;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

#[Fillable(['client_id', 'parent_project_id', 'name', 'code', 'status', 'contract_value', 'start_date', 'end_date', 'needs_price_review', 'skip_prd_gate'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'contract_value' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'needs_price_review' => 'boolean',
            'skip_prd_gate' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /**
     * @return HasMany<ProjectDomain, $this>
     */
    public function projectDomains(): HasMany
    {
        return $this->hasMany(ProjectDomain::class, 'project_id');
    }

    /**
     * @return HasMany<PaymentTerm, $this>
     */
    public function paymentTerms(): HasMany
    {
        return $this->hasMany(PaymentTerm::class, 'project_id');
    }

    /**
     * @return HasOne<Prd, $this>
     */
    public function prd(): HasOne
    {
        return $this->hasOne(Prd::class, 'project_id');
    }

    /**
     * The PRD of this project with its current version, creating an empty v0.1 draft on first use.
     */
    public function currentPrdVersion(): PrdVersion
    {
        $prd = $this->prd()->firstOrCreate();

        if ($prd->current_version_id !== null) {
            return $prd->currentVersion()->firstOrFail();
        }

        $version = $prd->prdVersions()->create([
            'label' => 'v0.1',
            'major' => 0,
            'minor' => 1,
            'status' => PrdVersionStatus::Draf,
            'created_by' => auth()->id(),
        ]);

        $prd->update(['current_version_id' => $version->getKey()]);

        return $version;
    }

    /**
     * @return HasMany<Brief, $this>
     */
    public function briefs(): HasMany
    {
        return $this->hasMany(Brief::class, 'project_id');
    }

    /**
     * @return HasMany<ForumThread, $this>
     */
    public function forumThreads(): HasMany
    {
        return $this->hasMany(ForumThread::class, 'project_id');
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'project_id');
    }

    /**
     * The project's contract (one per project; amendments are new versions of it).
     */
    public function contract(): ?Contract
    {
        return $this->contracts()->oldest()->first();
    }

    /**
     * Contract versions waiting for the client's approval.
     */
    public function contractsNeedingClientCount(): int
    {
        return ContractVersion::query()
            ->whereRelation('contract', 'project_id', $this->getKey())
            ->where('status', ContractVersionStatus::Review)
            ->whereDoesntHave('approvals', fn (Builder $query): Builder => $query->where('party', ApprovalParty::Pic)->whereNull('revoked_at'))
            ->count();
    }

    /**
     * @return HasMany<Baseline, $this>
     */
    public function baselines(): HasMany
    {
        return $this->hasMany(Baseline::class, 'project_id');
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'project_id');
    }

    /**
     * @return HasMany<BoardColumn, $this>
     */
    public function boardColumns(): HasMany
    {
        return $this->hasMany(BoardColumn::class, 'project_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'project_id');
    }

    /**
     * @return HasMany<TestScenario, $this>
     */
    public function testScenarios(): HasMany
    {
        return $this->hasMany(TestScenario::class, 'project_id');
    }

    /**
     * @return HasMany<Milestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class, 'project_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'project_id');
    }

    /**
     * @return HasMany<AuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class, 'project_id');
    }

    /**
     * @return BelongsToMany<Pic, $this>
     */
    public function pics(): BelongsToMany
    {
        return $this->belongsToMany(Pic::class, 'project_pic')
            ->using(ProjectPic::class)
            ->withPivot(['assigned_at', 'revoked_at'])
            ->withTimestamps();
    }

    /**
     * Projects a client account may open: it is an active PIC of the project and the client is active.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    #[Scope]
    protected function visibleToClientUser(Builder $query, User $user): Builder
    {
        return $query
            ->whereRelation('client', 'is_active', true)
            ->whereHas('pics', fn (Builder $pics): Builder => $pics
                ->where('pics.user_id', $user->getKey())
                ->where('pics.is_active', true)
                ->whereNull('project_pic.revoked_at'));
    }

    /**
     * The newest PRD version the client may read; drafts are never shown (AC-M06-07).
     */
    public function clientVisiblePrdVersion(): ?PrdVersion
    {
        return $this->prd?->prdVersions()
            ->where('status', '!=', PrdVersionStatus::Draf)
            ->orderByDesc('major')
            ->orderByDesc('minor')
            ->first();
    }

    /**
     * The PIC profile of a client account on this project, if any.
     */
    public function picFor(User $user): ?Pic
    {
        return $this->pics()->where('pics.user_id', $user->getKey())->first();
    }

    /**
     * @var list<array{name: string, is_done_column: bool}>
     */
    public const DefaultBoardColumns = [
        ['name' => 'Backlog', 'is_done_column' => false],
        ['name' => 'Dikerjakan', 'is_done_column' => false],
        ['name' => 'Review / Uji', 'is_done_column' => false],
        ['name' => 'Selesai', 'is_done_column' => true],
    ];

    /**
     * The project's board columns, creating the standard four on first use.
     *
     * @return Collection<int, BoardColumn>
     */
    public function ensureBoardColumns(): Collection
    {
        if (! $this->boardColumns()->exists()) {
            foreach (self::DefaultBoardColumns as $position => $column) {
                $this->boardColumns()->create([...$column, 'position' => $position]);
            }
        }

        return $this->boardColumns()->orderBy('position')->get();
    }

    public function latestSealedPrdVersion(): ?PrdVersion
    {
        return $this->prd?->prdVersions()
            ->where('status', PrdVersionStatus::Tersegel)
            ->orderByDesc('major')
            ->orderByDesc('minor')
            ->first();
    }

    /**
     * One task per feature of the latest sealed PRD, with its acceptance criteria as checklist.
     * Running it again only adds features and criteria that are not on the board yet.
     *
     * @return array{tasks: int, items: int}
     */
    public function generateTasksFromPrd(): array
    {
        $version = $this->latestSealedPrdVersion();

        throw_if($version === null, LogicException::class, 'Belum ada PRD tersegel untuk proyek ini.');

        return DB::transaction(function () use ($version): array {
            $backlog = $this->ensureBoardColumns()->first();
            $created = 0;
            $added = 0;

            $features = $version->prdFeatures()
                ->with(['prdVariables' => fn ($query) => $query->orderBy('position'), 'prdVariables.prdValues' => fn ($query) => $query->orderBy('position')])
                ->orderBy('position')
                ->get();

            foreach ($features as $feature) {
                $task = $this->tasks()->where('feature_lineage_key', $feature->lineage_key)->first();

                if ($task === null) {
                    $task = $this->tasks()->create([
                        'board_column_id' => $backlog->getKey(),
                        'rank' => Task::bottomRankOf($backlog),
                        'title' => $feature->title,
                        'description' => $feature->description,
                        'description_source' => DescriptionSource::Copied,
                        'type' => TaskType::Fitur,
                        'feature_lineage_key' => $feature->lineage_key,
                    ]);
                    $created++;
                }

                $known = $task->checklistItems()->whereNotNull('ac_lineage_key')->pluck('ac_lineage_key')->all();
                $position = (int) $task->checklistItems()->max('position');

                foreach ($feature->prdVariables as $variable) {
                    foreach ($variable->prdValues as $value) {
                        if (! $value->isAcceptanceCriterion() || in_array($value->lineage_key, $known, true)) {
                            continue;
                        }

                        $task->checklistItems()->create([
                            'ac_lineage_key' => $value->lineage_key,
                            'label' => "{$value->ac_code} · {$variable->name} = {$value->value_label} → {$value->decision}",
                            'position' => ++$position,
                        ]);
                        $added++;
                    }
                }
            }

            return ['tasks' => $created, 'items' => $added];
        });
    }

    /**
     * Progress per feature for the client portal: counts only, never the cards (AC-M13-09).
     *
     * @return array<string, array{done: int, total: int}>
     */
    public function featureProgress(): array
    {
        return TaskChecklistItem::query()
            ->whereNotNull('ac_lineage_key')
            ->whereHas('task', fn (Builder $query): Builder => $query->where('project_id', $this->getKey())->whereNotNull('feature_lineage_key'))
            ->with('task:id,feature_lineage_key')
            ->get()
            ->groupBy(fn (TaskChecklistItem $item): string => $item->task->feature_lineage_key)
            ->map(fn ($items): array => ['done' => $items->where('is_done', true)->count(), 'total' => $items->count()])
            ->all();
    }

    /**
     * Whether a sealed contract exists. Until the contract module (M10) is built, deemed
     * acceptance therefore has no contractual basis and needs the admin's confirmation (AC-M15-06).
     */
    public function hasSealedContract(): bool
    {
        return ContractVersion::query()
            ->whereRelation('contract', 'project_id', $this->getKey())
            ->where('status', ContractVersionStatus::Tersegel)
            ->exists();
    }

    /**
     * Milestone plan of the latest sealed PRD: feature lineage key => planned payment term id.
     *
     * @return array<string, string>
     */
    public function plannedTermsByFeature(): array
    {
        $version = $this->latestSealedPrdVersion();

        if ($version === null) {
            return [];
        }

        return $version->prdFeatures()->whereNotNull('payment_term_id')->pluck('payment_term_id', 'lineage_key')->all();
    }

    /**
     * The single planned term shared by the given features, or null when they differ or have none.
     *
     * @param  list<string>  $featureKeys
     */
    public function plannedTermFor(array $featureKeys): ?string
    {
        $terms = collect($this->plannedTermsByFeature())->only($featureKeys)->unique()->values();

        return $terms->count() === 1 ? $terms->first() : null;
    }

    /**
     * Discussion threads on this project's PRD that are still open (admin needs to answer or resolve).
     */
    public function openDiscussionCount(): int
    {
        return Comment::query()
            ->whereNull('parent_id')
            ->whereNull('resolved_at')
            ->whereIn('prd_version_id', PrdVersion::query()->select('id')->whereHas('prd', fn (Builder $query): Builder => $query->where('project_id', $this->getKey())))
            ->count();
    }

    /**
     * Client requests that have not been decided yet.
     */
    public function openRequestCount(): int
    {
        return $this->forumThreads()->where('status', ForumThreadStatus::Terbuka)->count();
    }

    /**
     * Acceptance submissions waiting for the client's response.
     */
    public function awaitingAcceptanceCount(): int
    {
        return AcceptanceSubmission::query()
            ->whereIn('milestone_id', $this->milestones()->select('id'))
            ->where('status', AcceptanceStatus::Menunggu)
            ->count();
    }

    /**
     * Issued invoices the client still has to pay.
     */
    public function unpaidInvoiceCount(): int
    {
        return $this->invoices()->where('status', InvoiceStatus::Terbit)->count();
    }

    /**
     * New tickets the team has not looked at yet.
     */
    public function ticketsNeedingTeamCount(): int
    {
        return $this->tickets()->where('status', TicketStatus::Baru)->count();
    }

    /**
     * Tickets waiting for the client: a confirmation or more information.
     */
    public function ticketsNeedingClientCount(): int
    {
        return $this->tickets()->whereIn('status', [TicketStatus::MenungguKonfirmasi, TicketStatus::MenungguInfoKlien])->count();
    }

    /**
     * End of the warranty from the latest BAST, or null before the first BAST.
     */
    public function warrantyEndsOn(): ?CarbonInterface
    {
        $endsOn = Bast::query()
            ->whereHas('acceptanceSubmission.milestone', fn (Builder $query): Builder => $query->where('project_id', $this->getKey()))
            ->max('warranty_ends_on');

        return $endsOn ? Carbon::parse($endsOn) : null;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function parentProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'parent_project_id');
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function followUpProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'parent_project_id');
    }

    /**
     * Requests decided as "simpan untuk fase berikutnya" that no follow-up project has picked up yet.
     *
     * @return HasMany<ForumThread, $this>
     */
    public function deferredRequests(): HasMany
    {
        return $this->forumThreads()
            ->where('processed_action', ForumProcessedAction::OutOfScope)
            ->whereNull('linked_id');
    }

    /**
     * Start the next phase as its own project: same client and PICs, its own PRD, terms, and invoices.
     * Deferred requests come along as feature candidates in a brief, ready for "Impor dari brief".
     *
     * @param  list<string>  $deferredRequestIds
     */
    public function startFollowUp(User $admin, string $name, string $code, array $deferredRequestIds = []): Project
    {
        return DB::transaction(function () use ($admin, $name, $code, $deferredRequestIds): Project {
            $followUp = self::query()->create([
                'client_id' => $this->client_id,
                'parent_project_id' => $this->getKey(),
                'name' => $name,
                'code' => $code,
                'status' => ProjectStatus::Draft,
            ]);

            $followUp->pics()->attach(
                $this->pics()->wherePivotNull('revoked_at')->pluck('pics.id')->mapWithKeys(fn (string $id): array => [$id => ['assigned_at' => now()]])->all(),
            );

            $requests = $this->deferredRequests()->whereKey($deferredRequestIds)->orderBy('created_at')->get();

            if ($requests->isNotEmpty()) {
                $brief = $followUp->briefs()->create([
                    'title' => "Lanjutan dari {$this->name}",
                    'body' => 'Permintaan yang disimpan untuk fase berikutnya di proyek '.$this->name.'.',
                    'meeting_at' => now(),
                    'created_by' => $admin->getKey(),
                ]);

                foreach ($requests as $request) {
                    $item = $brief->briefItems()->create([
                        'text' => $request->title,
                        'kind' => BriefItemKind::KandidatFitur,
                    ]);

                    $request->update(['linked_type' => $item->getMorphClass(), 'linked_id' => $item->getKey()]);
                }
            }

            return $followUp;
        });
    }
}
