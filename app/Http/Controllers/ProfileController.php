<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\VpOtpSmsSender;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information (termasuk unggah / hapus foto profil).
     * Mengembalikan JSON untuk request AJAX dari modal Edit Profil di header.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        $data = $request->safe()->except(['photo', 'remove_photo']);
        $data['last_name'] = $data['last_name'] ?? '';

        // Jabatan Super Admin dikunci: nilai kiriman form diabaikan dan tidak bisa dikosongkan.
        if ($user->isSuperAdmin()) {
            $data['job_title'] = User::SUPER_ADMIN_JOB_TITLE;
        }

        $user->fill($data);

        if ($user->isDirty('email') && ! $this->hasAuthorisedEmailChange($request, $user, $user->email)) {
            return $this->emailChangeOtpRequiredResponse($request);
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($user->wasChanged('email')) {
            $request->session()->forget('profile_email_change_authorisation');
        }

        if ($request->hasFile('photo')) {
            $user->updateProfilePhoto($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $user->deleteProfilePhoto();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Profil berhasil diperbarui.',
                'user' => $user->fresh()->accountPayload(),
            ]);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Simpan Pengaturan System & Tampilan milik user yang login: tema, notifikasi email,
     * dan suara peringatan notifikasi.
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['required', Rule::in(User::THEMES)],
            'email_notifications' => ['required', 'boolean'],
            'notification_sound' => ['required', 'boolean'],
        ], [
            'theme.required' => 'Tema aplikasi wajib dipilih.',
            'theme.in' => 'Tema aplikasi tidak dikenal.',
        ]);

        $user = $request->user();
        $user->preferences = [
            'theme' => $validated['theme'],
            'email_notifications' => (bool) $validated['email_notifications'],
            'notification_sound' => (bool) $validated['notification_sound'],
        ] + ($user->preferences ?? []);
        $user->save();

        return response()->json([
            'message' => 'Pengaturan berhasil disimpan.',
            'preferences' => $user->preferenceSettings(),
        ]);
    }

    /** Kirim OTP ke nomor VP, bukan ke nomor user yang sedang login. */
    public function sendEmailChangeOtp(Request $request, VpOtpSmsSender $sms): JsonResponse
    {
        $email = $this->validateRequestedEmail($request);
        $user = $request->user();

        if (mb_strtolower($email) === mb_strtolower($user->email)) {
            return response()->json(['message' => 'Alamat email tidak berubah.'], 422);
        }

        $pending = $request->session()->get('profile_email_change_otp');
        if ($pending && ($pending['last_sent_at'] ?? 0) > now()->subSeconds(60)->timestamp) {
            return response()->json(['message' => 'Tunggu 60 detik sebelum meminta OTP kembali.'], 429);
        }

        $otp = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes((int) config('services.vp_otp.expires_in_minutes', 10));

        try {
            $sms->send($otp);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'OTP tidak dapat dikirim ke nomor VP. Silakan coba kembali.'], 503);
        }

        $request->session()->put('profile_email_change_otp', [
            'user_id' => $user->id,
            'email' => $email,
            'hash' => Hash::make($otp),
            'expires_at' => $expiresAt->timestamp,
            'attempts' => 0,
            'last_sent_at' => now()->timestamp,
        ]);
        $request->session()->forget('profile_email_change_authorisation');

        return response()->json([
            'message' => 'Kode OTP telah dikirim ke nomor telepon VP.',
            'expires_at' => $expiresAt->toIso8601String(),
            'phone_hint' => $this->maskedVpPhone(),
        ]);
    }

    /** Verifikasi OTP lalu beri otorisasi singkat untuk satu alamat email tujuan. */
    public function verifyEmailChangeOtp(Request $request): JsonResponse
    {
        $request->validate(['otp' => ['required', 'digits:6']]);
        $pending = $request->session()->get('profile_email_change_otp');

        if (! $pending || $pending['user_id'] !== $request->user()->id) {
            return response()->json(['message' => 'Sesi OTP tidak ditemukan. Silakan kirim OTP kembali.'], 422);
        }

        if (Carbon::createFromTimestamp($pending['expires_at'])->isPast()) {
            $request->session()->forget('profile_email_change_otp');

            return response()->json(['message' => 'OTP telah kedaluwarsa. Silakan kirim ulang OTP.'], 422);
        }

        if (($pending['attempts'] ?? 0) >= 5) {
            $request->session()->forget('profile_email_change_otp');

            return response()->json(['message' => 'Terlalu banyak percobaan OTP. Silakan kirim ulang OTP.'], 422);
        }

        if (! Hash::check($request->string('otp')->toString(), $pending['hash'])) {
            $pending['attempts'] = ($pending['attempts'] ?? 0) + 1;
            $request->session()->put('profile_email_change_otp', $pending);

            return response()->json(['message' => 'Kode OTP tidak valid.'], 422);
        }

        $request->session()->put('profile_email_change_authorisation', [
            'user_id' => $request->user()->id,
            'email' => $pending['email'],
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);
        $request->session()->forget('profile_email_change_otp');

        return response()->json(['message' => 'OTP valid. Perubahan email dapat disimpan.']);
    }

    private function validateRequestedEmail(Request $request): string
    {
        return $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($request->user()->id)],
        ])['email'];
    }

    private function hasAuthorisedEmailChange(Request $request, User $user, string $email): bool
    {
        $authorisation = $request->session()->get('profile_email_change_authorisation');

        return $authorisation
            && $authorisation['user_id'] === $user->id
            && mb_strtolower($authorisation['email']) === mb_strtolower($email)
            && Carbon::createFromTimestamp($authorisation['expires_at'])->isFuture();
    }

    private function emailChangeOtpRequiredResponse(ProfileUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $message = 'Perubahan email memerlukan verifikasi OTP dari nomor VP.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'requires_otp' => true], 422);
        }

        return Redirect::back()->withErrors(['email' => $message]);
    }

    private function maskedVpPhone(): string
    {
        $phone = (string) config('services.vp_otp.phone');

        return mb_substr($phone, 0, 4).'••••'.mb_substr($phone, -4);
    }

    /**
     * Tampilkan foto profil user (disk privat, hanya untuk user yang sudah login).
     */
    public function photo(User $user): StreamedResponse
    {
        $disk = Storage::disk(User::profilePhotoDisk());

        abort_unless($user->profile_photo_path && $disk->exists($user->profile_photo_path), 404);

        return $disk->response($user->profile_photo_path, null, [
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        abort_if($request->user()->isSuperAdmin(), 403, 'Akun Super Admin tidak dapat dihapus.');

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
