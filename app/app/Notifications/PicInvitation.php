<?php

namespace App\Notifications;

use App\Models\Pic;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Invites a client PIC to the portal. The link lasts InvitationHours and dies once the PIC has set a password.
 */
class PicInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public const InvitationHours = 72;

    public function __construct(public Pic $pic) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function url(User $user): string
    {
        return URL::temporarySignedRoute('invitation.accept', now()->addHours(self::InvitationHours), [
            'user' => $user->getKey(),
            'v' => self::fingerprint($user),
        ]);
    }

    /**
     * Changes when the password changes, so a used invitation stops working.
     */
    public static function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key')), 0, 16);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $business = (Setting::get(Setting::BusinessProfile)['name'] ?? null) ?: config('app.name');
        $projects = $this->pic->projects()->pluck('name');

        return (new MailMessage)
            ->subject("Undangan portal proyek {$business}")
            ->greeting("Halo {$this->pic->name},")
            ->line("{$business} mengundang Anda ke portal proyek sebagai PIC {$this->pic->client?->name}.")
            ->when($projects->isNotEmpty(), fn (MailMessage $mail) => $mail->line('Proyek: '.$projects->join(', ').'.'))
            ->line('Di portal Anda bisa membaca dan menyetujui dokumen kebutuhan & kontrak, mengajukan permintaan, melaporkan masalah, serta melihat tagihan.')
            ->action('Atur kata sandi', self::url($notifiable))
            ->line('Link ini berlaku '.self::InvitationHours.' jam dan hanya untuk Anda. Login berikutnya memakai email '.$notifiable->email.' dan kata sandi yang Anda buat.')
            ->line('Bila Anda tidak merasa terkait dengan proyek ini, abaikan email ini.')
            ->salutation("Salam,\n{$business}");
    }
}
