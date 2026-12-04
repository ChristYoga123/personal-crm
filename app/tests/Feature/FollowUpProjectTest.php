<?php

namespace Tests\Feature;

use App\Enums\BriefItemKind;
use App\Enums\ForumProcessedAction;
use App\Enums\ForumThreadLabel;
use App\Enums\ProjectStatus;
use App\Filament\Admin\Resources\Projects\Pages\EditProject;
use App\Filament\Admin\Resources\Projects\Pages\ManageProjectPrd;
use App\Models\ForumThread;
use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class FollowUpProjectTest extends TestCase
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

        $this->project = Project::factory()->create(['name' => 'SMILE ERP', 'code' => 'SMILE']);
        $this->pic = Pic::factory()->for($this->project->client)->create();
        $this->project->pics()->attach($this->pic, ['assigned_at' => now()]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);
    }

    private function deferredRequest(string $title): ForumThread
    {
        $thread = ForumThread::start($this->project, $this->pic->user, $title, ForumThreadLabel::Kebutuhan, 'Butuh ini.');
        $thread->process(ForumProcessedAction::OutOfScope, 'Masuk fase 2.');

        return $thread;
    }

    public function test_follow_up_project_copies_client_and_pics_and_brings_deferred_requests(): void
    {
        $pos = $this->deferredRequest('Modul POS');
        $hr = $this->deferredRequest('Modul HR');

        Livewire::test(EditProject::class, ['record' => $this->project->getKey()])
            ->mountAction('startFollowUp')
            ->assertActionDataSet(['name' => 'SMILE ERP – Fase 2', 'code' => 'SMILE-F2'])
            ->setActionData(['deferred_request_ids' => [$pos->getKey()]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $followUp = Project::query()->where('code', 'SMILE-F2')->sole();

        $this->assertTrue($followUp->parentProject->is($this->project));
        $this->assertSame(ProjectStatus::Draft, $followUp->status);
        $this->assertTrue($followUp->client->is($this->project->client));
        $this->assertTrue($followUp->pics()->whereKey($this->pic->getKey())->exists());

        $item = $followUp->briefs()->sole()->briefItems()->sole();
        $this->assertSame('Modul POS', $item->text);
        $this->assertSame(BriefItemKind::KandidatFitur, $item->kind);
        $this->assertTrue($pos->fresh()->linked->is($item));

        $this->assertSame([$hr->getKey()], $this->project->deferredRequests()->pluck('id')->all());
    }

    public function test_brought_request_can_be_imported_into_the_new_prd(): void
    {
        $pos = $this->deferredRequest('Modul POS');
        $followUp = $this->project->startFollowUp($this->admin, 'SMILE ERP – Fase 2', 'SMILE-F2', [$pos->getKey()]);
        $item = $followUp->briefs()->sole()->briefItems()->sole();

        Livewire::test(ManageProjectPrd::class, ['record' => $followUp->getKey()])
            ->callAction('importFromBrief', ['brief_item_ids' => [$item->getKey()]])
            ->assertNotified();

        $this->assertSame(['Modul POS'], $followUp->currentPrdVersion()->prdFeatures()->pluck('title')->all());
    }

    public function test_follow_up_code_must_be_unique(): void
    {
        Project::factory()->create(['code' => 'SMILE-F2']);

        Livewire::test(EditProject::class, ['record' => $this->project->getKey()])
            ->callAction('startFollowUp', ['name' => 'Fase 2', 'code' => 'SMILE-F2'])
            ->assertHasActionErrors(['code' => 'unique']);
    }

    public function test_change_request_needs_done_criteria(): void
    {
        $thread = ForumThread::start($this->project, $this->pic->user, 'Filter tanggal', ForumThreadLabel::Kebutuhan, 'Tolong.');

        $this->expectException(InvalidArgumentException::class);

        $thread->process(ForumProcessedAction::ChangeRequest, 'Estimasi 2 hari.', [], 2_000_000);
    }
}
