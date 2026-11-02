<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * User tidak lagi terikat role audit. Peran ditetapkan per audit oleh sistem:
     * Penanggungjawab dipilih saat Annual Audit dibuat, Penyelia saat Annual Audit diubah,
     * Ketua Tim & Anggota Tim oleh Penyelia saat menyusun SPT.
     * Role akun yang tersisa: Super Admin, Admin (Administrator), dan Penanggungjawab
     * (daftar user yang boleh menjadi Penanggungjawab Annual Audit).
     */
    public const RETIRED_ROLES = ['Penyelia', 'Ketua Tim', 'Anggota Tim', 'Quality Assurance', 'Audit Manager', 'Auditee Head', 'Auditee Focal Point', 'Executive', 'Viewer'];

    public function up(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->foreignId('penanggungjawab_id')->nullable()->after('penyelia_id')->constrained('users')->nullOnDelete();
        });

        // Annual Audit lama: Penanggungjawab dari SPT-nya, selain itu akun Penanggungjawab pertama
        $fallback = Role::where('name', User::PENANGGUNGJAWAB_ROLE)->exists()
            ? User::role(User::PENANGGUNGJAWAB_ROLE)->orderBy('id')->value('id')
            : null;
        foreach (DB::table('audit_plans')->pluck('id') as $planId) {
            $fromSpt = DB::table('spts')->where('audit_plan_id', $planId)->whereNotNull('penanggungjawab_id')->orderByDesc('id')->value('penanggungjawab_id');
            DB::table('audit_plans')->where('id', $planId)->update(['penanggungjawab_id' => $fromSpt ?? $fallback]);
        }

        Role::whereIn('name', self::RETIRED_ROLES)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::RETIRED_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        Schema::table('audit_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('penanggungjawab_id');
        });
    }
};
