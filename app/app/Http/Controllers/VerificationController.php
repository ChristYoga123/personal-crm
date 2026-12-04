<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Sealing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public, login-free document verification (M20).
 */
class VerificationController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->filled('hash')) {
            return redirect()->route('verify.show', ['hash' => strtolower(trim((string) $request->query('hash')))]);
        }

        return view('verify', ['hash' => null, 'result' => null, 'business' => Setting::get(Setting::BusinessProfile)]);
    }

    public function show(string $hash): View
    {
        return view('verify', [
            'hash' => $hash,
            'result' => Sealing::lookup($hash),
            'business' => Setting::get(Setting::BusinessProfile),
        ]);
    }
}
