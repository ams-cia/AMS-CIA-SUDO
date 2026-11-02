<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\RiskAssessment;
use App\Models\User;
use App\Support\AuditReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Department $finance;

    private Department $ops;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-25 09:00:00');

        $this->user = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $this->finance = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $this->ops = Department::create(['name' => 'Flight Operations', 'code' => 'OPS']);

        $plan = AuditPlan::create(['nomor_pkpt' => 'AP-2026-001', 'title' => 'Finance Audit', 'type' => 'PKPT', 'division_id' => $this->finance->id, 'status' => 'In Progress', 'fiscal_year' => 2026, 'overall_progress' => 40]);
        AuditPlan::create(['nomor_pkpt' => 'AP-2026-002', 'title' => 'Ops Audit', 'type' => 'Special Audit', 'division_id' => $this->ops->id, 'status' => 'Planned', 'fiscal_year' => 2026]);
        AuditPlan::create(['nomor_pkpt' => 'AP-2025-001', 'title' => 'Audit Lama', 'type' => 'PKPT', 'status' => 'Completed', 'fiscal_year' => 2025]);

        $engagement = AuditEngagement::create([
            'audit_plan_id' => $plan->id, 'title' => 'Finance Department Audit', 'department_id' => $this->finance->id,
            'lead_auditor_id' => $this->user->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'Audit Program',
        ]);
        $critical = Finding::create(['audit_engagement_id' => $engagement->id, 'title' => 'Duplikasi Pembayaran', 'department_id' => $this->finance->id,
            'severity' => 'CRITICAL', 'pic' => 'Controller - Finance', 'target_selesai' => '2026-09-01', 'rekomendasi' => 'Aktifkan kontrol.', 'status' => 'DTS_ISSUED']);
        Finding::create(['audit_engagement_id' => $engagement->id, 'title' => 'Varians Anggaran', 'department_id' => $this->finance->id,
            'severity' => 'LOW', 'target_selesai' => '2026-12-31', 'rekomendasi' => 'Eskalasi varians.', 'status' => 'DTS_ISSUED']);
        Recommendation::createFromFinding($critical);

        RiskAssessment::create(['title' => 'Fraud pembayaran', 'category' => 'Financial', 'division_code' => 'DAO', 'likelihood' => 5, 'impact' => 5, 'priority' => 'Critical']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_index_lists_all_report_cards_with_filters(): void
    {
        $this->actingAs($this->user)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Audit Reports')
            ->assertSee('Annual Audit Report')
            ->assertSee('Management Summary Report')
            ->assertSee('Last generated: belum pernah')
            ->assertSee('Laporan Audit (LHP)')
            ->assertSee(route('lhps.index'));

        // Menu Laporan Audit membuka Laporan Hasil Pemeriksaan (LHP)
        $this->actingAs($this->user)->get(route('lhps.index'))
            ->assertOk()->assertSee('Laporan Audit')->assertSee('LAPORAN HASIL PEMERIKSAAN (LHP)');
    }

    public function test_reports_are_built_from_module_data_and_respect_filters(): void
    {
        $plan = (new AuditReportBuilder(2026))->build('annual-plan');
        $this->assertSame(['AP-2026-001', 'AP-2026-002'], array_column($plan['sections'][0]['rows'], 0));
        $this->assertSame('AE-2026-001', $plan['sections'][0]['rows'][0][8]);

        $opsOnly = (new AuditReportBuilder(2026, $this->ops->id))->build('annual-plan');
        $this->assertSame(['AP-2026-002'], array_column($opsOnly['sections'][0]['rows'], 0));

        $highRisk = (new AuditReportBuilder(2026))->build('high-risk');
        $this->assertSame(['Duplikasi Pembayaran'], array_column($highRisk['sections'][0]['rows'], 1));

        $overdue = (new AuditReportBuilder(2026))->build('overdue');
        $this->assertCount(1, $overdue['sections'][0]['rows']);
        $this->assertSame(24, $overdue['sections'][0]['rows'][0][6]);
        $this->assertCount(1, $overdue['sections'][1]['rows']);

        $followUp = (new AuditReportBuilder(2026))->build('follow-up');
        $this->assertSame('Controller - Finance', $followUp['sections'][0]['rows'][0][6]);

        $risk = (new AuditReportBuilder(2026))->build('risk');
        $this->assertSame('Extreme', $risk['sections'][0]['rows'][0][7]); // skor 25 mengikuti master Risk Level

        $summary = (new AuditReportBuilder(2026))->build('summary');
        $this->assertSame(['Temuan Critical/High', 1], array_slice($summary['summary'][3], 0, 2));
    }

    public function test_view_pdf_and_excel_are_generated_and_logged(): void
    {
        $this->actingAs($this->user)->get(route('reports.show', ['report' => 'findings', 'year' => 2026]))
            ->assertOk()->assertSee('Daftar Temuan Sementara Report')->assertSee('Duplikasi Pembayaran')->assertSee('FND-2026-001');

        $pdf = $this->actingAs($this->user)->get(route('reports.pdf', ['report' => 'summary', 'year' => 2026]));
        $pdf->assertOk()->assertDownload('management-summary-report-2026.pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->actingAs($this->user)->get(route('reports.excel', ['report' => 'follow-up', 'year' => 2026]))
            ->assertOk()->assertDownload('follow-up-report-2026.xlsx');

        $this->assertSame(['excel', 'pdf', 'view'], DB::table('report_logs')->orderBy('format')->pluck('format')->all());
        $this->actingAs($this->user)->get(route('reports.index'))->assertSee('Last generated: 2026-09-25 09:00');
        $this->actingAs($this->user)->get(route('reports.show', 'unknown'))->assertNotFound();
    }
}
