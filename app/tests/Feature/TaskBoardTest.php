<?php

namespace Tests\Feature;

use App\Enums\DescriptionSource;
use App\Filament\Admin\Pages\TaskBoard;
use App\Filament\Admin\Resources\Projects\Pages\ProjectBoard;
use App\Filament\Client\Resources\Projects\Pages\ViewProjectPrd;
use App\Models\Pic;
use App\Models\PrdVersion;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TaskBoardTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected User $admin;

    protected Pic $pic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        $this->admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');

        $this->project = Project::factory()->create();
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic);
    }

    private function sealPrd(): PrdVersion
    {
        $version = $this->project->currentPrdVersion();
        $feature = $version->prdFeatures()->create(['title' => 'Unggah bukti bayar', 'description' => 'PIC mengunggah bukti.', 'position' => 1]);
        $variable = $feature->prdVariables()->create(['name' => 'Ukuran file', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '≤ 10 MB', 'decision' => 'tersimpan', 'position' => 1]);
        $variable->prdValues()->create(['value_label' => '> 10 MB', 'decision' => 'ditolak', 'position' => 2]);
        $version->prdScopeItems()->create(['type' => 'tidak_dikerjakan', 'text' => 'Mobile.', 'position' => 1]);
        $version->refreshDerivedState();
        $version->sendForReview();
        $version->proposeFinal();
        $version->fresh()->approveByPic($this->pic, $this->pic->user, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $version->fresh()->approveByAdmin($this->admin, (string) $version->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');

        return $version->fresh();
    }

    public function test_generating_from_sealed_prd_creates_one_task_per_feature_with_ac_checklist(): void
    {
        $this->sealPrd();

        Livewire::test(ProjectBoard::class, ['record' => $this->project->getKey()])
            ->callAction('generateFromPrd')
            ->assertSee('Unggah bukti bayar');

        $task = $this->project->tasks()->sole();
        $this->assertSame('Backlog', $task->boardColumn->name);
        $this->assertSame(DescriptionSource::Copied, $task->description_source);
        $this->assertSame(2, $task->checklistItems()->count());
        $this->assertStringStartsWith('AC-1-1-1', $task->checklistItems()->first()->label);

        $this->assertSame(['tasks' => 0, 'items' => 0], $this->project->generateTasksFromPrd());
    }

    public function test_new_acs_from_a_later_seal_are_added_to_the_existing_task(): void
    {
        $sealed = $this->sealPrd();
        $this->project->generateTasksFromPrd();

        $next = $sealed->createNextDraft();
        $next->prdFeatures()->first()->prdVariables()->first()->prdValues()->create(['value_label' => '0 byte', 'decision' => 'ditolak "file kosong"', 'position' => 3]);
        $next->refreshDerivedState();
        $next->sendForReview();
        $next->proposeFinal();
        $next->fresh()->approveByPic($this->pic, $this->pic->user, (string) $next->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');
        $next->fresh()->approveByAdmin($this->admin, (string) $next->fresh()->content_sha256, '127.0.0.1', 'PHPUnit');

        $this->assertSame(['tasks' => 0, 'items' => 1], $this->project->generateTasksFromPrd());
        $this->assertSame(3, $this->project->tasks()->sole()->checklistItems()->count());
    }

    public function test_dragging_a_task_saves_order_and_logs_the_move(): void
    {
        $columns = $this->project->ensureBoardColumns();
        $first = Task::factory()->for($this->project)->create(['title' => 'A', 'board_column_id' => $columns[1]->getKey(), 'rank' => Task::rankFor(0)]);
        $second = Task::factory()->for($this->project)->create(['title' => 'B', 'board_column_id' => $columns[1]->getKey(), 'rank' => Task::rankFor(0)]);
        $moving = Task::factory()->for($this->project)->create(['title' => 'C', 'board_column_id' => $columns[0]->getKey()]);

        Livewire::test(ProjectBoard::class, ['record' => $this->project->getKey()])
            ->call('moveTask', $moving->getKey(), 1, 1);

        $order = $columns[1]->tasks()->orderBy('rank')->pluck('title')->all();
        $this->assertSame(['A', 'C', 'B'], $order);
        $this->assertCount(3, array_unique($columns[1]->tasks()->pluck('rank')->all()));

        $event = $moving->taskEvents()->sole();
        $this->assertSame('moved', $event->action);
        $this->assertSame($columns[0]->getKey(), $event->from_column_id);
        $this->assertTrue($event->user->is($this->admin));
    }

    public function test_moving_to_done_sets_completed_at_and_back_clears_it(): void
    {
        $columns = $this->project->ensureBoardColumns();
        $task = Task::factory()->for($this->project)->create();

        $task->moveTo($columns[3], 0);
        $this->assertNotNull($task->fresh()->completed_at);

        $task->fresh()->moveTo($columns[1], 0);
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_editing_a_copied_description_marks_it_edited(): void
    {
        $task = Task::factory()->for($this->project)->create(['description' => 'Asli', 'description_source' => DescriptionSource::Copied]);

        Livewire::test(ProjectBoard::class, ['record' => $this->project->getKey()])
            ->callAction('editTask', ['description' => 'Diubah'], ['task' => $task->getKey()])
            ->assertHasNoFormErrors();

        $this->assertSame(DescriptionSource::Edited, $task->fresh()->description_source);
    }

    public function test_global_board_shows_project_and_client_and_keeps_filter_in_url(): void
    {
        $other = Project::factory()->create(['name' => 'Proyek Lain']);
        Task::factory()->for($this->project)->create(['title' => 'Task proyek ini']);
        Task::factory()->for($other)->create(['title' => 'Task proyek lain']);

        Livewire::test(TaskBoard::class)
            ->assertSee('Task proyek ini')
            ->assertSee('Task proyek lain')
            ->assertSee($this->project->code.' · '.$this->project->client->name);

        Livewire::withQueryParams(['proyek' => $other->getKey()])
            ->test(TaskBoard::class)
            ->assertSet('projectFilter', $other->getKey())
            ->assertSee('Task proyek lain')
            ->assertDontSee('Task proyek ini');
    }

    public function test_client_sees_progress_but_not_cards(): void
    {
        $this->sealPrd();
        $this->project->generateTasksFromPrd();
        $this->project->tasks()->sole()->checklistItems()->first()->update(['is_done' => true]);
        $this->project->tasks()->sole()->update(['title' => 'Kartu internal rahasia']);

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        Livewire::test(ViewProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertSee('Progres 1/2 AC')
            ->assertDontSee('Kartu internal rahasia');
    }

    public function test_admin_creates_a_task_in_backlog_from_the_project_board(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(ProjectBoard::class, ['record' => $this->project->getKey()])
            ->callAction('createTask', ['title' => 'Setup server', 'type' => 'lainnya', 'priority' => 'tinggi', 'new_checklist' => [['label' => 'Install PHP'], ['label' => 'Pasang SSL']]])
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $task = $this->project->tasks()->sole();
        $this->assertSame('Setup server', $task->title);
        $this->assertSame('Backlog', $task->boardColumn->name);
        $this->assertSame(['Install PHP', 'Pasang SSL'], $task->checklistItems()->pluck('label')->all());
    }

    public function test_manual_feature_task_is_flagged_outside_prd(): void
    {
        Task::factory()->for($this->project)->create(['title' => 'Ekspor Excel', 'type' => 'fitur']);
        Task::factory()->for($this->project)->create(['title' => 'Setup server', 'type' => 'lainnya']);

        Livewire::test(ProjectBoard::class, ['record' => $this->project->getKey()])
            ->assertSeeInOrder(['Ekspor Excel', 'Di luar PRD', 'Setup server']);
    }

    public function test_admin_creates_a_task_for_a_chosen_project_from_the_global_board(): void
    {
        Livewire::test(TaskBoard::class)
            ->callAction('createTask', ['project_id' => $this->project->getKey(), 'title' => 'Beli domain', 'type' => 'lainnya', 'priority' => 'sedang'])
            ->assertHasNoFormErrors();

        $this->assertSame('Beli domain', $this->project->tasks()->sole()->title);
    }
}
