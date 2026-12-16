<?php

namespace App\Http\Middleware;

use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batas portal Audit Khusus (Riksus):
 * - Mode Riksus: hanya menu Riksus (Dashboard, IOC, SPT, KKP, Laporan Audit) dan utilitas akun yang boleh dibuka;
 *   rute lain (Annual Audit, Audit Program, DTS, MTL, ...) dialihkan ke Dashboard Riksus. Hak Akses Riksus
 *   dicek ulang setiap request; bila dicabut, sesi diakhiri.
 * - Mode Reguler: halaman Riksus (selain login) mengarah ke halaman login Riksus.
 */
class PortalGuard
{
    /** Rute yang tersedia di portal Riksus. */
    public const RIKSUS_ROUTES = [
        'riksus.*',
        'spt.*',
        'working-papers.*',
        'lhps.*',
        'profile.*',
        'notifications.*',
        'users.photo',
        'formats.image',
        'workdays.*',
        'search',
        'logout',
        'password.update',
        'password.confirm',
        'verification.*',
    ];

    /** Rute Riksus yang terbuka tanpa mode Riksus (pintu masuk). */
    public const ENTRY_ROUTES = ['riksus.login', 'riksus.login.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $name = $route?->getName();

        if (Portal::isRiksus()) {
            $user = $request->user();

            if ($user && ! Portal::canAccess($user)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('riksus.login')->withErrors(['riksus' => 'Akses Audit Khusus akun Anda telah dicabut.']);
            }

            if ($user && $name !== null && ! $request->routeIs(...self::RIKSUS_ROUTES)) {
                if ($request->expectsJson()) {
                    abort(404);
                }

                return redirect()->route('riksus.dashboard');
            }

            return $next($request);
        }

        if ($name !== null && $request->routeIs('riksus.*') && ! $request->routeIs(...self::ENTRY_ROUTES)) {
            return redirect()->route('riksus.login');
        }

        return $next($request);
    }
}
