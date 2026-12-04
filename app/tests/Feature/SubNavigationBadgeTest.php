<?php

namespace Tests\Feature;

use App\Enums\ForumThreadLabel;
use App\Enums\InvoiceStatus;
use App\Filament\Admin\Resources\Projects\Pages\ProjectDiscussion;
use App\Filament\Admin\Resources\Projects\ProjectResource as AdminProjectResource;
use App\Filament\Client\Resources\Projects\Pages\ProjectInvoices;
use App\Filament\Client\Resources\Projects\ProjectResource as ClientProjectResource;
use App\Models\ForumThread;
use App\Models\Pic;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SubNavigationBadgeTest extends TestCase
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

    /**
     * @param  array<NavigationItem>  $items
     * @return array<string, mixed>
     */
    private function badges(array $items): array
    {
        return collect($items)->mapWithKeys(fn (NavigationItem $item): array => [$item->getLabel() => $item->getBadge()])->all();
    }

    public function test_admin_sees_open_discussions_and_requests(): void
    {
        $this->project->currentPrdVersion()->addComment($this->pic->user, 'Ukuran maksimal berapa?');
        ForumThread::start($this->project, $this->pic->user, 'Minta fitur POS', ForumThreadLabel::cases()[0], 'Bisa?');

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        $page = Livewire::test(ProjectDiscussion::class, ['record' => $this->project->getKey()])->instance();
        $badges = $this->badges(AdminProjectResource::getRecordSubNavigation($page));

        $this->assertSame('1', $badges['Diskusi']);
        $this->assertSame('1', $badges['Permintaan']);
        $this->assertNull($badges['Papan tugas'] ?? null);
    }

    public function test_client_sees_unpaid_invoices_and_no_badge_when_nothing_is_waiting(): void
    {
        $this->project->invoices()->create(['number' => 'INV-1', 'status' => InvoiceStatus::Terbit, 'total' => 1_000_000, 'issued_at' => now(), 'due_at' => now()->addDays(14)]);

        Filament::setCurrentPanel('client');
        $this->actingAs($this->pic->user, 'client');

        $page = Livewire::test(ProjectInvoices::class, ['record' => $this->project->getKey()])->instance();
        $badges = $this->badges(ClientProjectResource::getRecordSubNavigation($page));

        $this->assertSame('1', $badges['Tagihan']);
        $this->assertNull($badges['Penerimaan']);
    }

    public function test_admin_tabs_keep_their_order_with_dropdown_groups(): void
    {
        ForumThread::start($this->project, $this->pic->user, 'Minta fitur POS', ForumThreadLabel::cases()[0], 'Bisa?');

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        $page = Livewire::test(ProjectDiscussion::class, ['record' => $this->project->getKey()])->instance();

        $labels = collect($page->getCachedSubNavigation())
            ->map(fn ($group): string => $group->getLabel() ?? collect($group->getItems())->map->getLabel()->join('+'))
            ->all();

        $this->assertSame(['Ringkasan', 'PRD', 'Kontrak', 'Masukan klien (1)', 'Tugas', 'Serah terima'], $labels);
    }
}
