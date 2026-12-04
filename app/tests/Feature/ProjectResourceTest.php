<?php

namespace Tests\Feature;

use App\Enums\PaymentTermType;
use App\Enums\ProjectStatus;
use App\Filament\Admin\Resources\Projects\Pages\CreateProject;
use App\Models\Client;
use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectResourceTest extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);

        Filament::setCurrentPanel('admin');
        $this->actingAs(User::query()->where('email', 'superadmin@gmail.com')->firstOrFail());

        $this->client = Client::factory()->create();
    }

    /**
     * @param  array<int, array{label: string, percent: int, type: PaymentTermType}>  $terms
     * @return array<string, mixed>
     */
    private function projectData(array $terms, array $overrides = []): array
    {
        return [
            'client_id' => $this->client->getKey(),
            'name' => 'Portal Pelanggan',
            'code' => 'TSA-PORTAL',
            'status' => ProjectStatus::Draft,
            'contract_value' => 40_000_000,
            'start_date' => '2027-01-04',
            'end_date' => '2027-03-26',
            'paymentTerms' => $terms,
            ...$overrides,
        ];
    }

    public function test_admin_creates_project_with_terms_and_pics(): void
    {
        $undoRepeaterFake = Repeater::fake();
        $pic = Pic::factory()->for($this->client)->create();

        Livewire::test(CreateProject::class)
            ->fillForm($this->projectData([
                ['label' => 'Uang muka', 'percent' => 30, 'type' => PaymentTermType::Dp],
                ['label' => 'Milestone 1', 'percent' => 40, 'type' => PaymentTermType::Milestone],
                ['label' => 'Milestone 2', 'percent' => 30, 'type' => PaymentTermType::Milestone],
            ], ['pics' => [$pic->getKey()]]))
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $project = Project::query()->where('code', 'TSA-PORTAL')->sole();

        $this->assertSame(100, (int) $project->paymentTerms()->sum('percent'));
        $this->assertSame(['Uang muka', 'Milestone 1', 'Milestone 2'], $project->paymentTerms()->orderBy('position')->pluck('label')->all());
        $this->assertTrue($project->pics()->whereKey($pic->getKey())->exists());
        $this->assertNotNull($project->pics()->first()->pivot->assigned_at);
    }

    public function test_terms_must_total_one_hundred_percent(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateProject::class)
            ->fillForm($this->projectData([
                ['label' => 'Uang muka', 'percent' => 30, 'type' => PaymentTermType::Dp],
                ['label' => 'Milestone 1', 'percent' => 60, 'type' => PaymentTermType::Milestone],
            ]))
            ->call('create')
            ->assertHasFormErrors(['paymentTerms']);

        $undoRepeaterFake();

        $this->assertFalse(Project::query()->exists());
    }

    public function test_end_date_cannot_be_before_start_date(): void
    {
        Livewire::test(CreateProject::class)
            ->fillForm($this->projectData([], ['start_date' => '2027-03-01', 'end_date' => '2027-02-01']))
            ->call('create')
            ->assertHasFormErrors(['end_date']);
    }

    public function test_project_code_must_be_unique(): void
    {
        Project::factory()->for($this->client)->create(['code' => 'TSA-PORTAL']);

        Livewire::test(CreateProject::class)
            ->fillForm($this->projectData([]))
            ->call('create')
            ->assertHasFormErrors(['code' => 'unique']);
    }
}
