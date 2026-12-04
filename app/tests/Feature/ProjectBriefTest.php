<?php

namespace Tests\Feature;

use App\Enums\BriefItemKind;
use App\Filament\Admin\Resources\Projects\Pages\EditProject;
use App\Filament\Admin\Resources\Projects\RelationManagers\BriefsRelationManager;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectBriefTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_records_a_meeting_brief_with_candidate_features(): void
    {
        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        Filament::setCurrentPanel('admin');

        $admin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();
        $this->actingAs($admin);

        $project = Project::factory()->create();
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(BriefsRelationManager::class, [
            'ownerRecord' => $project,
            'pageClass' => EditProject::class,
        ])
            ->callAction(TestAction::make('create')->table(), [
                'title' => 'Rapat kickoff',
                'meeting_at' => '2027-01-04 10:00',
                'body' => 'Klien ingin login tanpa password.',
                'briefItems' => [
                    ['text' => 'Login klien via magic link', 'kind' => BriefItemKind::KandidatFitur, 'is_published' => false],
                    ['text' => 'Jangan sebut harga kompetitor', 'kind' => BriefItemKind::IdeInternal, 'is_published' => false],
                ],
            ])
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $brief = $project->briefs()->sole();

        $this->assertTrue($brief->createdBy->is($admin));
        $this->assertSame(2, $brief->briefItems()->count());
        $this->assertSame(1, $brief->briefItems()->where('kind', BriefItemKind::KandidatFitur)->count());
        $this->assertSame(0, $brief->briefItems()->where('is_published', true)->count());
    }
}
