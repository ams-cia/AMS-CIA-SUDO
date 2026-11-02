<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/** Backend · Dashboard Sistem (Super Admin): ringkasan akun, divisi, role, dan aktivitas login. */
class DashboardController extends Controller
{
    /** Sesi dengan aktivitas dalam rentang ini dihitung "sedang online". */
    private const ONLINE_MINUTES = 15;

    public function __invoke(): View
    {
        $roles = Role::withCount('users')->orderBy('name')->get();

        return view('backend.dashboard', [
            'stats' => [
                'users' => User::count(),
                'active' => User::where('status', 'ACTIVE')->count(),
                'inactive' => User::where('status', '!=', 'ACTIVE')->count(),
                'deleted' => User::onlyTrashed()->count(),
                'departments' => Department::active()->count(), // Group Divisi aktif (kode lama nonaktif tidak dihitung)
                'roles' => $roles->count(),
                'online' => $this->onlineCount(),
            ],
            'roles' => $roles,
            // User tanpa role: peran ditetapkan per audit
            'plainUsers' => User::doesntHave('roles')->count(),
            'recentLogins' => User::with('roles')->whereNotNull('last_login')->latest('last_login')->take(8)->get(),
            'newestUsers' => User::with('roles')->latest()->take(5)->get(),
        ]);
    }

    private function onlineCount(): ?int
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', now()->subMinutes(self::ONLINE_MINUTES)->getTimestamp())
            ->distinct()
            ->count('user_id');
    }
}
