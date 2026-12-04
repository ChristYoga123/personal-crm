<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Admin\Resources\Clients\Pages\EditClient;
use App\Filament\Admin\Resources\Clients\RelationManagers\PicsRelationManager;
use App\Models\Client;
use App\Models\Pic;
use App\Models\User;
use App\Notifications\PicInvitation;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ClientPicAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, SuperAdminSeeder::class]);
    }

    public function test_seeded_super_admin_can_only_enter_the_admin_panel(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();

        $this->assertTrue($superAdmin->hasRole(Role::SuperAdmin));
        $this->assertTrue($superAdmin->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse($superAdmin->canAccessPanel(Filament::getPanel('client')));
    }

    public function test_creating_a_pic_creates_a_client_account_that_can_only_enter_the_client_panel(): void
    {
        $pic = Pic::factory()->create(['email' => 'rina@tokosinar.example']);

        $account = $pic->user;

        $this->assertNotNull($account);
        $this->assertSame('rina@tokosinar.example', $account->email);
        $this->assertTrue($account->hasRole(Role::Client));
        $this->assertTrue($account->canAccessPanel(Filament::getPanel('client')));
        $this->assertFalse($account->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_inactive_pic_cannot_enter_the_client_panel(): void
    {
        $pic = Pic::factory()->inactive()->create();

        $this->assertFalse($pic->user->canAccessPanel(Filament::getPanel('client')));
    }

    public function test_pic_of_inactive_client_cannot_enter_the_client_panel(): void
    {
        $pic = Pic::factory()->create();

        $pic->client->update(['is_active' => false]);

        $this->assertFalse($pic->user->canAccessPanel(Filament::getPanel('client')));
    }

    public function test_one_person_can_be_pic_for_two_clients_with_one_account(): void
    {
        $first = Pic::factory()->create(['email' => 'bayu@example.com']);
        $second = Pic::factory()->create(['email' => 'bayu@example.com']);

        $this->assertTrue($first->user->is($second->user));
        $this->assertSame(1, User::query()->where('email', 'bayu@example.com')->count());
    }

    public function test_pic_cannot_reuse_an_admin_email(): void
    {
        $this->expectException(ValidationException::class);

        Pic::factory()->create(['email' => 'superadmin@gmail.com']);
    }

    public function test_changing_pic_email_updates_the_login_account(): void
    {
        $pic = Pic::factory()->create(['email' => 'lama@example.com']);

        $pic->update(['email' => 'baru@example.com', 'name' => 'Nama Baru']);

        $this->assertSame('baru@example.com', $pic->user->fresh()->email);
        $this->assertSame('Nama Baru', $pic->user->fresh()->name);
    }

    public function test_admin_adds_pic_from_client_page_and_invitation_is_sent(): void
    {
        Notification::fake();
        Filament::setCurrentPanel('admin');

        $superAdmin = User::query()->where('email', 'superadmin@gmail.com')->firstOrFail();
        $client = Client::factory()->create();

        $this->actingAs($superAdmin);

        Livewire::test(PicsRelationManager::class, [
            'ownerRecord' => $client,
            'pageClass' => EditClient::class,
        ])
            ->callAction(TestAction::make('create')->table(), [
                'name' => 'Rina Wijaya',
                'email' => 'rina@tokosinar.example',
                'whatsapp' => "\u{202A}+62 812-0000-1111\u{202C}",
                'is_active' => true,
            ])
            ->assertHasNoFormErrors();

        $pic = $client->pics()->sole();
        $this->assertSame('+6281200001111', $pic->whatsapp);

        $this->assertTrue($pic->user->hasRole(Role::Client));
        Notification::assertSentTo($pic->user, PicInvitation::class);
    }
}
