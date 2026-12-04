<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ExtensionConnectController;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Extension tokens work only while their owner may still use the client portal, and only for the extension ability.
 */
class EnsureExtensionClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->tokenCan(ExtensionConnectController::Ability)
                && $user->canAccessPanel(Filament::getPanel('client')),
            403,
            'Akses ekstensi tidak berlaku. Hubungkan ulang dari ekstensi.',
        );

        return $next($request);
    }
}
