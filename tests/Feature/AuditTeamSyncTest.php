<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pilihan auditor di Engagement, Audit Program, Kertas Kerja Pemeriksaan & Daftar Temuan Sementara
 * mengikuti tim SPT terkait (Penyelia → Ketua Tim → Anggota Tim).
 */
class AuditTeamSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $penyelia;

    private User $ketua;

    private User $anggota;

    private User $outsider;

    private Spt $spt;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->penyelia = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Barus']);
        $this->ketua = User::factory()->create(['first_name' => 'Agata', 'last_name' => 'Pamungkas']);
        $this->anggota = User::factory()->create(['first_name' => 'Fenny', 'last_name' => 'Probowati']);
        $this->outsider = User::factory()->create(['first_name' => 'Wulan', 'last_name' => 'Falentina']);
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);

        $this->spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-020/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'penanggungjawab_id' => User::factory()->create()->id,
            'penyelia_id' => $this->penyelia->id, 'ketua_tim_id' => $this->ketua->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $this->spt->anggotaTim()->attach([$this->anggota->id, $this->ketua->id]);
    }

    public function test_spt_team_is_ordered_penyelia_ketua_anggota_without_duplicates(): void
    {
        $team = $this->spt->fresh()->auditTeam();

        $this->assertSame([$this->penyelia->id, $this->ketua->id, $this->anggota->id], $team->pluck('id')->all());
        $this->assertSame(['Ketua Tim', 'Anggota Tim'], $team[1]['roles']);
        $this->assertFalse($team->contains('id', $this->outsider->id));
    }

    public function test_engagement_lead_must_come_from_selected_spt_team(): void
    {
        $payload = [
            'spt_id' => $this->spt->id, 'title' => 'Finance Audit', 'department_id' => $this->department->id,
            'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'SPT',
        ];

        $admin = $this->admin();

        $this->actingAs($admin)->post(route('audit-engagements.store'), $payload + ['lead_auditor_id' => $this->outsider->id])
            ->assertSessionHasErrors('lead_auditor_id');

        $this->actingAs($admin)->post(route('audit-engagements.store'), $payload + ['lead_auditor_id' => $this->ketua->id])
            ->assertRedirect();
        $engagement = AuditEngagement::sole();
        $this->assertTrue($engagement->isTeamMember($this->anggota->id));
        $this->assertFalse($engagement->isTeamMember($this->outsider->id));

        // Form Audit Program hanya menawarkan tim SPT
        $this->actingAs($this->ketua)->get(route('audit-programs.create', ['engagement' => $engagement->id]))
            ->assertOk()->assertSee('Fenny Probowati')->assertDontSee('Wulan Falentina');
    }

    public function test_finding_preparer_outside_team_is_rejected(): void
    {
        $engagement = AuditEngagement::create([
            'title' => 'Finance Audit', 'department_id' => $this->department->id, 'spt_id' => $this->spt->id,
            'lead_auditor_id' => $this->ketua->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'DTS',
        ]);
        // DTS terbentuk dari Judul KKP; penyusunnya diubah lewat Edit DTS
        $finding = $this->kkpFinding($engagement);
        $payload = [
            'department_id' => $this->department->id, 'title' => 'Temuan', 'classification' => 'People',
            'severity' => 'HIGH', 'pic' => 'Controller', 'kondisi' => 'K', 'kriteria' => 'K', 'sebab' => 'S', 'akibat' => 'A', 'rekomendasi' => 'R',
        ];

        $admin = $this->superAdmin();

        $this->actingAs($admin)->put(route('findings.update', $finding), $payload + ['assigned_to' => $this->outsider->id])
            ->assertSessionHasErrors('assigned_to');
        $this->actingAs($admin)->put(route('findings.update', $finding), $payload + ['assigned_to' => $this->anggota->id])
            ->assertRedirect();
        $this->assertSame($this->anggota->id, $finding->fresh()->assigned_to);
    }
}
