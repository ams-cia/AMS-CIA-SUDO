<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * Login dengan akun Microsoft (Entra ID). Hanya akun yang sudah didaftarkan Super Admin
 * (kolom Akun Microsoft di Manajemen User) yang dapat masuk; tidak ada pendaftaran mandiri.
 */
class MicrosoftLoginController extends Controller
{
    /** App Registration Azure sudah diisi di .env (MICROSOFT_CLIENT_ID & MICROSOFT_CLIENT_SECRET). */
    public static function configured(): bool
    {
        return filled(config('services.microsoft.client_id')) && filled(config('services.microsoft.client_secret'));
    }

    public function redirect(): SymfonyRedirectResponse
    {
        if (! self::configured()) {
            return $this->failed('Login Microsoft belum dikonfigurasi. Hubungi Super Admin.');
        }

        return Socialite::driver('microsoft')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        // User menekan Batal / menolak izin di halaman Microsoft
        if ($request->filled('error')) {
            return $this->failed('Login Microsoft dibatalkan.');
        }

        try {
            $account = Socialite::driver('microsoft')->user();
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed('Login Microsoft gagal. Silakan coba lagi.');
        }

        $principal = $account->getEmail();
        $user = User::findForMicrosoft($account->getId(), [$principal, $account->user['mail'] ?? null]);

        if (! $user) {
            return $this->failed("Akun Microsoft {$principal} belum terdaftar di AMS. Hubungi Super Admin.");
        }

        // Akun AMS sudah terikat ke akun Microsoft lain (alamat yang sama dipakai ulang di Entra ID)
        if ($user->microsoft_id && $user->microsoft_id !== $account->getId()) {
            return $this->failed('Akun Microsoft ini tidak cocok dengan akun AMS yang terdaftar. Hubungi Super Admin.');
        }

        // Akun yang dinonaktifkan Super Admin (Manajemen User) tidak dapat login
        if (! $user->isActive()) {
            return $this->failed('Akun Anda dinonaktifkan. Hubungi Super Admin.');
        }

        $user->forceFill(['microsoft_id' => $account->getId(), 'last_login' => now()])->saveQuietly();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['microsoft' => $message]);
    }
}
