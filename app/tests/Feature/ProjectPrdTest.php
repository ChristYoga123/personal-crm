<?php

namespace Tests\Feature;

use App\Enums\BriefItemKind;
use App\Enums\ClientQuestionStatus;
use App\Enums\PrdFeatureStatus;
use App\Enums\PrdVersionStatus;
use App\Enums\ScopeItemType;
use App\Filament\Admin\Resources\Projects\Pages\ManageProjectPrd;
use App\Models\ClientQuestion;
use App\Models\PrdVersion;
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

class ProjectPrdTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail());

        $this->project = Project::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function prdState(?string $decisionForSecondValue): array
    {
        return [
            'prdFeatures' => [[
                'title' => 'Unggah bukti bayar',
                'description' => 'PIC mengunggah bukti transfer.',
                'prdVariables' => [[
                    'name' => 'Ukuran file',
                    'question' => 'Berapa batas ukurannya?',
                    'prdValues' => [
                        ['value_label' => '≤ 10 MB', 'decision' => 'tersimpan beserta hash', 'verification_method' => 'Uji otomatis', 'exclusion_reason' => null],
                        ['value_label' => '> 10 MB', 'decision' => $decisionForSecondValue, 'verification_method' => 'Uji otomatis', 'exclusion_reason' => null],
                    ],
                ]],
            ]],
            'prdScopeItems' => [
                ['type' => ScopeItemType::TidakDikerjakan, 'text' => 'Aplikasi mobile native.', 'estimate_min' => null, 'estimate_max' => null],
            ],
            'prdNfrs' => [],
        ];
    }

    public function test_opening_prd_creates_a_v0_1_draft(): void
    {
        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertSuccessful();

        $version = $this->project->prd->currentVersion;

        $this->assertSame('v0.1', $version->label);
        $this->assertSame(PrdVersionStatus::Draf, $version->status);
    }

    public function test_ambiguous_value_keeps_feature_incomplete(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->fillForm($this->prdState(decisionForSecondValue: null))
            ->call('save')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $version = $this->project->prd->currentVersion;
        $report = $version->completenessReport();

        $this->assertFalse($report['is_complete']);
        $this->assertSame(['Unggah bukti bayar · Ukuran file = > 10 MB'], $report['ambiguous']);
        $this->assertSame(PrdFeatureStatus::Incomplete, $version->prdFeatures()->sole()->status);
    }

    public function test_deciding_every_value_creates_acceptance_criteria_and_passes_the_gate(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->fillForm($this->prdState(decisionForSecondValue: 'ditolak dengan pesan batas ukuran'))
            ->call('save')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $version = $this->project->prd->currentVersion;
        $values = $version->prdFeatures()->sole()->prdVariables()->sole()->prdValues()->orderBy('position')->get();

        $this->assertTrue($version->completenessReport()['is_complete']);
        $this->assertSame(['AC-1-1-1', 'AC-1-1-2'], $values->pluck('ac_code')->all());
        $this->assertNotNull($values->first()->lineage_key);
        $this->assertSame(PrdFeatureStatus::Lengkap, $version->prdFeatures()->sole()->status);
        $this->assertSame(
            'Dengan kondisi ukuran file = > 10 MB, ketika unggah bukti bayar dijalankan, maka ditolak dengan pesan batas ukuran.',
            $values->last()->acceptanceCriterionText(),
        );
    }

    public function test_vague_decision_without_a_number_is_flagged(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->fillForm($this->prdState(decisionForSecondValue: 'ditolak dengan cepat'))
            ->call('save');

        $undoRepeaterFake();

        $report = $this->project->prd->currentVersion->completenessReport();

        $this->assertCount(1, $report['vague']);
        $this->assertFalse($report['is_complete']);
    }

    public function test_saved_prd_is_shown_again_and_survives_a_second_save(): void
    {
        $component = Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction(TestAction::make('add')->schemaComponent('prdFeatures'));

        $featureKey = array_key_first($component->get('data.prdFeatures'));

        $component
            ->set("data.prdFeatures.{$featureKey}.title", 'Login klien')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['Login klien'], array_column($component->get('data.prdFeatures'), 'title'));

        $reopened = Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()]);

        $this->assertSame(['Login klien'], array_column($reopened->get('data.prdFeatures'), 'title'));

        $reopened->call('save')->assertHasNoFormErrors();

        $this->assertSame(1, $this->project->prd->currentVersion->prdFeatures()->count());
    }

    public function test_non_draft_version_cannot_be_saved(): void
    {
        $version = $this->project->currentPrdVersion();
        $version->update(['status' => PrdVersionStatus::Review]);

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, PrdVersion::query()->sole()->prdFeatures()->count());
    }

    public function test_draft_is_sent_for_review_and_becomes_read_only(): void
    {
        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('sendForReview')
            ->assertNotified();

        $version = $this->project->prd->currentVersion;

        $this->assertSame(PrdVersionStatus::Review, $version->status);
        $this->assertNotNull($version->sent_for_review_at);

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->assertActionHidden('sendForReview')
            ->assertActionVisible('createNextDraft');
    }

    public function test_next_draft_copies_everything_with_the_same_lineage_keys(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->fillForm($this->prdState(decisionForSecondValue: 'ditolak dengan pesan batas ukuran'))
            ->call('save');

        $undoRepeaterFake();

        $first = $this->project->prd->currentVersion;
        $first->sendForReview();

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('createNextDraft')
            ->assertNotified();

        $second = $this->project->prd->fresh()->currentVersion;
        $lineage = fn (PrdVersion $version): array => $version->prdFeatures()->sole()->prdVariables()->sole()
            ->prdValues()->orderBy('position')->pluck('lineage_key')->all();

        $this->assertSame('v0.2', $second->label);
        $this->assertSame(PrdVersionStatus::Draf, $second->status);
        $this->assertSame(PrdVersionStatus::Superseded, $first->fresh()->status);
        $this->assertSame($lineage($first), $lineage($second));
        $this->assertSame(1, $second->prdScopeItems()->count());
        $this->assertTrue($second->completenessReport()['is_complete']);
    }

    public function test_candidate_features_are_imported_from_briefs_once(): void
    {
        $brief = $this->project->briefs()->create(['title' => 'Kickoff']);
        $candidate = $brief->briefItems()->create(['text' => 'Login klien via magic link', 'kind' => BriefItemKind::KandidatFitur]);
        $brief->briefItems()->create(['text' => 'Catatan biasa', 'kind' => BriefItemKind::Catatan]);

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('importFromBrief', ['brief_item_ids' => [$candidate->getKey()]])
            ->assertNotified();

        $feature = $this->project->prd->currentVersion->prdFeatures()->sole();

        $this->assertSame('Login klien via magic link', $feature->title);
        $this->assertSame($feature->getKey(), $candidate->fresh()->imported_to_feature_id);
        $this->assertSame(0, $this->project->prd->currentVersion->importBriefItems([$candidate->getKey()]));
    }

    public function test_brief_item_can_be_imported_again_after_its_feature_is_removed_without_saving_first(): void
    {
        $brief = $this->project->briefs()->create(['title' => 'Kickoff']);
        $candidate = $brief->briefItems()->create(['text' => 'Login klien', 'kind' => BriefItemKind::KandidatFitur]);

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('importFromBrief', ['brief_item_ids' => [$candidate->getKey()]])
            ->set('data.prdFeatures', [])
            ->mountAction('importFromBrief')
            ->assertActionDataSet(['brief_item_ids' => []])
            ->fillForm(['brief_item_ids' => [$candidate->getKey()]])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $feature = $this->project->prd->currentVersion->prdFeatures()->sole();

        $this->assertSame($feature->getKey(), $candidate->fresh()->imported_to_feature_id);
    }

    public function test_imported_feature_shows_in_the_form_and_survives_the_next_save(): void
    {
        $this->project->currentPrdVersion()->prdFeatures()->create(['title' => 'Fitur lama', 'position' => 1]);
        $candidate = $this->project->briefs()->create(['title' => 'Kickoff'])
            ->briefItems()->create(['text' => 'Laporan stok', 'kind' => BriefItemKind::KandidatFitur]);

        $page = Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->callAction('importFromBrief', ['brief_item_ids' => [$candidate->getKey()]]);

        $this->assertSame(['Fitur lama', 'Laporan stok'], array_values(array_column($page->get('data.prdFeatures'), 'title')));

        $page->call('save');

        $this->assertSame(['Fitur lama', 'Laporan stok'], $this->project->currentPrdVersion()->prdFeatures()->orderBy('position')->pluck('title')->all());
        $this->assertNotNull($candidate->fresh()->imported_to_feature_id);
    }

    public function test_new_variable_with_one_of_two_default_values_removed_is_saved_once(): void
    {
        $feature = $this->project->currentPrdVersion()->prdFeatures()->create(['title' => 'Unggah bukti', 'position' => 1]);
        $featurePath = 'data.prdFeatures.record-'.$feature->getKey();

        $page = Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()]);
        $this->assertEmpty($page->get("{$featurePath}.prdVariables"));

        $page->call('mountAction', 'toggleFeature', ['item' => 'record-'.$feature->getKey()], ['schemaComponent' => 'form.prdFeatures'])
            ->call('callMountedAction')
            ->assertSet('openFeatureId', $feature->getKey())
            ->call('mountAction', 'add', [], ['schemaComponent' => "form.prdFeatures.record-{$feature->getKey()}.prdVariables"])
            ->call('callMountedAction');

        $variableKey = array_key_first($page->get("{$featurePath}.prdVariables"));
        [$removedKey, $keptKey] = array_keys($page->get("{$featurePath}.prdVariables.{$variableKey}.prdValues"));

        $page->call('mountAction', 'delete', ['item' => $removedKey], ['schemaComponent' => "form.prdFeatures.record-{$feature->getKey()}.prdVariables.{$variableKey}.prdValues"])
            ->call('callMountedAction')
            ->set("{$featurePath}.prdVariables.{$variableKey}.name", 'Ukuran file')
            ->set("{$featurePath}.prdVariables.{$variableKey}.prdValues.{$keptKey}.value_label", '> 10 MB')
            ->set("{$featurePath}.prdVariables.{$variableKey}.prdValues.{$keptKey}.decision", 'ditolak')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['Ukuran file'], $feature->prdVariables()->pluck('name')->all());
        $this->assertSame(['> 10 MB'], $feature->prdVariables()->sole()->prdValues()->pluck('value_label')->all());
    }

    public function test_value_can_be_asked_to_the_client(): void
    {
        $undoRepeaterFake = Repeater::fake();
        $state = $this->prdState(decisionForSecondValue: null);
        $state['prdFeatures'][0]['prdVariables'][0]['prdValues'][1]['clientQuestion'] = ['options' => ['Tolak', 'Kompres otomatis']];

        Livewire::test(ManageProjectPrd::class, ['record' => $this->project->getKey()])
            ->fillForm($state)
            ->call('save')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $question = ClientQuestion::query()->sole();

        $this->assertSame(['Tolak', 'Kompres otomatis'], $question->options);
        $this->assertSame(ClientQuestionStatus::Terbuka, $question->status);
        $this->assertSame(
            ['Unggah bukti bayar · Ukuran file = > 10 MB (ditanyakan ke klien)'],
            $this->project->prd->currentVersion->completenessReport()['ambiguous'],
        );
    }
}
