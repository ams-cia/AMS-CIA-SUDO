<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Portal aktif sesi ini: Audit Reguler (bawaan, hijau) atau Audit Khusus / Riksus (merah, tersembunyi).
 *
 * Mode Riksus seperti mode incognito: satu sesi browser berada di satu portal; masuk lewat /riksus/login
 * (akun ber-Akses Riksus), keluar = logout penuh. Dokumen inti (SPT, engagement, KKP, temuan, Laporan)
 * memiliki kolom `portal` dan otomatis disaring ke portal aktif (Models\Concerns\BelongsToPortal).
 */
class Portal
{
    public const REGULER = 'reguler';

    public const RIKSUS = 'riksus';

    public const SESSION_KEY = 'portal';

    /** Penanda di sesi saat login Microsoft dimulai dari halaman login Riksus. */
    public const LOGIN_INTENT_KEY = 'login_portal';

    /** Portal pemaksa (dipakai saat request tanpa sesi, mis. tes / perintah artisan yang menyetel portal). */
    private static ?string $forced = null;

    /**
     * Portal aktif: dari sesi request web; null di console/queue tanpa sesi (tanpa saringan, seluruh data).
     */
    public static function current(): ?string
    {
        if (static::$forced !== null) {
            return static::$forced;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        $request = request();
        if (! $request->hasSession()) {
            return null;
        }

        return $request->session()->get(self::SESSION_KEY) === self::RIKSUS ? self::RIKSUS : self::REGULER;
    }

    /** Hasil pengecekan kolom (per proses). */
    private static ?bool $ready = null;

    /**
     * Kolom portal sudah ada di database (migration Riksus sudah dijalankan). Sebelum itu portal tidak
     * menyaring apa pun dan dokumen baru tidak diberi penanda, agar aplikasi tetap berjalan normal.
     * Hasil "siap" disimpan permanen di cache; "belum siap" dicek ulang pada request berikutnya.
     */
    public static function ready(): bool
    {
        if (static::$ready !== null) {
            return static::$ready;
        }
        if (Cache::get('portal:ready')) {
            return static::$ready = true;
        }

        try {
            $ready = Schema::hasColumn('spts', 'portal') && Schema::hasColumn('users', 'riksus_access');
        } catch (Throwable) {
            $ready = false;
        }
        $ready ? Cache::forever('portal:ready', true) : null;

        return static::$ready = $ready;
    }

    /** Lupakan hasil pengecekan kolom (dipakai tes / setelah migration). */
    public static function flushReady(): void
    {
        static::$ready = null;
        Cache::forget('portal:ready');
    }

    /** Portal untuk dokumen baru (bawaan reguler bila tidak ada sesi). */
    public static function forNew(): string
    {
        return static::current() ?? self::REGULER;
    }

    public static function isRiksus(): bool
    {
        return static::current() === self::RIKSUS;
    }

    /** Akun yang boleh masuk portal Riksus: dicentang Super Admin (Akses Riksus), Super Admin selalu boleh. */
    public static function canAccess(?User $user): bool
    {
        return $user !== null && static::ready() && $user->isActive() && ($user->riksus_access || $user->isSuperAdmin());
    }

    public static function enter(): void
    {
        request()->session()->put(self::SESSION_KEY, self::RIKSUS);
    }

    public static function leave(): void
    {
        request()->session()->forget(self::SESSION_KEY);
    }

    /** Jalankan callback dengan portal tertentu (mis. perintah artisan untuk satu portal). */
    public static function using(?string $portal, callable $callback): mixed
    {
        $previous = static::$forced;
        static::$forced = $portal;

        try {
            return $callback();
        } finally {
            static::$forced = $previous;
        }
    }
}
