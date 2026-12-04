<?php

namespace Tests\Feature;

use App\Models\Pic;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PicInvitation;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PicInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected Pic $pic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $project = Project::factory()->create(['name' => 'SMILE ERP']);
        $this->pic = Pic::factory()->for($project->client)->create(['name' => 'Rina']);
        $this->pic->projects()->attach($project);
        Setting::put(Setting::BusinessProfile, [...Setting::get(Setting::BusinessProfile), 'name' => 'Studio Yoga']);
    }

    public function test_invitation_is_queued_and_reads_as_an_invitation(): void
    {
        Notification::fake();

        $this->pic->sendInvitation();

        Notification::assertSentTo($this->pic->user, PicInvitation::class, function (PicInvitation $notification): bool {
            $mail = $notification->toMail($this->pic->user);

            return $notification instanceof ShouldQueue
                && $mail->subject === 'Undangan portal proyek Studio Yoga'
                && $mail->actionText === 'Atur kata sandi'
                && str_contains(implode(' ', $mail->introLines), 'Proyek: SMILE ERP.')
                && str_contains(implode(' ', $mail->outroLines), 'berlaku 72 jam');
        });
    }

    public function test_link_leads_to_the_reset_page_for_72_hours_and_dies_after_use(): void
    {
        $user = $this->pic->user;
        $url = PicInvitation::url($user);

        $this->get($url)->assertRedirectContains('/client/password-reset/reset');

        $this->travel(71)->hours();
        $this->get($url)->assertRedirectContains('/client/password-reset/reset');

        $user->update(['password' => Hash::make('rahasia-baru-123')]);
        $this->get($url)->assertRedirect(Filament::getPanel('client')->getLoginUrl());

        $this->travel(2)->hours();
        $this->get(PicInvitation::url($user->fresh()))->assertRedirectContains('/client/password-reset/reset');
        $this->travelBack();
    }

    public function test_expired_or_tampered_links_are_refused(): void
    {
        $user = $this->pic->user;
        $url = PicInvitation::url($user);

        $this->get($url.'x')->assertForbidden();

        $this->travel(73)->hours();
        $this->get($url)->assertForbidden();
        $this->travelBack();

        $admin = User::factory()->create();
        $this->get(URL::temporarySignedRoute('invitation.accept', now()->addHour(), ['user' => $admin->getKey(), 'v' => PicInvitation::fingerprint($admin)]))->assertNotFound();
    }
}
