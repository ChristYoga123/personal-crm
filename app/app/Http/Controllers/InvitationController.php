<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PicInvitation;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * Turns a valid invitation link into a fresh password-reset link for the client panel.
 */
class InvitationController extends Controller
{
    public function accept(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isClient(), 404);

        if (! hash_equals(PicInvitation::fingerprint($user), (string) $request->query('v'))) {
            return redirect()->to(Filament::getPanel('client')->getLoginUrl())
                ->with('status', 'Link undangan sudah dipakai. Silakan login, atau pakai "Lupa kata sandi".');
        }

        $token = Password::broker()->createToken($user);

        return redirect()->to(Filament::getPanel('client')->getResetPasswordUrl($token, $user));
    }
}
