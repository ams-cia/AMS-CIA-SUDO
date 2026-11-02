<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Daftar Penanggungjawab (Administrator & Super Admin): user yang boleh membuat Annual Audit dan
 * dipilih sebagai Penanggungjawab-nya. User lain tidak terikat role; Penyelia, Ketua Tim, dan
 * Anggota Tim ditetapkan per audit.
 */
class PenanggungjawabController extends Controller
{
    public function index(): View
    {
        $users = User::assignable()->with(['roles', 'department'])->withCount('auditPlansAsPenanggungjawab')
            ->orderBy('first_name')->orderBy('last_name')->get();

        return view('penanggungjawab.index', [
            'rows' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'initials' => $user->initials,
                'photo_url' => $user->profile_photo_url,
                'employee_code' => $user->employee_code,
                'job_title' => $user->job_title,
                'department' => $user->department?->name,
                'active' => $user->isActive(),
                'is_penanggungjawab' => $user->isPenanggungjawab(),
                'plans' => $user->audit_plans_as_penanggungjawab_count,
                'update_url' => route('penanggungjawab.update', $user),
            ])->values(),
            'total' => $users->filter->isPenanggungjawab()->count(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isAdministrator(), 422, 'Akun Super Admin / Administrator tidak masuk daftar Penanggungjawab.');
        $add = $request->boolean('penanggungjawab');

        Role::findOrCreate(User::PENANGGUNGJAWAB_ROLE);
        $add ? $user->assignRole(User::PENANGGUNGJAWAB_ROLE) : $user->removeRole(User::PENANGGUNGJAWAB_ROLE);

        return back()->with('success', $add
            ? "{$user->name} ditambahkan ke daftar Penanggungjawab."
            : "{$user->name} dikeluarkan dari daftar Penanggungjawab. Annual Audit yang sudah ditanganinya tetap atas namanya.");
    }
}
