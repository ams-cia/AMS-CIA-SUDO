<?php

namespace Tests;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /** Administrator: peran front end yang boleh menambah, mengubah, dan menghapus data (Gate manage-data). */
    protected function admin(array $attributes = []): User
    {
        Role::findOrCreate('Admin');
        $admin = User::factory()->create($attributes);
        $admin->assignRole('Admin');

        return $admin;
    }

    /** Akun di daftar Penanggungjawab: boleh membuat Annual Audit dan dipilih sebagai Penanggungjawab-nya. */
    protected function penanggungjawab(array $attributes = []): User
    {
        Role::findOrCreate(User::PENANGGUNGJAWAB_ROLE);
        $user = User::factory()->create($attributes);
        $user->assignRole(User::PENANGGUNGJAWAB_ROLE);

        return $user;
    }

    /** Super Admin: backend (Gate manage-system) sekaligus seluruh kontrol front end; tidak dapat dihapus. */
    protected function superAdmin(array $attributes = []): User
    {
        Role::findOrCreate(User::SUPER_ADMIN_ROLE);
        $superAdmin = User::factory()->create($attributes + ['job_title' => User::SUPER_ADMIN_JOB_TITLE]);
        $superAdmin->assignRole(User::SUPER_ADMIN_ROLE);

        return $superAdmin;
    }

    /**
     * Annual Audit dengan Penyelia yang ditetapkan: SPT hanya dapat dibuat dari Annual Audit
     * ("Add Draft Annual Audit") oleh Penyelia-nya, satu SPT per Annual Audit.
     */
    protected function annualAudit(User $penyelia, string $type = 'PKPT', array $attributes = []): AuditPlan
    {
        return AuditPlan::create($attributes + [
            'nomor_pkpt' => 'AP-TEST-'.str_pad((string) (AuditPlan::withTrashed()->count() + 1), 3, '0', STR_PAD_LEFT),
            'title' => 'Annual Audit Uji',
            'type' => $type,
            'risk_level' => 'HIGH',
            'status' => 'Planned',
            'fiscal_year' => 2026,
            'penyelia_id' => $penyelia->id,
        ]);
    }

    /**
     * Audit Program engagement disetujui (syarat membuat KKP): seluruh prosedurnya dijadikan Reviewed;
     * bila belum ada prosedur, dibuat satu prosedur uji dengan kode di luar penomoran APR/KKP biasa.
     */
    protected function approveAuditProgram(AuditEngagement $engagement): void
    {
        if (! $engagement->procedures()->exists()) {
            $number = AuditProcedure::count() + 1;
            AuditProcedure::create([
                'audit_engagement_id' => $engagement->id, 'procedure_code' => "APR-UJI-{$number}", 'working_paper_code' => "KKP-UJI-{$number}",
                'area' => 'Area Uji', 'objective' => 'Tujuan uji.', 'method' => 'Observation', 'sample_type' => 'Population',
            ]);
        }
        $engagement->procedures()->update(['status' => 'Reviewed']);
        $engagement->unsetRelation('procedures');
    }
}
