<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Backend · Role & Hak Akses (Super Admin): jenis akun, cakupan aksesnya, dan pemegangnya.
 * Jenis akun diubah lewat Manajemen User (Penanggungjawab juga lewat menu Penanggungjawab di front end).
 */
class RoleController extends Controller
{
    /** Ringkasan hak akses per jenis akun. */
    public const DESCRIPTIONS = [
        User::SUPER_ADMIN_ROLE => 'Backend (manajemen user, Group Divisi, role & hak akses) sekaligus seluruh kontrol front end. Hanya satu akun dan tidak dapat dihapus.',
        User::ADMIN_ROLE => 'Kontrol penuh front end: tambah, ubah, dan hapus data di seluruh modul audit, mengatur daftar Penanggungjawab, serta memilih Penanggungjawab Annual Audit.',
        User::PENANGGUNGJAWAB_ROLE => 'Daftar Penanggungjawab: boleh membuat Annual Audit dan dipilih sebagai Penanggungjawab-nya. Penanggungjawab Annual Audit menetapkan Penyelia dan menyetujui SPT, Audit Program, DTS, LHP, serta BATL audit tersebut.',
        User::USER_LABEL => 'Tidak terikat role. Peran ditetapkan per audit oleh sistem: Penyelia dipilih Penanggungjawab pada Annual Audit, Ketua Tim dan Anggota Tim dipilih Penyelia saat menyusun SPT.',
    ];

    /** Peran per audit (bukan role akun) dan siapa yang menetapkannya. */
    public const AUDIT_ROLES = [
        ['Penanggungjawab', 'Dipilih saat Annual Audit dibuat (oleh Administrator atau akun Penanggungjawab), dari daftar Penanggungjawab.'],
        ['Penyelia', 'Dipilih Penanggungjawab Annual Audit (atau Administrator) lewat Edit Plan; hanya ia yang dapat membuat SPT-nya.'],
        ['Ketua Tim', 'Dipilih Penyelia saat menyusun SPT.'],
        ['Anggota Tim', 'Dipilih Penyelia saat menyusun SPT.'],
    ];

    public function __invoke(): View
    {
        $holders = fn (string $role) => Role::where('name', $role)->exists()
            ? User::role($role)->orderBy('first_name')->get()
            : collect();

        $roles = collect([User::SUPER_ADMIN_ROLE, User::ADMIN_ROLE, User::PENANGGUNGJAWAB_ROLE])->map(fn (string $role) => [
            'name' => $role,
            'label' => User::roleLabel($role),
            'description' => self::DESCRIPTIONS[$role],
            'users' => $holders($role),
        ])->push([
            'name' => User::USER_LABEL,
            'label' => User::USER_LABEL,
            'description' => self::DESCRIPTIONS[User::USER_LABEL],
            'users' => User::doesntHave('roles')->orderBy('first_name')->get(),
        ]);

        return view('backend.roles.index', [
            'roles' => $roles,
            'auditRoles' => self::AUDIT_ROLES,
        ]);
    }
}
