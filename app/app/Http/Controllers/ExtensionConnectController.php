<?php

namespace App\Http\Controllers;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Links the Chrome reporter extension to a client's account (M23). The extension opens this page through
 * chrome.identity.launchWebAuthFlow; after the PIC allows it, a scoped Sanctum token goes back in the URL fragment
 * of the extension's own chromiumapp.org redirect, which only that extension can read.
 */
class ExtensionConnectController extends Controller
{
    public const TokenName = 'extension';

    public const Ability = 'ext';

    public const LifetimeDays = 90;

    private const RedirectPattern = '#^https://[a-p]{32}\.chromiumapp\.org/[A-Za-z0-9/_-]*$#';

    public function show(Request $request): View|RedirectResponse
    {
        $data = $this->validated($request);
        $user = $this->clientUser($request);

        if ($user === null) {
            session()->put('url.intended', $request->fullUrl());

            return redirect()->to(Filament::getPanel('client')->getLoginUrl());
        }

        return view('extension-connect', ['user' => $user, ...$data]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = $this->clientUser($request) ?? abort(403);

        $token = $user->createToken(self::TokenName, [self::Ability], now()->addDays(self::LifetimeDays))->plainTextToken;

        return redirect()->away($data['redirect_uri'].'#'.http_build_query(['token' => $token, 'state' => $data['state']]));
    }

    /**
     * "Bukan Anda?": signs out of the client portal only (an admin session in the same browser stays), then the
     * connect page sends the visitor to the login form and back.
     */
    public function switchAccount(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Auth::guard('client')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('ext.connect', $data);
    }

    /**
     * @return array{redirect_uri: string, state: string}
     */
    private function validated(Request $request): array
    {
        $validator = Validator::make($request->only(['redirect_uri', 'state']), [
            'redirect_uri' => ['required', 'string', 'max:255', 'regex:'.self::RedirectPattern, function (string $attribute, mixed $value, Closure $fail): void {
                if (! self::isAllowedExtension((string) $value)) {
                    $fail('Ekstensi ini tidak dikenal. Pasang ekstensi resmi dari kami.');
                }
            }],
            'state' => ['required', 'string', 'min:16', 'max:128', 'alpha_dash'],
        ]);

        abort_if($validator->fails(), 403, $validator->errors()->first());

        /** @var array{redirect_uri: string, state: string} */
        return $validator->validated();
    }

    /**
     * Only our own extension may receive a token: its ID is the chromiumapp.org subdomain Chrome reserves for it.
     */
    public static function isAllowedExtension(string $redirectUri): bool
    {
        $id = strtok((string) parse_url($redirectUri, PHP_URL_HOST), '.');
        $allowed = (array) config('services.extension.ids');

        if ($allowed === []) {
            return app()->environment('local');
        }

        return in_array($id, $allowed, true);
    }

    private function clientUser(Request $request): ?User
    {
        $user = $request->user('client');

        return $user instanceof User && $user->canAccessPanel(Filament::getPanel('client')) ? $user : null;
    }
}
