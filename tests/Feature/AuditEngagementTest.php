<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkCalendar;
use App\Models\WorkingPaper;
use Database\Seeders\AuditEngagementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditEngagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $lead;

    private AuditPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        WorkCalendar::syncNationalHolidays(2026);
        WorkCalendar::syncNationalHolidays(2027);
        $this->department = Department::create(['name' => 'Flight Operations', 'code' => 'FLT-OPS']);
        $this->lead = User::factory()->create(['first_name' => 'Sofyan', 'last_name' => 'Irawan']);
        $this->plan = AuditPlan::create([
            'nomor_pkpt' => 'AP-2026-001', 'title' => 'Flight Operations Safety Compliance', 'type' => 'PKPT',
            'division_id' => $this->department->id, 'risk_level' => 'HIGH', 'auditor_id' => $this->lead->id,
            'start_date' => '2026-09-23', 'end_date' => '2027-02-01', 'status' => 'Planned', 'fiscal_year' => 2026,
            'scope_description' => 'Kepatuhan manual operasi penerbangan.',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'audit_plan_id' => $this->plan->id,
            'title' => 'Flight Operations Safety Compliance',
            'department_id' => $this->department->id,
            'lead_auditor_id' => $this->lead->id,
            'start_date' => '2026-09-23',
            'current_stage' => 'SPT',
            'objective' => 'Kepatuhan manual operasi penerbangan.',
        ];
    }

    public function test_status_and_progress_follow_stage(): void
    {
        $engagement = AuditEngagement::create($this->payload() + ['end_date' => '2027-02-01']);

        $this->assertSame('AE-2026-001', $engagement->engagement_code);
        $this->assertSame('Planned', $engagement->status);
        $this->assertSame(0, $engagement->progress);
        $this->assertSame('Audit Program', $engagement->nextStage());

        $engagement->update(['current_stage' => 'DTS']);
        $this->assertSame('In Progress', $engagement->status);
        $this->assertSame(43, $engagement->progress); // tahap 4 dari 7
        $this->assertCount(2, $engagement->stage_history);

        // Setelah tahap 7 (Monitoring Tindak Lanjut) engagement ditutup
        $engagement->update(['current_stage' => 'Monitoring Tindak Lanjut']);
        $this->assertSame(86, $engagement->progress);
        $this->assertSame('Closed', $engagement->nextStage());

        $engagement->update(['current_stage' => 'Closed']);
        $this->assertSame('Closed', $engagement->status);
        $this->assertSame(100, $engagement->progress);
        $this->assertNull($engagement->nextStage());
        $this->assertSame('AE-2026-002', AuditEngagement::nextCode(2026));
    }

    public function test_store_computes_period_and_notifies_lead(): void
    {
        $this->actingAs(User::factory()->create())->post(route('audit-engagements.store'), $this->payload())->assertForbidden();

        $response = $this->actingAs($this->admin())->post(route('audit-engagements.store'), $this->payload());

        $engagement = AuditEngagement::first();
        $response->assertRedirect(route('audit-engagements.show', $engagement));
        $this->assertSame('2027-02-01', $engagement->end_date->toDateString()); // 90 hari kerja + libur nasional
        $this->assertSame(1, $this->lead->notifications()->count());
    }

    public function test_stage_advances_automatically_from_module_documents(): void
    {
        $penanggungjawab = User::factory()->create();
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-009/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'audit_plan_id' => $this->plan->id, 'penanggungjawab_id' => $penanggungjawab->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);
        $engagement = AuditEngagement::create($this->payload(['spt_id' => $spt->id]) + ['end_date' => '2027-02-01']);
        $other = AuditEngagement::create($this->payload(['spt_id' => $spt->id, 'audit_plan_id' => null]) + ['end_date' => '2027-02-01']);
        $this->assertSame('SPT', $engagement->fresh()->current_stage);

        // 1 → 2: SPT disetujui (seluruh engagement SPT ikut maju). Engagement berjalan → status Annual Audit In Progress;
        // Progress Keseluruhan tetap dari penilaian tahapan
        $spt->update(['status' => 'APPROVED']);
        $this->assertSame(['Audit Program', 14], [$engagement->fresh()->current_stage, $engagement->fresh()->progress]);
        $this->assertSame('Audit Program', $other->fresh()->current_stage);
        $this->assertSame(['In Progress', 0], [$this->plan->fresh()->status, $this->plan->fresh()->overall_progress]);

        // 2 → 3: baru setelah Audit Program Completed (approved Penanggung Jawab + AP bertanda tangan diunggah)
        $procedure = AuditProcedure::create([
            'audit_engagement_id' => $engagement->id, 'procedure_code' => 'APR-2026-001', 'working_paper_code' => 'KKP-2026-001',
            'area' => 'Area', 'objective' => 'Tujuan.', 'method' => 'Observation', 'sample_type' => 'Population', 'status' => 'Reviewed',
        ]);
        $this->assertSame('Audit Program', $engagement->fresh()->current_stage);
        $procedure->update(['signed_file_path' => 'audit-programs/signed/ap.pdf', 'signed_file_name' => 'ap.pdf']);
        $engagement->refresh();
        $this->assertSame('KKP', $engagement->current_stage);
        $this->assertSame(['KKP', 'Otomatis', true], [last($engagement->stage_history)['stage'], last($engagement->stage_history)['by'], last($engagement->stage_history)['auto']]);
        $this->assertContains('Engagement masuk tahap KKP', $this->lead->notifications()->pluck('data')->pluck('title')->all());

        // Tahap tidak mundur walau Audit Program dibuka kembali
        $procedure->update(['status' => 'In Progress']);
        $this->assertSame('KKP', $engagement->fresh()->current_stage);

        // 4 → 5: seluruh temuan DTS mencapai Persetujuan; 5 → 7: LHP disetujui; Closed: rekomendasi seluruhnya Closed
        $finding = Finding::create(['title' => 'Temuan', 'spt_id' => $spt->id, 'audit_engagement_id' => $engagement->id, 'department_id' => $this->department->id, 'severity' => 'HIGH']);
        $this->assertSame('KKP', $engagement->fresh()->current_stage);
        $finding->update(['dts_stage' => 'Persetujuan']);
        $this->assertSame('LHA', $engagement->fresh()->current_stage);
        $recommendation = Recommendation::create(['finding_id' => $finding->id, 'recommendation' => 'Perbaiki SOP.', 'priority' => 'High', 'pic' => 'VP Flight Operations', 'target_date' => '2027-03-31', 'status' => 'Open']);
        $lhp = Lhp::create(['spt_id' => $spt->id, 'nomor_lhp' => 'LHP-001', 'tanggal_lhp' => '2026-12-01', 'judul_lhp' => 'LHP', 'status' => 'DRAFT']);
        $this->assertSame('LHA', $engagement->fresh()->current_stage);
        $lhp->update(['status' => 'APPROVED']);
        // 5 → 6: PKPT → Executive Summary; 6 → 7: EXSUM difinalkan Penanggungjawab
        $this->assertSame('Executive Summary', $engagement->fresh()->current_stage);
        $exsum = Exsum::create(['lhp_id' => $lhp->id, 'spt_id' => $spt->id, 'nomor' => 'SUM-001', 'tanggal' => '2026-12-05', 'perihal' => 'LHP', 'status' => 'DRAFT']);
        $this->assertSame('Executive Summary', $engagement->fresh()->current_stage);
        $exsum->update(['status' => 'FINAL']);
        $this->assertSame('Monitoring Tindak Lanjut', $engagement->fresh()->current_stage);
        $recommendation->update(['status' => 'Closed']);
        $this->assertSame(['Closed', 100], [$engagement->fresh()->current_stage, $engagement->fresh()->progress]);
        // Progres Annual Audit mengikuti engagement: engagement Closed (100%) = Annual Audit Completed
        $this->assertSame(['Completed', 100], [$this->plan->fresh()->status, $this->plan->fresh()->load('engagements')->display_progress]);

        // Tidak ada lagi pindah tahap manual
        $this->actingAs($this->admin())->patch("/audit-engagements/{$engagement->id}/stage", ['current_stage' => 'SPT'])->assertNotFound();
        $this->assertSame('Closed', $engagement->fresh()->current_stage);
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin())
            ->post(route('audit-engagements.store'), $this->payload(['title' => '', 'department_id' => '', 'lead_auditor_id' => '']))
            ->assertSessionHasErrors(['title', 'department_id', 'lead_auditor_id']);
    }

    public function test_index_create_and_show_pages(): void
    {
        $user = User::factory()->create();
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-001/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'audit_plan_id' => $this->plan->id, 'penanggungjawab_id' => $user->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        Finding::create(['title' => 'Temuan', 'spt_id' => $spt->id, 'department_id' => $this->department->id, 'severity' => 'HIGH', 'tanggapan_auditee' => 'Setuju']);
        $engagement = AuditEngagement::create($this->payload(['spt_id' => $spt->id, 'current_stage' => 'DTS']) + ['end_date' => '2027-02-01']);

        $this->actingAs($user)->get(route('audit-engagements.index'))
            ->assertOk()
            ->assertSee('AE-2026-001')
            ->assertSee('AP-2026-001')
            ->assertSee('Current Stage: Daftar Temuan Sementara (DTS)')
            ->assertSee('In Progress');

        $this->actingAs($user)->get(route('audit-engagements.create', ['audit_plan' => $this->plan->id]))->assertForbidden();
        $this->actingAs($this->admin())->get(route('audit-engagements.create', ['audit_plan' => $this->plan->id]))
            ->assertOk()
            ->assertSee('AE-2026-002')
            ->assertSee('2027-02-01');

        $response = $this->actingAs($user)->get(route('audit-engagements.show', $engagement));
        $response->assertOk()
            // Tanpa tombol pindah tahap: tahap berjalan otomatis
            ->assertDontSee('Lanjut ke tahap')->assertDontSee('Ubah tahap ke')
            ->assertSee('Tahap berjalan')
            ->assertSee('5. Laporan Hasil Audit (LHA)')
            // Alur engagement dan kartu modul berurutan 1–7 dari kiri ke kanan
            ->assertSeeInOrder(['Surat Perintah Tugas', 'Audit Program', 'Kertas Kerja Pemeriksaan', 'Daftar Temuan Sementara', 'Laporan Hasil Audit', 'Executive Summary', 'Monitoring Tindak Lanjut'])
            ->assertSeeInOrder(['1 · Surat Perintah Tugas (SPT)', '2 · Audit Program (AP)', '3 · Kertas Kerja Pemeriksaan (KKP)', '4 · Daftar Temuan Sementara (DTS)',
                '5 · Laporan Hasil Audit (LHA)', '6 · Executive Summary (EXSUM)', '7 · Monitoring Tindak Lanjut (MTL)'])
            ->assertSee('CITILINK/JKTDZQG/ST-001/2026')
            ->assertSee('1 temuan')
            ->assertSee('1 ditanggapi Group Divisi');

        // Detail Annual Audit (side panel): kartu engagement menampilkan progress dan tidak menjadi tautan;
        // ke engagement lewat tombol View Engagement
        $this->actingAs($user)->getJson(route('audit-plans.show', $this->plan->id))
            ->assertOk()
            ->assertJsonPath('plan.engagements.0.code', 'AE-2026-001')
            ->assertJsonPath('plan.engagements.0.progress', $engagement->fresh()->progress)
            ->assertJsonMissingPath('plan.engagements.0.url')
            ->assertJsonPath('plan.urls.engagement', route('audit-engagements.show', $engagement));

        $this->actingAs($user)->getJson(route('search', ['q' => 'AE-2026']))->assertJsonFragment(['key' => 'engagement']);
    }

    /** Panel "Keterkaitan dengan Modul Lain": progres dokumen, yang ditunggu, dan tautan langsung per tahap. */
    public function test_related_modules_show_document_progress_and_who_is_awaited(): void
    {
        [$penanggungjawab, $penyelia, $ketua, $anggota, $outsider] = User::factory()->count(5)->create()->all();
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-010/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'audit_plan_id' => $this->plan->id, 'penanggungjawab_id' => $penanggungjawab->id,
            'penyelia_id' => $penyelia->id, 'ketua_tim_id' => $ketua->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);
        $spt->anggotaTim()->attach($anggota->id);
        $engagement = AuditEngagement::create($this->payload(['spt_id' => $spt->id]) + ['end_date' => '2027-02-01']);
        $page = fn (User $user) => $this->actingAs($user)->get(route('audit-engagements.show', $engagement))->assertOk();
        $row = fn (User $user, string $stage) => $page($user)->viewData('modules')->firstWhere('stage', $stage);

        // SPT menunggu Penanggung Jawab: baginya "Giliran Anda"
        $sptRow = $row($penanggungjawab, 'SPT');
        $this->assertSame(['current', false, true, 'Menyetujui SPT.'], [$sptRow['state'], $sptRow['complete'], $sptRow['mine'], $sptRow['action']]);
        $this->assertFalse($row($penyelia, 'SPT')['mine']);
        $page($penanggungjawab)->assertSee('Giliran Anda')->assertSee('Belum ada rekomendasi');

        // Audit Program: posisi = langkah yang belum selesai; disetujui Penyelia dihitung selesai disusun
        $spt->update(['status' => 'APPROVED']);
        $procedure = AuditProcedure::create([
            'audit_engagement_id' => $engagement->id, 'area' => 'Area', 'objective' => 'Tujuan.', 'method' => 'Observation', 'sample_type' => 'Population', 'status' => 'Completed',
        ]);
        $this->assertSame([2, true], [$row($penyelia, 'Audit Program')['step'], $row($penyelia, 'Audit Program')['mine']]);
        $procedure->update(['status' => 'Penyelia Reviewed']);
        $ap = $row($penanggungjawab, 'Audit Program');
        $this->assertSame(['1 prosedur · 1 selesai', 3, true], [$ap['headline'], $ap['step'], $ap['mine']]);
        $procedure->update(['status' => 'Reviewed', 'signed_file_path' => 'ap.pdf']);
        $this->assertSame([5, true, null], [$row($ketua, 'Audit Program')['step'], $row($ketua, 'Audit Program')['complete'], $row($ketua, 'Audit Program')['waiting']]);

        // KKP: persetujuan per Judul KKP
        $paper = WorkingPaper::create(['audit_engagement_id' => $engagement->id, 'wp_code' => 'KKP-2026-777', 'title' => 'KKP', 'area' => 'Area', 'prepared_date' => '2026-10-01', 'status' => 'In Progress']);
        foreach (['approved', 'submitted', 'draft'] as $index => $status) {
            $paper->sections()->create(['position' => $index + 1, 'title' => "Judul {$index}", 'review_status' => $status]);
        }
        $kkp = $row($ketua, 'KKP');
        $this->assertSame([[1, 3, 'disetujui Ketua Tim'], 'Meninjau 1 Judul KKP.', true], [$kkp['meter'], $kkp['action'], $kkp['mine']]);

        // Laporan sudah disusun sementara KKP & DTS belum tuntas: tahap dilewati tetapi diberi tanda
        $approved = Finding::create(['title' => 'Temuan A', 'spt_id' => $spt->id, 'audit_engagement_id' => $engagement->id, 'department_id' => $this->department->id, 'severity' => 'CRITICAL', 'dts_stage' => 'Persetujuan', 'rekomendasi' => 'Perbaiki.']);
        Finding::create(['title' => 'Temuan B', 'spt_id' => $spt->id, 'audit_engagement_id' => $engagement->id, 'department_id' => $this->department->id, 'severity' => 'LOW', 'dts_stage' => 'DTS']);
        Finding::create(['title' => 'Temuan C', 'spt_id' => $spt->id, 'audit_engagement_id' => $engagement->id, 'department_id' => $this->department->id, 'severity' => 'LOW', 'dts_stage' => 'Ditolak']);
        $lhp = Lhp::create(['spt_id' => $spt->id, 'nomor_lhp' => 'LHP-777', 'tanggal_lhp' => '2026-12-01', 'judul_lhp' => 'LHP', 'status' => 'DRAFT']);
        $modules = $page($penyelia)->viewData('modules')->keyBy('code');
        $this->assertSame(['KKP', 'DTS'], $modules->where('attention', true)->keys()->all());
        $this->assertSame([[1, 2, 'disetujui Penyelia'], 'Meninjau 1 temuan.', true], [$modules['DTS']['meter'], $modules['DTS']['action'], $modules['DTS']['mine']]);
        $this->assertSame([['Extreme', 1, 'red'], ['Low', 1, 'green'], ['Ditolak', 1, 'slate']], $modules['DTS']['facts']);
        // Temuan belum menjadi rekomendasi sebelum Laporan bertanda tangan diunggah
        $this->assertSame('Belum ada rekomendasi', $modules['MTL']['headline']);
        $page($penyelia)->assertSee('2 belum tuntas')->assertSee('KKP-2026-777')->assertSee('LHP-777')
            ->assertSee(route('working-papers.show', $paper), false)->assertSee(route('lhps.show', $lhp), false);

        // Nama di luar SPT: jumlah tetap tampil, nomor dokumen, risiko, dan tautannya tidak
        $page($outsider)->assertSee('3 temuan')->assertSee('1 laporan')->assertDontSee('KKP-2026-777')->assertDontSee('LHP-777')->assertDontSee('Extreme')
            ->assertDontSee(route('working-papers.show', $paper), false)->assertDontSee(route('lhps.show', $lhp), false)->assertDontSee('Giliran Anda');

        // Rekomendasi: terbuka, overdue, dan Closed dihitung dari menu Recommendations
        foreach (['2026-01-31' => 'Open', '2030-01-31' => 'Closed'] as $target => $status) {
            Recommendation::create(['finding_id' => $approved->id, 'recommendation' => 'Perbaiki.', 'priority' => 'High', 'pic' => 'VP', 'target_date' => $target, 'status' => $status]);
        }
        $mtl = $row($outsider, 'Monitoring Tindak Lanjut');
        $this->assertSame(['1 rekomendasi terbuka', [1, 2, 'Closed'], true], [$mtl['headline'], $mtl['meter'], $mtl['late']]);

        // Desk Audit tidak memakai EXSUM: tahapnya dilewati
        $spt->update(['tipe_spt' => 'DA-002SPT']);
        $this->assertTrue($row($penyelia, 'Executive Summary')['skipped']);
        $page($penyelia)->assertSee('Dilewati')->assertSee('EXSUM hanya untuk audit PKPT.');
    }

    public function test_only_admin_edits_and_deletes_engagement(): void
    {
        $engagement = AuditEngagement::create($this->payload() + ['end_date' => '2027-02-01']);
        $user = User::factory()->create();
        $admin = $this->admin();

        $this->actingAs($user)->get(route('audit-engagements.show', $engagement))->assertOk()->assertDontSee(route('audit-engagements.edit', $engagement));
        $this->actingAs($user)->get(route('audit-engagements.edit', $engagement))->assertForbidden();
        $this->actingAs($user)->delete(route('audit-engagements.destroy', $engagement))->assertForbidden();

        $this->actingAs($admin)->get(route('audit-engagements.show', $engagement))->assertSee(route('audit-engagements.edit', $engagement));
        $this->actingAs($admin)->get(route('audit-engagements.edit', $engagement))
            ->assertOk()->assertSee('Edit Audit Engagement — AE-2026-001')->assertSee('Simpan Perubahan')
            ->assertDontSee('name="current_stage"', false)->assertSee('Ditentukan otomatis');
        // Tahap tidak dapat diubah lewat form (dikirim pun diabaikan)
        $this->actingAs($admin)->put(route('audit-engagements.update', $engagement), $this->payload([
            'title' => 'Flight Operations Safety & Compliance Audit', 'current_stage' => 'Audit Program', 'end_date' => '2027-03-01',
        ]))->assertRedirect(route('audit-engagements.show', $engagement));
        $engagement->refresh();
        $this->assertSame(['Flight Operations Safety & Compliance Audit', 'SPT', '2027-03-01', 'AE-2026-001'],
            [$engagement->title, $engagement->current_stage, $engagement->end_date->toDateString(), $engagement->engagement_code]);

        // Engagement yang sudah berisi temuan tidak dapat dihapus
        $finding = Finding::create(['title' => 'Temuan', 'audit_engagement_id' => $engagement->id, 'department_id' => $this->department->id, 'severity' => 'HIGH']);
        $this->actingAs($admin)->delete(route('audit-engagements.destroy', $engagement))->assertSessionHas('error');
        $this->assertModelExists($engagement);

        $finding->delete();
        $this->actingAs($admin)->delete(route('audit-engagements.destroy', $engagement))->assertRedirect(route('audit-engagements.index'));
        $this->assertModelMissing($engagement);
    }

    public function test_titles_with_ampersand_are_not_double_escaped(): void
    {
        $engagement = AuditEngagement::create($this->payload(['title' => 'Safety & Compliance Audit']) + ['end_date' => '2027-02-01']);
        $this->plan->update(['title' => 'Safety & Compliance Plan']);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('audit-engagements.show', $engagement))
            ->assertSee('Safety &amp; Compliance Audit', false)
            ->assertDontSee('&amp;amp;', false);
        $this->actingAs($user)->getJson(route('audit-plans.show', $this->plan->id))
            ->assertJsonPath('plan.title', 'Safety & Compliance Plan');
        $this->actingAs($user)->get(route('audit-plans.index'))
            ->assertSee('Safety &amp; Compliance Plan', false)
            ->assertDontSee('&amp;amp;', false);
    }

    public function test_demo_seeder_only_runs_on_empty_database(): void
    {
        $this->seed(AuditEngagementSeeder::class); // sudah ada Annual Audit -> tidak menambah apa pun
        $this->assertSame(0, AuditEngagement::count());

        AuditPlan::query()->forceDelete();
        Department::create(['name' => 'Maintenance', 'code' => 'MAINT']);
        Department::create(['name' => 'Ground Handling', 'code' => 'GND-HND']);
        $this->seed(AuditEngagementSeeder::class);

        $this->assertSame(['Closed', 'DTS', 'KKP'], AuditEngagement::orderBy('id')->pluck('current_stage')->all());
        $this->assertSame(
            ['AA-2026-001' => ['Completed', 100], 'AA-2026-002' => ['In Progress', 60], 'AA-2026-003' => ['In Progress', 40]],
            AuditPlan::orderBy('nomor_pkpt')->get()->mapWithKeys(fn (AuditPlan $plan) => [$plan->nomor_pkpt => [$plan->status, $plan->overall_progress]])->all()
        );
    }
}
