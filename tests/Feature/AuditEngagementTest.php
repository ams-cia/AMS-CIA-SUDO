<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkCalendar;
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

    public function test_stage_change_syncs_audit_plan_status_and_progress(): void
    {
        $engagement = AuditEngagement::create($this->payload() + ['end_date' => '2027-02-01']);
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('audit-engagements.stage', $engagement), ['current_stage' => 'Audit Program']);
        // Engagement berjalan → status Annual Audit In Progress; Progress Keseluruhan tetap dari penilaian tahapan
        $this->assertSame('In Progress', $this->plan->fresh()->status);
        $this->assertSame(0, $this->plan->fresh()->overall_progress);
        $this->assertSame(14, $engagement->fresh()->progress); // tahap 2 dari 7

        $this->actingAs($user)->patch(route('audit-engagements.stage', $engagement), ['current_stage' => 'Closed']);
        $this->assertSame(100, $engagement->fresh()->progress);
        $this->assertSame('In Progress', $this->plan->fresh()->status);

        // Completed saat penilaian seluruh tahapan 100%
        $this->plan->fresh()->applyAssessment(array_fill_keys(array_keys(AuditPlan::stages()), 100));
        $this->assertSame(['Completed', 100], [$this->plan->fresh()->status, $this->plan->fresh()->overall_progress]);

        $this->actingAs($user)->patch(route('audit-engagements.stage', $engagement), ['current_stage' => 'Unknown'])
            ->assertSessionHasErrors('current_stage');
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin())
            ->post(route('audit-engagements.store'), $this->payload(['title' => '', 'department_id' => '', 'lead_auditor_id' => '', 'current_stage' => 'X']))
            ->assertSessionHasErrors(['title', 'department_id', 'lead_auditor_id', 'current_stage']);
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
            ->assertSee('Lanjut ke tahap')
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
            ->assertOk()->assertSee('Edit Audit Engagement — AE-2026-001')->assertSee('Simpan Perubahan');
        $this->actingAs($admin)->put(route('audit-engagements.update', $engagement), $this->payload([
            'title' => 'Flight Operations Safety & Compliance Audit', 'current_stage' => 'Audit Program', 'end_date' => '2027-03-01',
        ]))->assertRedirect(route('audit-engagements.show', $engagement));
        $engagement->refresh();
        $this->assertSame(['Flight Operations Safety & Compliance Audit', 'Audit Program', '2027-03-01', 'AE-2026-001'],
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
