<?php

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Pemisahan backend & front end:
     * - role baru "Super Admin" + satu akun Super Admin (backend + seluruh kontrol front end, tidak dapat dihapus);
     * - akun "System Admin" (role Admin) berganti nama menjadi "Administrator" dan hanya memegang front end.
     */
    public function up(): void
    {
        // Instalasi baru (tabel users masih kosong): role & akun dibuat oleh DatabaseSeeder
        if (! User::exists()) {
            return;
        }

        Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web');
        Role::findOrCreate(User::ADMIN_ROLE, 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        User::role(User::ADMIN_ROLE)
            ->where('first_name', 'System')->where('last_name', 'Admin')
            ->update(['first_name' => 'Administrator', 'last_name' => '', 'job_title' => 'Administrator']);

        if (User::role(User::SUPER_ADMIN_ROLE)->exists()) {
            return;
        }

        $superAdmin = User::withTrashed()->firstOrNew(['email' => 'superadmin@ams.com']);
        $superAdmin->forceFill([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'password' => $superAdmin->password ?? Hash::make('password'),
            'department_id' => Department::where('code', 'JKTDAQG')->value('id'),
            'job_title' => User::SUPER_ADMIN_JOB_TITLE,
            'status' => 'ACTIVE',
            'email_verified_at' => now(),
            'deleted_at' => null,
        ])->save();

        $superAdmin->syncRoles([User::SUPER_ADMIN_ROLE]);
    }

    public function down(): void
    {
        User::role(User::ADMIN_ROLE)
            ->where('first_name', 'Administrator')->where('last_name', '')
            ->update(['first_name' => 'System', 'last_name' => 'Admin', 'job_title' => User::SUPER_ADMIN_JOB_TITLE]);
    }
};
