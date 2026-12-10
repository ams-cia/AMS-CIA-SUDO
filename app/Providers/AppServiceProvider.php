<?php

namespace App\Providers;

use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\NotificationController;
use App\Models\AuditPlan;
use App\Models\User;
use App\Support\PendingApprovals;
use App\Support\Risk\RiskAccess;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\Provider as MicrosoftProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Navigasi halaman seluruh tabel memakai satu tampilan (sama dengan paginasi tabel di browser)
        Paginator::defaultView('vendor.pagination.ams');

        // Login akun Microsoft (Entra ID) lewat Socialite: Socialite::driver('microsoft')
        Event::listen(fn (SocialiteWasCalled $event) => $event->extendSocialite('microsoft', MicrosoftProvider::class));

        // Tambah, ubah, dan hapus data (Annual Audit, SPT, dan seluruh fitur tabel) hanya oleh Administrator & Super Admin.
        // Dipakai sebagai middleware rute (can:manage-data) dan untuk menampilkan tombol (@can('manage-data')).
        Gate::define('manage-data', fn (User $user) => $user->isAdministrator());

        // Backend (manajemen user, divisi, role & hak akses): hanya Super Admin (rute backend.*).
        Gate::define('manage-system', fn (User $user) => $user->isSuperAdmin());

        // Annual Audit dibuat oleh Administrator & daftar Penanggungjawab.
        // Tanpa rencana: membuat Annual Audit; dengan rencana: mengubahnya (Administrator / Penanggungjawab rencana itu)
        Gate::define('manage-annual-audit', fn (User $user, ?AuditPlan $plan = null) => $plan
            ? $plan->canEdit($user)
            : AuditPlan::canCreate($user));

        // Hak akses modul Risk Assessment: Gate "risk.view", "risk.create", dst. (config/risk.php)
        foreach (RiskAccess::ABILITIES as $ability) {
            Gate::define("risk.{$ability}", fn (User $user) => RiskAccess::can($user, $ability));
        }

        // Badge "menunggu persetujuan" pada menu sidebar: cache dibuang setiap kali data terkait berubah
        PendingApprovals::watch();

        // Data header (akun, notifikasi, shortcut pencarian) untuk layout utama
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();

            if (! $user) {
                return;
            }

            $view->with([
                'headerAccount' => $user->accountPayload(),
                'headerNotifications' => NotificationController::feedPayload($user),
                'headerShortcuts' => GlobalSearchController::menuItems($user),
                'pendingApprovals' => PendingApprovals::for($user),
            ]);
        });
    }
}
