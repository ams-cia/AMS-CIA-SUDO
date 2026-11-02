<?php

namespace Tests\Feature;

use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\RiskAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Department $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-02 09:00:00');
        $this->user = User::factory()->create();
        $this->finance = Department::where('code', 'JKTWAQG')->firstOrFail();
    }

    private function plan(string $code, string $status, string $start, int $year = 2026, int $progress = 0): AuditPlan
    {
        return AuditPlan::create([
            'nomor_pkpt' => $code, 'title' => "Audit {$code}", 'type' => 'PKPT', 'division_id' => $this->finance->id,
            'status' => $status, 'start_date' => $start, 'end_date' => $start, 'fiscal_year' => $year, 'overall_progress' => $progress,
        ]);
    }

    private function finding(string $title, string $severity, string $status, ?string $target = null): Finding
    {
        return Finding::create([
            'title' => $title, 'department_id' => $this->finance->id, 'severity' => $severity, 'status' => $status,
            'target_selesai' => $target, 'created_by' => $this->user->id,
        ]);
    }

    public function test_empty_dashboard_shows_zero_and_empty_states(): void
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('totalPlans', 0)
            ->assertViewHas('completionRate', 0)
            ->assertViewHas('openFindings', 0)
            ->assertViewHas('year', null)
            ->assertSee('Belum ada Annual Audit untuk semua tahun.')
            ->assertSee('Belum ada temuan.')
            ->assertSee('Tidak ada temuan yang melewati target.')
            ->assertSee('Tidak ada Annual Audit yang akan dimulai.');
    }

    public function test_numbers_come_from_audit_plans_and_findings(): void
    {
        $this->plan('AP-2026-001', 'Completed', '2026-01-15', progress: 100);
        $this->plan('AP-2026-002', 'In Progress', '2026-03-01', progress: 40);
        $this->plan('AP-2026-003', 'Planned', '2026-11-10');
        $this->plan('AP-2026-004', 'Draft', '2026-12-01');
        $this->plan('AP-2026-005', 'Cancelled', '2026-05-01');     // tidak dihitung
        $this->plan('AP-2025-001', 'Completed', '2025-02-01', 2025); // tahun lain

        $this->finding('Temuan terbuka', 'MEDIUM', 'DTS_ISSUED', '2026-12-31');
        $this->finding('Temuan kritis terlambat', 'CRITICAL', 'DTS_ISSUED', '2026-09-02'); // 30 hari terlambat
        $this->finding('Temuan tinggi terlambat', 'HIGH', 'OVERDUE');
        $this->finding('Temuan selesai', 'HIGH', 'CLOSED', '2026-06-01');

        $kpi = fn ($response) => array_map(fn ($key) => $response->viewData($key), ['totalPlans', 'completedPlans', 'ongoingPlans', 'plannedPlans', 'completionRate', 'averageProgress']);

        // Default: semua tahun (di luar yang dibatalkan) dan grafik per tahun
        $all = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertViewHas('year', null)
            ->assertSee('<option value="" selected>Semua Tahun</option>', false)
            ->assertSee('Annual Audit per Tahun')->assertDontSee('Annual Audit per Bulan');
        $this->assertSame([5, 2, 1, 2, 40, 28], $kpi($all)); // rata-rata (100 + 40 + 0 + 0 + 0) / 5
        $this->assertSame(
            ['by' => 'year', 'labels' => ['2025', '2026'], 'completed' => [1, 1], 'in_progress' => [0, 1], 'planned' => [0, 2]],
            $all->viewData('planChart')
        );

        // Tahun di luar pilihan dianggap semua tahun
        $this->assertNull($this->actingAs($this->user)->get(route('dashboard', ['year' => 1990]))->viewData('year'));

        // Filter tahun lewat dropdown: Annual Audit 2026 di luar yang dibatalkan, grafik per bulan
        $response = $this->actingAs($this->user)->get(route('dashboard', ['year' => 2026]))->assertOk()
            ->assertSee('<option value="2026" selected>2026</option>', false)
            ->assertSee('Annual Audit per Bulan &mdash; 2026', false);
        $this->assertSame([4, 1, 1, 2, 25, 35], $kpi($response));

        // Temuan: 4 total, 1 closed, 3 belum closed (2 di antaranya terlambat dan berisiko tinggi)
        $this->assertSame(
            [4, 3, 2, 2, 2, 1, 25],
            array_map(fn ($key) => $response->viewData($key), ['totalFindings', 'openFindings', 'highCriticalFindings', 'highCriticalOverdue', 'overdueFindings', 'closedFindings', 'closureRate'])
        );

        $this->assertSame(['Critical' => 1, 'High' => 2, 'Medium' => 1, 'Low' => 0], $response->viewData('severityChart'));
        $this->assertSame(['Open' => 1, 'In Progress' => 0, 'Overdue' => 2, 'Closed' => 1], $response->viewData('statusChart'));

        // Grafik bulanan: Januari 1 selesai, Maret 1 berjalan, November & Desember masing-masing 1 direncanakan
        $monthly = $response->viewData('planChart');
        $this->assertSame('month', $monthly['by']);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $monthly['completed']);
        $this->assertSame(1, $monthly['in_progress'][2]);
        $this->assertSame([1, 1], [$monthly['planned'][10], $monthly['planned'][11]]);
        $this->assertSame(0, array_sum($monthly['completed']) + array_sum($monthly['in_progress']) + array_sum($monthly['planned']) - 4);

        // Daftar bawah: temuan terlambat (yang paling lama lebih dulu) dan Annual Audit yang akan dimulai
        $this->assertSame(['Temuan kritis terlambat', 'Temuan tinggi terlambat'], $response->viewData('overdueList')->pluck('title')->all());
        $this->assertSame(['AP-2026-003', 'AP-2026-004'], $response->viewData('upcomingPlans')->pluck('nomor_pkpt')->all());

        $response
            ->assertSee('30 hari terlambat')
            ->assertSee('Audit AP-2026-003')
            ->assertSee(route('audit-plans.index', ['status' => 'Completed']), false)
            ->assertDontSee('Excessive User Privileges in Core System'); // data contoh lama

        // Pilihan tahun
        $previous = $this->actingAs($this->user)->get(route('dashboard', ['year' => 2025]));
        $this->assertSame([1, 100], [$previous->viewData('totalPlans'), $previous->viewData('completionRate')]);
    }

    public function test_risk_heatmap_follows_risk_assessment_access(): void
    {
        RiskAssessment::create(['year' => 2026, 'department_id' => $this->finance->id, 'process' => 'Proses', 'title' => 'Risiko', 'likelihood' => 4, 'impact' => 5]);
        RiskAssessment::create(['year' => 2025, 'department_id' => $this->finance->id, 'process' => 'Proses', 'title' => 'Risiko lama', 'likelihood' => 1, 'impact' => 1]);

        // User tidak terikat role: setiap user login dapat melihat heatmap Risk Assessment (default semua tahun)
        $risk = $this->actingAs($this->user)->get(route('dashboard'))->assertSee('Risk Heatmap Semua Tahun')->viewData('risk');
        $this->assertSame([2, 1, 1], [$risk['total'], $risk['cells'][4][5] ?? 0, $risk['cells'][1][1] ?? 0]);

        // Filter tahun ikut membatasi heatmap
        AuditPlan::create(['nomor_pkpt' => 'AA-2026-001', 'title' => 'Audit', 'type' => 'PKPT', 'division_id' => $this->finance->id, 'status' => 'Planned', 'fiscal_year' => 2026]);
        $risk = $this->actingAs($this->user)->get(route('dashboard', ['year' => 2026]))->assertSee('Risk Heatmap 2026')->viewData('risk');
        $this->assertSame([1, 1, 0], [$risk['total'], $risk['cells'][4][5] ?? 0, $risk['cells'][1][1] ?? 0]);
    }
}
