<?php

namespace Tests\Feature;

use App\Enums\ForumThreadLabel;
use App\Enums\TaskType;
use App\Enums\TicketCloseReason;
use App\Enums\TicketSeverity;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Filament\Admin\Resources\Projects\Pages\ProjectTickets as AdminProjectTickets;
use App\Filament\Client\Resources\Projects\Pages\ProjectTickets;
use App\Models\Pic;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected Pic $pic;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);
    }

    private function report(string $title = 'Tombol simpan tidak merespons'): Ticket
    {
        return Ticket::open($this->project, $this->pic->user, $title, 'Klik simpan, tidak terjadi apa-apa.');
    }

    public function test_client_reports_a_problem_with_a_screenshot(): void
    {
        Storage::fake('local');
        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        Livewire::test(ProjectTickets::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('openTicket')->table(), [
                'title' => 'Laporan stok kosong',
                'description' => 'Buka laporan stok, tabel kosong.',
                'severity' => TicketSeverity::Tinggi->value,
                'attachments' => [UploadedFile::fake()->image('stok.png')],
            ])
            ->assertHasNoFormErrors();

        $ticket = $this->project->tickets()->sole();

        $this->assertSame(1, $ticket->number);
        $this->assertSame(TicketStatus::Baru, $ticket->status);
        $this->assertSame(TicketType::BelumTriase, $ticket->type);
        $this->assertSame(1, $ticket->attachments()->count());
        $this->assertSame(1, $this->project->ticketsNeedingTeamCount());
        $this->assertSame(0, $this->project->invoices()->count());
    }

    public function test_bug_becomes_a_task_then_the_client_confirms_the_fix(): void
    {
        $ticket = $this->report();

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(AdminProjectTickets::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('triageTicket')->table($ticket), [
                'type' => TicketType::Bug->value,
                'severity' => TicketSeverity::Kritis->value,
                'note' => 'Terkonfirmasi, kami perbaiki.',
            ])
            ->assertHasNoFormErrors();

        $ticket->refresh();
        $task = $ticket->tasks()->sole();

        $this->assertSame(TicketStatus::Dikerjakan, $ticket->status);
        $this->assertSame(TaskType::Bug, $task->type);
        $this->assertStringContainsString('[Tiket #1]', $task->title);

        $ticket->resolve($this->admin, 'Validasi diperbaiki.', 'https://staging.contoh.id');

        $this->assertSame(TicketStatus::MenungguKonfirmasi, $ticket->status);
        $this->assertNotNull($ticket->auto_close_at);
        $this->assertSame(1, $this->project->ticketsNeedingClientCount());

        $ticket->confirm($this->pic->user);

        $this->assertSame(TicketStatus::Ditutup, $ticket->status);
        $this->assertSame(TicketCloseReason::Dikonfirmasi, $ticket->close_reason);
    }

    public function test_still_broken_reopens_and_sends_finished_tasks_back_to_backlog(): void
    {
        $ticket = $this->report();
        $ticket->triage($this->admin, TicketType::Bug, 'Kami cek.');
        $task = $ticket->tasks()->sole();
        $task->moveTo($this->project->boardColumns()->where('is_done_column', true)->sole(), 0, $this->admin);
        $ticket->resolve($this->admin, 'Sudah diperbaiki.');

        $ticket->reopen($this->pic->user, 'Masih tidak tersimpan di HP.');

        $this->assertSame(TicketStatus::Dikerjakan, $ticket->status);
        $this->assertSame(1, $ticket->reopen_count);
        $this->assertNull($task->fresh()->completed_at);
        $this->assertSame('Backlog', $task->fresh()->boardColumn->name);
    }

    public function test_silence_closes_at_the_deadline_without_confirmation(): void
    {
        $ticket = $this->report();
        $ticket->triage($this->admin, TicketType::BukanMasalah, 'Menu ada di Pengaturan > Pengguna.');
        $deadline = $ticket->auto_close_at;

        $this->travelTo($deadline->copy()->addHours(5));
        $this->assertSame(1, Ticket::processAutoClose());

        $ticket->refresh();
        $this->assertSame(TicketCloseReason::TanpaKonfirmasi, $ticket->close_reason);
        $this->assertTrue($ticket->closed_at->equalTo($deadline));
        $this->assertTrue($ticket->canBeReopened());
    }

    public function test_waiting_for_info_returns_to_the_team_when_the_client_answers_or_closes_when_silent(): void
    {
        $answered = $this->report('A');
        $answered->requestInfo($this->admin, 'Browser apa yang dipakai?');
        $answered->reply($this->pic->user, 'Chrome di Android.');

        $this->assertSame(TicketStatus::Baru, $answered->fresh()->status);

        $silent = $this->report('B');
        $silent->requestInfo($this->admin, 'Kirim screenshot?');
        $this->travelTo($silent->auto_close_at->copy()->addMinute());
        Ticket::processAutoClose();

        $this->assertSame(TicketCloseReason::TidakDapatDiproses, $silent->fresh()->close_reason);
        $this->assertFalse($silent->fresh()->canBeReopened());
    }

    public function test_duplicate_is_linked_and_not_a_bug_moves_to_requests(): void
    {
        $original = $this->report('Asli');
        $duplicate = $this->report('Sama');
        $duplicate->triage($this->admin, TicketType::Duplikat, 'Sama dengan #1.', duplicateOf: $original);

        $this->assertSame(TicketCloseReason::Duplikat, $duplicate->close_reason);
        $this->assertTrue($duplicate->duplicateOf->is($original));

        $request = $this->report('Tambah ekspor Excel');
        $request->triage($this->admin, TicketType::Cr, 'Ini fitur baru, kami pindah ke Permintaan.');

        $this->assertSame(TicketCloseReason::Dialihkan, $request->close_reason);
        $this->assertSame(ForumThreadLabel::Kebutuhan, $request->forumThread->label);
        $this->assertTrue($request->forumThread->author->is($this->pic->user));
        $this->assertSame(1, $this->project->openRequestCount());
    }

    public function test_both_sides_can_open_the_conversation(): void
    {
        $ticket = $this->report();
        $ticket->requestInfo($this->admin, 'Browser apa?');
        $ticket->reply($this->pic->user, 'Chrome.');
        $ticket->triage($this->admin, TicketType::Bug, 'Kami perbaiki.');

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(AdminProjectTickets::class, ['record' => $this->project->getKey()])
            ->mountAction(TestAction::make('viewTicket')->table($ticket))
            ->assertHasNoErrors();

        $html = view('filament.partials.ticket-thread', ['ticket' => $ticket->fresh()->load(['ticketEvents.actor', 'attachments'])])->render();

        $this->assertStringContainsString('Browser apa?', $html);
        $this->assertStringContainsString('Chrome.', $html);
        $this->assertStringContainsString('Sedang diperbaiki', $html);

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        Livewire::test(ProjectTickets::class, ['record' => $this->project->getKey()])
            ->assertCanSeeTableRecords([$ticket])
            ->assertActionDoesNotExist(TestAction::make('triageTicket')->table($ticket))
            ->mountAction(TestAction::make('viewTicket')->table($ticket))
            ->assertHasNoErrors();
    }

    public function test_duplicate_needs_an_original_ticket(): void
    {
        $this->expectException(ValidationException::class);

        $this->report()->triage($this->admin, TicketType::Duplikat, 'Duplikat.');
    }

    public function test_pic_does_not_see_other_projects_tickets(): void
    {
        $other = Project::factory()->create();
        Ticket::open($other, $this->admin, 'Rahasia', 'Proyek lain');

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        $this->get(ProjectTickets::getUrl(['record' => $other], panel: 'client'))->assertNotFound();
    }
}
