<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Batl;
use App\Models\Department;
use App\Models\Exsum;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Support\PendingApprovals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Badge sidebar: jumlah dokumen menunggu persetujuan user, sesuai perannya pada SPT terkait. */
class PendingApprovalBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_badges_count_items_waiting_for_the_users_role_on_the_spt(): void
    {
        $pj = User::factory()->create();
        $penyelia = User::factory()->create();
        $ketua = User::factory()->create();
        $anggota = User::factory()->create();
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $sptData = fn (array $extra) => $extra + [
            'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang', 'department_id' => $department->id,
            'penanggungjawab_id' => $pj->id, 'penyelia_id' => $penyelia->id, 'ketua_tim_id' => $ketua->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ];
        $spt = Spt::create($sptData(['nomor_surat' => 'ST-001', 'status' => 'APPROVED']));
        $spt->anggotaTim()->attach($anggota->id);
        Spt::create($sptData(['nomor_surat' => 'ST-002', 'status' => 'REVIEW'])); // menunggu persetujuan Penanggungjawab

        $engagement = AuditEngagement::create([
            'title' => 'Audit Finance', 'department_id' => $department->id, 'spt_id' => $spt->id, 'lead_auditor_id' => $ketua->id,
            'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'DTS',
        ]);
        $procedure = fn (string $code, string $status) => AuditProcedure::create([
            'procedure_code' => $code, 'working_paper_code' => 'WP-'.$code, 'audit_engagement_id' => $engagement->id, 'area' => 'Kas',
            'objective' => 'Tujuan.', 'scope' => 'Lingkup.', 'method' => 'Observasi', 'status' => $status,
        ]);
        $procedure('APR-T-1', 'Completed');          // → Penyelia
        $procedure('APR-T-2', 'Penyelia Reviewed');  // → Penanggungjawab
        $procedure('APR-T-3', 'Reviewed');           // selesai

        $this->kkpFinding($engagement, ['title' => 'Judul Diajukan'], 'submitted');   // KKP → Ketua Tim
        $this->kkpFinding($engagement, ['title' => 'Draft DTS'], 'approved');          // DTS Draft → Ketua Tim
        $this->kkpFinding($engagement, ['title' => 'Menunggu Penyelia', 'dts_stage' => 'DTS']); // DTS → Penyelia
        $this->kkpFinding($engagement, ['title' => 'Sudah Final', 'dts_stage' => 'Persetujuan', 'penyelia_approved_at' => now()]);

        $lhp = Lhp::create(['nomor_lhp' => 'LHP-T', 'tanggal_lhp' => '2026-06-01', 'spt_id' => $spt->id, 'judul_lhp' => 'LHP', 'status' => 'PENDING_APPROVAL']);
        Batl::create(['nomor_batl' => 'BA-T', 'tanggal_batl' => '2026-07-01', 'spt_id' => $spt->id, 'judul_batl' => 'BATL', 'status' => 'PENDING_APPROVAL']);

        $zero = ['spt' => 0, 'audit_program' => 0, 'kkp' => 0, 'dts' => 0, 'lhp' => 0, 'batl' => 0];
        $this->assertSame(['spt' => 1, 'audit_program' => 1, 'kkp' => 0, 'dts' => 0, 'lhp' => 1, 'batl' => 1], PendingApprovals::for($pj));
        $this->assertSame(array_replace($zero, ['audit_program' => 1, 'dts' => 1]), PendingApprovals::for($penyelia));
        $this->assertSame(array_replace($zero, ['kkp' => 1, 'dts' => 1]), PendingApprovals::for($ketua));
        $this->assertSame($zero, PendingApprovals::for($anggota));
        $this->assertSame($zero, PendingApprovals::for($this->admin())); // bukan pemegang peran SPT

        // Badge tampil di sidebar user yang bersangkutan
        $this->actingAs($pj)->get(route('dashboard'))->assertOk()
            ->assertSee('data-pending-badge="spt"', false)->assertSee('data-pending-badge="lhp"', false)
            ->assertSee('1 LHP / EXSUM menunggu persetujuan Anda')->assertDontSee('data-pending-badge="dts"', false);
        $this->actingAs($anggota)->get(route('dashboard'))->assertOk()->assertDontSee('data-pending-badge', false);

        // Setelah disetujui, hitungan langsung berkurang (cache dibuang saat data berubah)
        // LHP PKPT disetujui → kini menunggu EXSUM dari Penanggungjawab; setelah EXSUM Final, hitungan habis
        $lhp->update(['status' => 'APPROVED']);
        $this->assertSame(1, PendingApprovals::for($pj)['lhp']);
        Exsum::create(['lhp_id' => $lhp->id, 'spt_id' => $spt->id, 'nomor' => 'SUM-T', 'tanggal' => '2026-06-05', 'perihal' => 'LHP', 'status' => 'FINAL']);
        $this->assertSame(0, PendingApprovals::for($pj)['lhp']);
    }
}
