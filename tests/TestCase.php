<?php

namespace Tests;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\User;
use App\Models\Finding;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use App\Support\KkpDtsSync;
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
     * KKP engagement (syarat membuat DTS: 1 KKP = 1 DTS, nomor DTS mengikuti nomor KKP).
     * Dibuat tanpa event agar tahap engagement uji tidak ikut berubah.
     */
    protected function kkp(AuditEngagement $engagement, ?string $code = null): WorkingPaper
    {
        return WorkingPaper::withoutEvents(fn () => WorkingPaper::create([
            'wp_code' => $code ?? 'KKP-'.$engagement->start_date->year.'-'.str_pad((string) (WorkingPaper::count() + 1), 3, '0', STR_PAD_LEFT),
            'audit_engagement_id' => $engagement->id, 'title' => 'KKP Uji', 'area' => 'Area Uji',
            'prepared_date' => $engagement->start_date, 'status' => 'Reviewed',
        ]));
    }

    /**
     * Temuan DTS yang terbentuk dari satu Judul KKP (alur sebenarnya: KkpDtsSync), default sudah disetujui Ketua Tim.
     * Kolom judul & uraian diisi pada Judul KKP; kolom DTS lain ($attributes) diisikan langsung ke temuan.
     */
    protected function kkpFinding(AuditEngagement $engagement, array $attributes = [], string $reviewStatus = 'approved', ?int $preparerId = null): Finding
    {
        $paper = WorkingPaper::where('audit_engagement_id', $engagement->id)->orderBy('wp_code')->first() ?? $this->kkp($engagement);
        $position = $paper->sections()->count() + 1;
        $section = WorkingPaperSection::create([
            'working_paper_id' => $paper->id,
            'position' => $position,
            'title' => $attributes['title'] ?? "Temuan Uji {$position}",
            'prepared_by' => $preparerId,
            'kondisi' => $attributes['kondisi'] ?? 'Kondisi uji.',
            'kriteria' => $attributes['kriteria'] ?? 'Kriteria uji.',
            'sebab' => $attributes['sebab'] ?? 'Sebab uji.',
            'akibat' => $attributes['akibat'] ?? 'Akibat uji.',
            'rekomendasi' => $attributes['rekomendasi'] ?? 'Rekomendasi uji.',
            'review_status' => $reviewStatus,
        ]);
        $finding = KkpDtsSync::syncSection($section, $paper->load('engagement'));
        $extra = collect($attributes)->except(KkpDtsSync::KKP_FIELDS)->all();
        if ($extra !== []) {
            $finding->forceFill($extra)->saveQuietly();
        }

        return $finding->fresh();
    }

    /**
     * Audit Program engagement Completed (syarat membuat KKP): seluruh prosedurnya dijadikan Reviewed
     * dan AP bertanda tangan dianggap sudah diunggah; bila belum ada prosedur, dibuat satu prosedur uji
     * dengan kode di luar penomoran APR/KKP biasa.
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
        $engagement->procedures()->update(['status' => 'Reviewed', 'signed_file_path' => 'audit-programs/signed/uji.pdf', 'signed_file_name' => 'uji.pdf', 'signed_uploaded_at' => now()]);
        $engagement->unsetRelation('procedures');
    }
}
