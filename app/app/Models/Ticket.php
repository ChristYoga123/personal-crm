<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Enums\TaskType;
use App\Enums\TaskPriority;
use App\Enums\ForumThreadLabel;
use App\Enums\ChangeRequestDecision;
use App\Enums\TicketCloseReason;
use App\Enums\TicketSeverity;
use App\Enums\TicketSource;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['project_id', 'number', 'source', 'reporter_type', 'reporter_id', 'title', 'description', 'type', 'severity', 'status', 'close_reason', 'cr_decision', 'estimate_amount', 'timeline_impact_days', 'duplicate_of_id', 'resolution_evidence', 'resolution_environment', 'waiting_since', 'auto_close_at', 'closed_at', 'reopen_count', 'needs_ac_review', 'triaged_at', 'triaged_by', 'forum_thread_id'])]
class Ticket extends Model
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
            'number' => 'integer',
            'source' => TicketSource::class,
            'type' => TicketType::class,
            'severity' => TicketSeverity::class,
            'status' => TicketStatus::class,
            'close_reason' => TicketCloseReason::class,
            'cr_decision' => ChangeRequestDecision::class,
            'estimate_amount' => 'integer',
            'timeline_impact_days' => 'integer',
            'waiting_since' => 'datetime',
            'auto_close_at' => 'datetime',
            'closed_at' => 'datetime',
            'reopen_count' => 'integer',
            'needs_ac_review' => 'boolean',
            'triaged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reporter(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'duplicate_of_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function triagedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triaged_by');
    }

    /**
     * @return HasMany<TicketAc, $this>
     */
    public function ticketAc(): HasMany
    {
        return $this->hasMany(TicketAc::class, 'ticket_id');
    }

    /**
     * @return HasMany<TicketRecording, $this>
     */
    public function ticketRecordings(): HasMany
    {
        return $this->hasMany(TicketRecording::class, 'ticket_id');
    }

    /**
     * @return HasMany<TicketEvent, $this>
     */
    public function ticketEvents(): HasMany
    {
        return $this->hasMany(TicketEvent::class, 'ticket_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'ticket_id');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'ticket_id');
    }

    /**
     * Screenshots and files attached by the reporter.
     *
     * @return MorphMany<StoredFile, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(StoredFile::class, 'owner');
    }

    /**
     * The request this ticket was moved to when it turned out not to be a bug.
     *
     * @return BelongsTo<ForumThread, $this>
     */
    public function forumThread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'forum_thread_id');
    }

    public function code(): string
    {
        return '#'.$this->number;
    }

    /**
     * A client or admin reports a problem (AC-M12-01: starts as `baru`, affects no invoice).
     *
     * @param  list<string>  $attachmentPaths  paths on the local disk
     */
    public static function open(Project $project, User $reporter, string $title, string $description, array $attachmentPaths = [], ?TicketSeverity $severity = null, ?TicketSource $source = null): self
    {
        return DB::transaction(function () use ($project, $reporter, $title, $description, $attachmentPaths, $severity, $source): self {
            $ticket = $project->tickets()->create([
                'number' => ((int) $project->tickets()->lockForUpdate()->max('number')) + 1,
                'source' => $source ?? ($reporter->isClient() ? TicketSource::Portal : TicketSource::Admin),
                'reporter_type' => $reporter->getMorphClass(),
                'reporter_id' => $reporter->getKey(),
                'title' => $title,
                'description' => $description,
                'severity' => $severity,
                'type' => TicketType::BelumTriase,
                'status' => TicketStatus::Baru,
            ]);

            foreach ($attachmentPaths as $path) {
                StoredFile::fromDisk('local', $path, $reporter, $ticket);
            }

            $ticket->record('dibuat', $reporter, null, TicketStatus::Baru);

            return $ticket;
        });
    }

    /**
     * A message in the ticket conversation. A client answer to "menunggu info" puts the ticket back with the team.
     */
    public function reply(User $author, string $body): void
    {
        throw_if($this->status === TicketStatus::Ditutup, ValidationException::withMessages(['body' => 'Tiket sudah ditutup.']));

        DB::transaction(function () use ($author, $body): void {
            $from = $this->status;

            if ($author->isClient() && $from === TicketStatus::MenungguInfoKlien) {
                $this->update([
                    'status' => $this->type === TicketType::BelumTriase ? TicketStatus::Baru : TicketStatus::Ditriase,
                    'waiting_since' => null,
                    'auto_close_at' => null,
                ]);
            } else {
                $this->touch();
            }

            $this->record('pesan', $author, $from, $this->status, $body);
        });
    }

    /**
     * The admin decides what the ticket is.
     *
     * - bug: becomes a Bug task in the backlog and is worked on;
     * - help: the answer is given and the client is asked to confirm;
     * - duplicate: linked to the original and closed (AC-M12-08);
     * - not a bug: moved to Permintaan, where it is decided as CR / bonus / later.
     */
    public function triage(User $admin, TicketType $type, string $note, ?TicketSeverity $severity = null, ?Ticket $duplicateOf = null): void
    {
        throw_if(in_array($this->status, [TicketStatus::Ditutup, TicketStatus::MenungguKonfirmasi], true), ValidationException::withMessages(['type' => 'Tiket ini sudah tidak bisa ditinjau ulang.']));
        throw_if($type === TicketType::BelumTriase, ValidationException::withMessages(['type' => 'Pilih jenis tiket.']));
        throw_if($type === TicketType::Duplikat && ($duplicateOf === null || $duplicateOf->is($this) || $duplicateOf->project_id !== $this->project_id), ValidationException::withMessages(['duplicate_of_id' => 'Pilih tiket asal di proyek yang sama.']));

        DB::transaction(function () use ($admin, $type, $note, $severity, $duplicateOf): void {
            $from = $this->status;
            $this->fill([
                'type' => $type,
                'severity' => $severity ?? $this->severity,
                'triaged_at' => now(),
                'triaged_by' => $admin->getKey(),
            ]);

            match ($type) {
                TicketType::Bug => $this->startFix($admin),
                TicketType::BukanMasalah => $this->askForConfirmation($note),
                TicketType::Duplikat => $this->close(TicketCloseReason::Duplikat, ['duplicate_of_id' => $duplicateOf->getKey()]),
                TicketType::Cr => $this->close(TicketCloseReason::Dialihkan, [
                    'forum_thread_id' => ForumThread::start($this->project, $this->reporter instanceof User ? $this->reporter : $admin, $this->title, ForumThreadLabel::Kebutuhan, $this->description."\n\n(Dari tiket {$this->code()})")->getKey(),
                ]),
            };

            $this->record('ditinjau', $admin, $from, $this->status, $type->getLabel().' · '.$note);
        });
    }

    /**
     * The team needs something from the client; silence closes the ticket as "tidak dapat diproses" (AC-M12-14).
     */
    public function requestInfo(User $admin, string $question): void
    {
        throw_if($this->status === TicketStatus::Ditutup, ValidationException::withMessages(['question' => 'Tiket sudah ditutup.']));

        DB::transaction(function () use ($admin, $question): void {
            $from = $this->status;
            $this->update(['status' => TicketStatus::MenungguInfoKlien, ...$this->waitingWindow()]);
            $this->record('minta_info', $admin, $from, $this->status, $question);
        });
    }

    /**
     * The fix is live: the admin says what changed and where; the client confirms (AC-M12-11).
     */
    public function resolve(User $admin, string $evidence, ?string $environment = null): void
    {
        throw_unless(in_array($this->status, [TicketStatus::Ditriase, TicketStatus::Dikerjakan], true), ValidationException::withMessages(['resolution_evidence' => 'Hanya tiket yang sedang diperbaiki yang bisa ditandai selesai.']));

        DB::transaction(function () use ($admin, $evidence, $environment): void {
            $from = $this->status;
            $this->fill(['resolution_evidence' => $evidence, 'resolution_environment' => $environment]);
            $this->askForConfirmation(null);
            $this->record('diselesaikan', $admin, $from, $this->status, $evidence);
        });
    }

    /**
     * The client says it works now (AC-M12-12).
     */
    public function confirm(User $client): void
    {
        throw_unless($this->status === TicketStatus::MenungguKonfirmasi, ValidationException::withMessages(['ticket' => 'Tiket tidak sedang menunggu konfirmasi.']));

        DB::transaction(function () use ($client): void {
            $this->close(TicketCloseReason::Dikonfirmasi);
            $this->record('dikonfirmasi', $client, TicketStatus::MenungguKonfirmasi, TicketStatus::Ditutup);
        });
    }

    /**
     * Still broken, or broken again shortly after closing: back to work, linked tasks back to the backlog (AC-M12-12).
     */
    public function reopen(User $client, string $reason): void
    {
        throw_unless($this->canBeReopened(), ValidationException::withMessages(['reason' => 'Tiket ini tidak bisa dibuka kembali. Silakan buat tiket baru.']));

        DB::transaction(function () use ($client, $reason): void {
            $from = $this->status;

            $this->update([
                'status' => $this->type === TicketType::Bug ? TicketStatus::Dikerjakan : TicketStatus::Ditriase,
                'close_reason' => null,
                'closed_at' => null,
                'waiting_since' => null,
                'auto_close_at' => null,
                'reopen_count' => $this->reopen_count + 1,
            ]);

            $backlog = $this->project->ensureBoardColumns()->first();

            foreach ($this->tasks()->whereNotNull('completed_at')->get() as $task) {
                $task->moveTo($backlog, 0);
            }

            $this->record('dibuka_kembali', $client, $from, $this->status, $reason);
        });
    }

    /**
     * Waiting for confirmation, or closed as fixed within the reopen window.
     */
    public function canBeReopened(): bool
    {
        if ($this->status === TicketStatus::MenungguKonfirmasi) {
            return true;
        }

        return $this->status === TicketStatus::Ditutup
            && in_array($this->close_reason, [TicketCloseReason::Dikonfirmasi, TicketCloseReason::TanpaKonfirmasi], true)
            && $this->closed_at?->gt(now()->subDays((int) Setting::get(Setting::TicketReopenDays)));
    }

    /**
     * Close tickets whose waiting window passed, at the deadline itself (AC-M12-13, AC-M12-14).
     */
    public static function processAutoClose(): int
    {
        $count = 0;

        $due = self::query()
            ->whereIn('status', [TicketStatus::MenungguKonfirmasi, TicketStatus::MenungguInfoKlien])
            ->where('auto_close_at', '<=', now())
            ->get();

        foreach ($due as $ticket) {
            DB::transaction(function () use ($ticket): void {
                $from = $ticket->status;
                $closedAt = $ticket->auto_close_at;

                $ticket->close($from === TicketStatus::MenungguKonfirmasi ? TicketCloseReason::TanpaKonfirmasi : TicketCloseReason::TidakDapatDiproses, ['closed_at' => $closedAt]);
                $ticket->record('tutup_otomatis', null, $from, TicketStatus::Ditutup, $ticket->close_reason->getLabel(), $closedAt);
            });

            $count++;
        }

        return $count;
    }

    protected function startFix(User $admin): void
    {
        $this->status = TicketStatus::Dikerjakan;
        $this->save();

        if ($this->tasks()->exists()) {
            return;
        }

        $backlog = $this->project->ensureBoardColumns()->first();

        $this->project->tasks()->create([
            'board_column_id' => $backlog->getKey(),
            'rank' => Task::bottomRankOf($backlog),
            'title' => "[Tiket {$this->code()}] {$this->title}",
            'type' => TaskType::Bug,
            'priority' => match ($this->severity) {
                TicketSeverity::Kritis => TaskPriority::Mendesak,
                TicketSeverity::Tinggi => TaskPriority::Tinggi,
                TicketSeverity::Rendah => TaskPriority::Rendah,
                default => TaskPriority::Sedang,
            },
            'description' => "Laporan klien:\n{$this->description}",
            'description_source' => 'copied',
            'ticket_id' => $this->getKey(),
        ]);
    }

    protected function askForConfirmation(?string $answer): void
    {
        $this->fill(['status' => TicketStatus::MenungguKonfirmasi, ...$this->waitingWindow()]);

        if ($answer !== null && $this->resolution_evidence === null) {
            $this->resolution_evidence = $answer;
        }

        $this->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function close(TicketCloseReason $reason, array $attributes = []): void
    {
        $this->fill([
            'status' => TicketStatus::Ditutup,
            'close_reason' => $reason,
            'closed_at' => now(),
            'waiting_since' => null,
            'auto_close_at' => null,
            ...$attributes,
        ])->save();
    }

    /**
     * @return array{waiting_since: Carbon, auto_close_at: Carbon}
     */
    protected function waitingWindow(): array
    {
        return [
            'waiting_since' => now(),
            'auto_close_at' => now()->addWeekdays((int) Setting::get(Setting::TicketAutoCloseDays)),
        ];
    }

    protected function record(string $action, ?User $actor, ?TicketStatus $from, ?TicketStatus $to, ?string $note = null, ?Carbon $at = null): void
    {
        $this->ticketEvents()->create([
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'note' => $note,
            'occurred_at' => $at ?? now(),
        ]);
    }
}
