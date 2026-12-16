<?php

namespace App\Http\Controllers\Riksus;

use App\Http\Controllers\Auth\MicrosoftLoginController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Pintu masuk portal Audit Khusus (Riksus). Selalu meminta login ulang (Microsoft, atau email & password bila
 * AUTH_PASSWORD_LOGIN aktif), juga bagi user yang sedang login di portal Reguler; hanya akun ber-Akses Riksus.
 */
class LoginController extends Controller
{
    public const DENIED = 'Akun Anda tidak memiliki akses ke portal Audit Khusus. Hubungi Super Admin.';

    public function create(Request $request): View|RedirectResponse
    {
        if (Portal::isRiksus() && $request->user()) {
            return redirect()->route('riksus.dashboard');
        }

        return view('riksus.login');
    }

    /** Mulai login Microsoft untuk portal Riksus; sesi Reguler yang sedang berjalan diakhiri lebih dahulu. */
    public function microsoft(Request $request): SymfonyRedirectResponse
    {
        if (! MicrosoftLoginController::configured()) {
            return redirect()->route('riksus.login')->withErrors(['riksus' => 'Login Microsoft belum dikonfigurasi. Hubungi Super Admin.']);
        }

        $this->endSession($request);
        $request->session()->put(Portal::LOGIN_INTENT_KEY, Portal::RIKSUS);

        return Socialite::driver('microsoft')->redirect();
    }

    /** Login darurat email & password (AUTH_PASSWORD_LOGIN=true). */
    public function store(LoginRequest $request): RedirectResponse
    {
        $this->endSession($request);
        $request->authenticate();

        if (! Portal::canAccess($request->user())) {
            $this->endSession($request);

            return redirect()->route('riksus.login')->withErrors(['riksus' => self::DENIED]);
        }

        $request->session()->regenerate();
        Portal::enter();

        return redirect()->route('riksus.dashboard');
    }

    private function endSession(Request $request): void
    {
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
