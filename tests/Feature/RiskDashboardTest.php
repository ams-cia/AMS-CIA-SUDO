<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\User;
use Database\Seeders\RiskAssessmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RiskDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Department $operations;

    private Department $it;

    private Department $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Department::where('code', 'JKTOFQG')->firstOrFail();
        $this->it = Department::where('code', 'JKTIXQG')->firstOrFail();
        $this->finance = Department::where('code', 'JKTWAQG')->firstOrFail();

        // Operasional: 3 risiko, total 45 (20 + 16 + 9)   → rata-rata 15
        // IT:          1 risiko, total 25                 → rata-rata 25
        // Finance:     2 risiko, total 6 (4 + 2)          → rata-rata 3
        $this->risk($this->operations, 4, 5, ['title' => 'Keterlambatan penerbangan', 'category' => 'Operational Risk', 'status' => 'In Progress']);
        $this->risk($this->operations, 4, 4, ['title' => 'Kerusakan mesin']);
        $this->risk($this->operations, 3, 3, ['title' => 'Keterlambatan material', 'year' => 2025]);
        $this->risk($this->it, 5, 5, ['title' => 'Ransomware', 'category' => 'IT Risk']);
        $this->risk($this->finance, 2, 2, ['title' => 'Salah saji', 'status' => 'Closed']);
        $this->risk($this->finance, 1, 2, ['title' => 'Selisih kas']);
    }

    private function risk(Department $department, int $likelihood, int $impact, array $attributes = []): RiskAssessment
    {
        return RiskAssessment::create($attributes + [
            'year' => 2026,
            'department_id' => $department->id,
            'process' => 'Proses '.fake()->unique()->numerify('###'),
            'likelihood' => $likelihood,
            'impact' => $impact,
        ]);
    }

    private function userWithRole(string $role, ?Department $department = null): User
    {
        Role::findOrCreate($role);
        $user = User::factory()->create(['department_id' => $department?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_dashboard_shows_kpi_and_division_ranking(): void
    {
        $response = $this->actingAs($this->userWithRole('Executive'))->get(route('risk-assessments.dashboard'))->assertOk();

        $this->assertSame(6, $response->viewData('total'));
        $this->assertSame(['Extreme' => 2, 'High' => 1, 'Medium' => 1, 'Low' => 2], $response->viewData('levelCounts'));

        // Divisi dengan total skor tertinggi di posisi atas
        $ranking = $response->viewData('ranking');
        $this->assertSame(['Flight Operation Group', 'Information Technology Group', 'Accounting Group'], array_column($ranking, 'name'));
        $this->assertSame([1, 2, 3], array_column($ranking, 'rank'));
        $this->assertSame(45, $response->viewData('rankMax'));

        // Seluruh indikator tersedia per divisi
        $this->assertSame(
            ['rank' => 1, 'key' => (string) $this->operations->id, 'name' => 'Flight Operation Group', 'code' => 'JKTOFQG',
                'count' => 3, 'total_score' => 45, 'average' => 15.0, 'levels' => ['Extreme' => 1, 'High' => 1, 'Medium' => 1, 'Low' => 0]],
            $ranking[0]
        );
        $this->assertSame([2, 6, 3.0], [$ranking[2]['count'], $ranking[2]['total_score'], $ranking[2]['average']]);

        $response
            ->assertSee('Total Risk')
            ->assertSee('Ranking Risk per Group Divisi')
            ->assertSee('Ranking Group Divisi')
            ->assertSee('Risk Heatmap — 5×5 Matrix')
            ->assertSeeInOrder(['Flight Operation Group', 'Information Technology Group', 'Accounting Group'])
            ->assertSee(route('risk-assessments.dashboard.division', $this->operations->id), false);

        $this->assertSame(1, $response->viewData('heatmap')[4][5]);
        $this->assertSame(1, $response->viewData('heatmap')[5][5]);
    }

    public function test_ranking_indicator_can_be_changed(): void
    {
        $user = $this->userWithRole('Executive');

        $byAverage = $this->actingAs($user)->get(route('risk-assessments.dashboard', ['rank_by' => 'average']))->viewData('ranking');
        $this->assertSame(['Information Technology Group', 'Flight Operation Group', 'Accounting Group'], array_column($byAverage, 'name'));

        $byCount = $this->actingAs($user)->get(route('risk-assessments.dashboard', ['rank_by' => 'count']))->viewData('ranking');
        $this->assertSame(['Flight Operation Group', 'Accounting Group', 'Information Technology Group'], array_column($byCount, 'name'));

        // Nilai tidak dikenal kembali ke Total Risk Score
        $this->assertSame('total_score', $this->actingAs($user)->get(route('risk-assessments.dashboard', ['rank_by' => 'acak']))->viewData('rankBy'));
    }

    public function test_filters_adjust_kpi_and_ranking(): void
    {
        $user = $this->userWithRole('Executive');
        $view = fn (array $query) => $this->actingAs($user)->get(route('risk-assessments.dashboard', $query))->assertOk();

        // Tahun 2026 + Divisi Operasional
        $filtered = $view(['year' => 2026, 'department' => $this->operations->id]);
        $this->assertSame(2, $filtered->viewData('total'));
        $this->assertSame(['Extreme' => 1, 'High' => 1, 'Medium' => 0, 'Low' => 0], $filtered->viewData('levelCounts'));
        $this->assertSame([36], array_column($filtered->viewData('ranking'), 'total_score'));

        $this->assertSame(1, $view(['year' => 2025])->viewData('total'));
        $this->assertSame(2, $view(['level' => 'Extreme'])->viewData('total'));
        $this->assertSame(1, $view(['category' => 'IT Risk'])->viewData('total'));
        $this->assertSame(1, $view(['status' => 'Closed'])->viewData('total'));
        $this->assertSame(['Flight Operation Group'], array_column($view(['status' => 'In Progress'])->viewData('ranking'), 'name'));

        $view(['year' => 2020])->assertSee('Tidak ada risiko yang cocok dengan filter.');
    }

    public function test_drill_down_lists_division_risks_from_highest_score(): void
    {
        $user = $this->userWithRole('Executive');

        $response = $this->actingAs($user)->get(route('risk-assessments.dashboard.division', $this->operations->id))->assertOk();

        $this->assertSame([3, 45, 15.0], [$response->viewData('total'), $response->viewData('totalScore'), $response->viewData('average')]);
        $this->assertSame([20, 16, 9], $response->viewData('risks')->pluck('risk_score')->all());
        $response
            ->assertSee('Flight Operation Group')
            ->assertSeeInOrder(['Keterlambatan penerbangan', 'Kerusakan mesin', 'Keterlambatan material'])
            ->assertDontSee('Ransomware');

        // Filter dashboard ikut terbawa
        $filtered = $this->actingAs($user)->get(route('risk-assessments.dashboard.division', ['division' => $this->operations->id, 'year' => 2026, 'level' => 'Extreme']));
        $this->assertSame(['Keterlambatan penerbangan'], $filtered->viewData('risks')->pluck('title')->all());

        $this->actingAs($user)->get(route('risk-assessments.dashboard.division', 'abc'))->assertNotFound();
        $this->actingAs($user)->get(route('risk-assessments.dashboard.division', 999999))->assertNotFound();
    }

    public function test_every_user_dashboard_covers_all_divisions(): void
    {
        // User tidak terikat role: dashboard tidak dibatasi divisi user
        $user = User::factory()->create(['department_id' => $this->finance->id]);

        $response = $this->actingAs($user)->get(route('risk-assessments.dashboard'))->assertOk();
        $this->assertContains('Flight Operation Group', array_column($response->viewData('ranking'), 'name'));
        $this->actingAs($user)->get(route('risk-assessments.dashboard.division', $this->operations->id))->assertOk();
    }

    public function test_sample_register_heatmap_and_levels(): void
    {
        RiskAssessment::query()->forceDelete();
        $this->seed(RiskAssessmentSeeder::class);

        $response = $this->actingAs($this->userWithRole('Admin'))->get(route('risk-assessments.dashboard'))->assertOk();

        $this->assertSame(20, $response->viewData('total'));
        $this->assertSame(['Extreme' => 1, 'High' => 16, 'Medium' => 3, 'Low' => 0], $response->viewData('levelCounts'));
        $this->assertSame(7, $response->viewData('heatmap')[2][5]);
        $this->assertSame(6, $response->viewData('heatmap')[3][4]);

        // Setiap risiko contoh memiliki divisi pemilik
        $this->assertSame(0, RiskAssessment::whereNull('department_id')->count());
        $this->assertSame('Information Technology Group', $response->viewData('ranking')[0]['name']);
    }
}
