<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\RiskAssessment;
use App\Models\Spt;
use App\Models\User;
use App\Support\PendingApprovals;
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
        $this->finding('Temuan kritis terlambat', 'HIGH', 'DTS_ISSUED', '2026-09-02'); // 30 hari terlambat
        $this->finding('Temuan tinggi terlambat', 'HIGH', 'OVERDUE');
        $this->finding('Temuan selesai', 'HIGH', 'CLOSED', '2026-06-01');

        $kpi = fn ($response) => array_map(fn ($key) => $response->viewData($key), ['totalPlans', 'completedPlans', 'ongoingPlans', 'plannedPlans', 'completionRate', 'averageProgress']);

        // Default: semua tahun (di luar yang dibatalkan) dan grafik per tahun
        // Angka seluruh audit = Super Admin (user lain hanya audit di SPT-nya, lihat tes cakupan di bawah)
        $admin = $this->superAdmin();
        $all = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('year', null)
            ->assertSee('<option value="" selected>Semua Tahun</option>', false)
            ->assertSee('Annual Audit per Tahun')->assertDontSee('Annual Audit per Bulan');
        $this->assertSame([5, 2, 1, 2, 40, 28], $kpi($all)); // rata-rata (100 + 40 + 0 + 0 + 0) / 5
        $this->assertSame(
            ['by' => 'year', 'labels' => ['2025', '2026'], 'completed' => [1, 1], 'in_progress' => [0, 1], 'planned' => [0, 2]],
            $all->viewData('planChart')
        );

        // Tahun di luar pilihan dianggap semua tahun
        $this->assertNull($this->actingAs($admin)->get(route('dashboard', ['year' => 1990]))->viewData('year'));

        // Filter tahun lewat dropdown: Annual Audit 2026 di luar yang dibatalkan, grafik per bulan
        $response = $this->actingAs($admin)->get(route('dashboard', ['year' => 2026]))->assertOk()
            ->assertSee('<option value="2026" selected>2026</option>', false)
            ->assertSee('Annual Audit per Bulan &mdash; 2026', false);
        $this->assertSame([4, 1, 1, 2, 25, 35], $kpi($response));

        // User yang tidak ada di SPT mana pun: seluruh kartu nol
        $findingStats = fn ($response) => array_map(fn ($key) => $response->viewData($key), ['totalFindings', 'openFindings', 'highCriticalFindings', 'highCriticalOverdue', 'overdueFindings', 'closedFindings', 'closureRate']);
        $outsider = $this->actingAs($this->user)->get(route('dashboard', ['year' => 2026]));
        $this->assertSame([0, 0, 0, 0, 0, 0], $kpi($outsider));
        $this->assertSame([0, 0, 0, 0, 0, 0, 0], $findingStats($outsider));
        $this->assertSame(['Open' => 0, 'In Progress' => 0, 'Overdue' => 0, 'Closed' => 0], $outsider->viewData('statusChart'));
        $this->assertSame([0, 0], [$outsider->viewData('overdueList')->count(), $outsider->viewData('upcomingPlans')->count()]);

        // Super Admin: 4 total, 1 closed, 3 belum closed (2 di antaranya terlambat dan berisiko tinggi)
        $this->assertSame([4, 3, 2, 2, 2, 1, 25], $findingStats($response));
        $this->assertSame(['Extreme' => 0, 'High' => 3, 'Medium' => 1, 'Low' => 0], $response->viewData('severityChart'));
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
            ->assertSee('Lewat 1 bulan (30 hari)')
            ->assertSee('Audit AP-2026-003')
            ->assertSee(route('audit-plans.index', ['status' => 'Completed']), false)
            ->assertDontSee('Excessive User Privileges in Core System'); // data contoh lama

        // Pilihan tahun
        $previous = $this->actingAs($admin)->get(route('dashboard', ['year' => 2025]));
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

    public function test_dashboard_progress_and_pipeline_follow_engagements(): void
    {
        $spt = fn (string $no, AuditPlan $plan, string $status) => Spt::create([
            'nomor_surat' => $no, 'perihal' => $plan->title, 'tanggal_surat' => '2025-12-20', 'tanggal_mulai' => '2026-01-05', 'lokasi' => 'Tangerang',
            'department_id' => $this->finance->id, 'audit_plan_id' => $plan->id, 'penanggungjawab_id' => $this->user->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => $status,
        ]);
        $running = $this->plan('AA-2026-001', 'Planned', '2026-01-05');
        $reporting = $this->plan('AA-2026-002', 'Planned', '2026-02-01');
        $approvedOnly = $this->plan('AA-2026-003', 'Planned', '2026-03-01');
        $this->plan('AA-2026-004', 'Planned', '2026-12-01')->update(['penyelia_id' => $this->user->id]); // belum ada SPT: nama pada Annual Audit

        AuditEngagement::ensureForSpt($spt('ST-1', $running, 'APPROVED'));                     // tahap Audit Program
        AuditEngagement::ensureForSpt($spt('ST-2', $reporting, 'APPROVED'))->forceFill(['current_stage' => 'LHA'])->save();
        $spt('ST-3', $approvedOnly, 'APPROVED');                                                          // data lama: belum ada engagement

        // Annual Audit ikut engagement: tahun SPT 2025 tidak memindahkan engagement dari tahun Annual Audit 2026
        $response = $this->actingAs($this->user)->get(route('dashboard', ['year' => 2026]))->assertOk();
        $this->assertSame([4, 2, 2], [$response->viewData('totalPlans'), $response->viewData('ongoingPlans'), $response->viewData('plannedPlans')]);
        $this->assertSame([36, 18], [$response->viewData('ongoingProgress'), $response->viewData('averageProgress')]); // (14 + 57) / 2 ; / 4
        $this->assertSame(2, $response->viewData('pipeline')['total']);
        $response->assertSee('Rata-rata progress 36% (tahap engagement)');

        // Perintah pelengkap: SPT APPROVED tanpa engagement dibuatkan engagement → Annual Audit-nya In Progress
        $this->artisan('engagements:sync-spt', ['--dry-run' => true])->expectsOutputToContain('ST-3')->assertSuccessful();
        $this->assertSame(2, AuditEngagement::count());
        $this->artisan('engagements:sync-spt')->assertSuccessful();
        $this->assertSame(['In Progress', 3], [$approvedOnly->fresh()->status, AuditEngagement::count()]);
        $this->artisan('engagements:sync-spt')->expectsOutput('Seluruh SPT APPROVED sudah memiliki engagement.')->assertSuccessful();

        $response = $this->actingAs($this->user)->get(route('dashboard', ['year' => 2026]));
        $this->assertSame([3, 1, 3], [$response->viewData('ongoingPlans'), $response->viewData('plannedPlans'), $response->viewData('pipeline')['total']]);
    }

    public function test_pipeline_and_pending_approvals_widgets(): void
    {
        // Kosong: pipeline nol & tidak ada dokumen yang menunggu persetujuan
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertSee('Audit Pipeline')->assertSee('Menunggu Persetujuan Anda')
            ->assertSee('Tidak ada dokumen yang menunggu persetujuan Anda.');

        // Engagement per tahap alur (urut SPT → … → MTL → Closed)
        foreach (['Audit Program', 'Audit Program', 'DTS', 'Closed'] as $i => $stage) {
            $engagement = AuditEngagement::create([
                'title' => "Engagement {$i}", 'department_id' => $this->finance->id, 'start_date' => '2026-03-01', 'end_date' => '2026-06-30',
                'lead_auditor_id' => $this->user->id,
            ]);
            $engagement->forceFill(['current_stage' => $stage])->saveQuietly();
        }
        // SPT menunggu persetujuan user sebagai Penanggungjawab → muncul di "Menunggu Persetujuan Anda"
        Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-901/2026', 'perihal' => 'Uji', 'tanggal_surat' => '2026-03-01', 'lokasi' => 'Tangerang',
            'department_id' => $this->finance->id, 'penanggungjawab_id' => $this->user->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW', 'created_by' => $this->user->id,
        ]);
        PendingApprovals::flush();

        $response = $this->actingAs($this->user)->get(route('dashboard'))->assertOk();
        $pipeline = $response->viewData('pipeline');
        $this->assertSame(['SPT', 'AP', 'KKP', 'DTS', 'LHA', 'EXSUM', 'MTL', 'CLOSED'], array_column($pipeline['stages'], 'code'));
        // count = sudah mencapai tahap itu (corong); current = sedang berada di tahap itu
        $this->assertSame([4, 4, 2, 2, 1, 1, 1, 1], array_column($pipeline['stages'], 'count'));
        $this->assertSame([0, 2, 0, 1, 0, 0, 0, 1], array_column($pipeline['stages'], 'current'));
        $this->assertSame([4, 4, 2], [$pipeline['total'], $pipeline['max'], $pipeline['maxCurrent']]);
        $response->assertSee('sudah mencapai tiap tahap');
        $pending = $response->viewData('pendingList');
        $this->assertSame([1, 'Surat Perintah Tugas', route('spt.index')], [$pending['total'], $pending['items'][0]['menu'], $pending['items'][0]['url']]);
        $response->assertSee('1 menunggu persetujuan Anda')->assertDontSee('Tidak ada dokumen yang menunggu persetujuan Anda.');
    }

    public function test_every_card_only_counts_audits_naming_the_user_on_the_spt(): void
    {
        $member = User::factory()->create();
        $colleague = User::factory()->create();
        $audit = function (string $no, User $anggota, string $stage) {
            $plan = $this->plan("AA-2026-{$no}", 'In Progress', '2026-11-01');
            $spt = Spt::create([
                'nomor_surat' => "ST-{$no}", 'perihal' => $plan->title, 'tanggal_surat' => '2026-01-05', 'tanggal_mulai' => '2026-01-05', 'lokasi' => 'Tangerang',
                'department_id' => $this->finance->id, 'audit_plan_id' => $plan->id, 'penanggungjawab_id' => $this->user->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
            ]);
            $spt->anggotaTim()->attach($anggota);
            AuditEngagement::ensureForSpt($spt)->forceFill(['current_stage' => $stage])->saveQuietly();
        };
        $audit('001', $member, 'Audit Program');
        $audit('002', $member, 'Audit Program');
        $audit('003', $colleague, 'LHA'); // sudah punya KKP & DTS, tetapi bukan SPT $member

        $cards = function (User $user) {
            $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
            $pipeline = $response->viewData('pipeline');

            return [$pipeline['total'], array_column($pipeline['stages'], 'count'), $response->viewData('totalPlans'), $response->viewData('ongoingPlans'), $response->viewData('upcomingPlans')->count()];
        };
        $this->assertSame([2, [2, 2, 0, 0, 0, 0, 0, 0], 2, 2, 2], $cards($member));
        $this->assertSame([1, [1, 1, 1, 1, 1, 0, 0, 0], 1, 1, 1], $cards($colleague));
        $this->assertSame([3, [3, 3, 1, 1, 1, 0, 0, 0], 3, 3, 3], $cards($this->user)); // Penanggungjawab ketiga SPT
        $this->assertSame([3, [3, 3, 1, 1, 1, 0, 0, 0], 3, 3, 3], $cards($this->superAdmin()));
        $this->assertSame([0, [0, 0, 0, 0, 0, 0, 0, 0], 0, 0, 0], $cards(User::factory()->create()));

        $this->actingAs($member)->get(route('dashboard'))->assertSee('Anda terlibat di')->assertSee('di SPT Anda');
        $this->actingAs($this->superAdmin())->get(route('dashboard'))->assertSee('Internal Audit menyelesaikan')->assertDontSee('di SPT Anda');
    }
}
