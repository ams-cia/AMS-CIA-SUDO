<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditLog;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $dian;

    private Department $finance;

    private Department $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->dian = User::factory()->create(['first_name' => 'Dian', 'last_name' => 'Permatasari']);
        $this->finance = Department::where('code', 'JKTWAQG')->firstOrFail(); // Accounting Group
        $this->it = Department::where('code', 'JKTIXQG')->firstOrFail();      // Information Technology Group
    }

    private function plan(array $attributes = []): AuditPlan
    {
        static $number = 0;
        $number++;

        return AuditPlan::create($attributes + [
            'nomor_pkpt' => sprintf('AP-2026-%03d', $number),
            'title' => "Annual Audit {$number}",
            'type' => 'PKPT',
            'division_id' => $this->finance->id,
            'risk_level' => 'MEDIUM',
            'auditor_id' => $this->user->id,
            'start_date' => '2026-01-15',
            'end_date' => '2026-02-15',
            'status' => 'Planned',
            'fiscal_year' => 2026,
        ]);
    }

    /** @return array<int, string> judul pada halaman daftar */
    private function titles(array $query = []): array
    {
        return $this->actingAs($this->user)->get(route('audit-plans.index', $query))->assertOk()
            ->viewData('auditPlans')->pluck('title')->all();
    }

    public function test_database_uses_division_id(): void
    {
        $this->assertTrue(Schema::hasColumn('audit_plans', 'division_id'));
        $this->assertFalse(Schema::hasColumn('audit_plans', 'department_id'));
        $this->assertTrue(Schema::hasColumns('audit_plans', ['objective', 'remarks', 'actual_start_date', 'actual_end_date']));

        $plan = $this->plan();
        $this->assertSame('Accounting Group', $plan->division->name);
        $this->assertSame(1, $this->finance->auditPlans()->count());
    }

    public function test_search_covers_multiple_fields_case_insensitively(): void
    {
        $this->plan(['nomor_pkpt' => 'AP-2026-101', 'title' => 'Treasury Review', 'division_id' => $this->finance->id, 'type' => 'Special Audit',
            'auditor_id' => $this->dian->id, 'status' => 'Completed', 'risk_level' => 'CRITICAL', 'scope_description' => 'Rekonsiliasi bank dan kas kecil']);
        $this->plan(['nomor_pkpt' => 'AP-2026-102', 'title' => 'Network Security Audit', 'division_id' => $this->it->id, 'type' => 'Desk Audit',
            'status' => 'In Progress', 'risk_level' => 'LOW', 'objective' => 'Menilai pengendalian firewall']);

        $this->assertSame(['Treasury Review'], $this->titles(['search' => 'ap-2026-101']));            // Audit ID
        $this->assertSame(['Network Security Audit'], $this->titles(['search' => 'SECURITY']));          // Audit Title, sebagian kata
        $this->assertSame(['Treasury Review'], $this->titles(['search' => 'accounting']));               // Divisi
        $this->assertSame(['Network Security Audit'], $this->titles(['search' => 'jktixqg']));           // kode Divisi
        $this->assertSame(['Network Security Audit'], $this->titles(['search' => 'desk']));              // Audit Type
        $this->assertSame(['Treasury Review'], $this->titles(['search' => 'dian permata']));             // Lead Auditor
        $this->assertSame(['Network Security Audit'], $this->titles(['search' => 'progress']));          // Status
        $this->assertSame(['Treasury Review'], $this->titles(['search' => 'critical']));                 // Priority
        $this->assertSame(['Treasury Review'], $this->titles(['search' => 'kas kecil']));                // Audit Area (scope)
        $this->assertSame(['Network Security Audit'], $this->titles(['search' => 'firewall']));          // Audit Area (objective)
        $this->assertSame([], $this->titles(['search' => 'tidak-ada-yang-cocok']));

        $this->actingAs($this->user)->get(route('audit-plans.index', ['search' => 'tidak-ada-yang-cocok']))
            ->assertSee('Annual Audit tidak ditemukan untuk pencarian atau filter ini.');
    }

    public function test_division_filter_comes_from_master_and_combines_with_search_and_status(): void
    {
        $this->plan(['title' => 'Finance Audit Q1', 'division_id' => $this->finance->id]);
        $this->plan(['title' => 'Finance Closing Review', 'division_id' => $this->finance->id, 'status' => 'Completed']);
        $this->plan(['title' => 'IT Audit Q1', 'division_id' => $this->it->id]);

        $response = $this->actingAs($this->user)->get(route('audit-plans.index'))->assertOk();

        // Pilihan Divisi berasal dari master, bukan daftar tetap di tampilan
        $this->assertSame(Department::ordered()->pluck('name')->all(), $response->viewData('divisions')->pluck('name')->all());
        $response->assertSee('Semua Group Divisi')->assertSee('Search Annual Audit...', false)->assertSee('Reset')
            ->assertSee('<th class="py-3 px-4">Group Divisi</th>', false)
            ->assertDontSee('DEPARTMENT');

        $newDivision = Department::create(['name' => 'Divisi Baru', 'code' => 'DVBARU', 'sort_order' => 1]);
        $this->actingAs($this->user)->get(route('audit-plans.index'))->assertSee('Divisi Baru');

        $this->assertSame(['Finance Audit Q1', 'Finance Closing Review'], $this->titles(['division' => $this->finance->id]));
        $this->assertSame(['IT Audit Q1'], $this->titles(['division' => $this->it->id]));
        $this->assertSame([], $this->titles(['division' => $newDivision->id]));

        // Search + Filter Divisi + tab Status bersamaan
        $this->assertSame(['Finance Audit Q1', 'IT Audit Q1'], $this->titles(['search' => 'audit']));
        $this->assertSame(['Finance Audit Q1'], $this->titles(['search' => 'Audit', 'division' => $this->finance->id]));
        $this->assertSame(['Finance Closing Review'], $this->titles(['division' => $this->finance->id, 'status' => 'Completed']));
        $this->assertSame([], $this->titles(['search' => 'audit', 'division' => $this->finance->id, 'status' => 'Completed']));

        // Tab status membawa search & divisi yang aktif
        $this->actingAs($this->user)->get(route('audit-plans.index', ['search' => 'audit', 'division' => $this->finance->id]))
            ->assertSee(e(route('audit-plans.index', ['search' => 'audit', 'division' => $this->finance->id, 'year' => 'all', 'status' => 'Completed'])), false);
    }

    public function test_year_filter_defaults_to_all_years_latest_first(): void
    {
        $this->plan(['title' => 'Audit 2017', 'nomor_pkpt' => 'AA-2017-001', 'fiscal_year' => 2017, 'status' => 'Completed']);
        $this->plan(['title' => 'Audit 2023 A', 'nomor_pkpt' => 'AA-2023-001', 'fiscal_year' => 2023]);
        $this->plan(['title' => 'Audit 2023 B', 'nomor_pkpt' => 'AA-2023-002', 'fiscal_year' => 2023, 'status' => 'In Progress']);
        $latest = $this->plan(['title' => 'Audit 2025', 'nomor_pkpt' => 'AA-2025-001', 'fiscal_year' => 2025]);

        // Dibuka pertama kali: Semua Tahun, tahun terbaru di atas, halaman 1
        $response = $this->actingAs($this->user)->get(route('audit-plans.index'))->assertOk()->assertViewHas('year', null);
        $this->assertSame(['Audit 2025', 'Audit 2023 A', 'Audit 2023 B', 'Audit 2017'], $response->viewData('auditPlans')->pluck('title')->all());
        $this->assertSame(1, $response->viewData('auditPlans')->currentPage());
        $this->assertSame([4, 1, 1, 2], array_map(fn ($key) => $response->viewData($key), ['totalPlans', 'inProgressCount', 'completedCount', 'plannedCount']));
        $response->assertSee('aria-label="Filter Tahun"', false)
            ->assertSeeInOrder(['>Semua Tahun</option>', 'Tahun 2025', 'Tahun 2023', 'Tahun 2017'], false)
            ->assertSee('<option value="all" selected>Semua Tahun</option>', false);

        // Pilih tahun terbaru secara eksplisit
        $this->assertSame(['Audit 2025'], $this->titles(['year' => 2025]));

        // Filter per tahun; kartu ringkasan ikut tahun yang dipilih
        $year2023 = $this->actingAs($this->user)->get(route('audit-plans.index', ['year' => 2023]))->assertOk();
        $this->assertSame(['Audit 2023 A', 'Audit 2023 B'], $year2023->viewData('auditPlans')->pluck('title')->all());
        $this->assertSame([2, 1, 0, 1], array_map(fn ($key) => $year2023->viewData($key), ['totalPlans', 'inProgressCount', 'completedCount', 'plannedCount']));
        // Tab status tetap di tahun yang dipilih
        $year2023->assertSee(e(route('audit-plans.index', ['year' => 2023, 'status' => 'In Progress'])), false);
        $this->assertSame(['Audit 2023 B'], $this->titles(['year' => 2023, 'status' => 'In Progress']));

        // Semua Tahun: tahun terbaru di atas
        $this->assertSame(['Audit 2025', 'Audit 2023 A', 'Audit 2023 B', 'Audit 2017'], $this->titles(['year' => 'all']));
        $this->assertSame(4, $this->actingAs($this->user)->get(route('audit-plans.index', ['year' => 'all']))->viewData('totalPlans'));

        // Tahun tanpa data / tidak valid kembali ke Semua Tahun
        $this->assertSame(['Audit 2025', 'Audit 2023 A', 'Audit 2023 B', 'Audit 2017'], $this->titles(['year' => 2019]));
        $this->assertSame(['Audit 2025', 'Audit 2023 A', 'Audit 2023 B', 'Audit 2017'], $this->titles(['year' => 'abc']));

        // Tautan langsung ke Annual Audit tahun lama membuka daftar tahun tersebut
        $old = AuditPlan::where('nomor_pkpt', 'AA-2017-001')->firstOrFail();
        $this->actingAs($this->user)->get(route('audit-plans.index', ['detail' => $old->id]))->assertViewHas('year', 2017)->assertViewHas('openDetailId', $old->id);
        $this->actingAs($this->user)->get(route('audit-plans.index', ['detail' => $latest->id]))->assertViewHas('year', 2025);
    }

    public function test_search_and_filter_work_across_pages(): void
    {
        foreach (range(1, 12) as $i) {
            $this->plan(['title' => "Finance Plan {$i}", 'division_id' => $this->finance->id]);
        }
        $this->plan(['title' => 'Target Di Halaman Lain', 'division_id' => $this->it->id, 'nomor_pkpt' => 'AP-2026-999']);

        $first = $this->actingAs($this->user)->get(route('audit-plans.index'))->viewData('auditPlans');
        $this->assertSame(13, $first->total());
        $this->assertCount(10, $first->items());
        $this->assertNotContains('Target Di Halaman Lain', $first->pluck('title')->all());

        // Data di halaman 2 tetap ditemukan oleh pencarian (dicari di backend, bukan di halaman yang tampil)
        $this->assertSame(['Target Di Halaman Lain'], $this->titles(['search' => 'halaman lain']));

        $second = $this->actingAs($this->user)->get(route('audit-plans.index', ['division' => $this->finance->id, 'search' => 'finance', 'page' => 2]));
        $this->assertCount(2, $second->viewData('auditPlans')->items());
        $second->assertSee('division='.$this->finance->id, false)->assertSee('search=finance', false);
    }

    public function test_view_returns_full_detail_for_side_panel(): void
    {
        $plan = $this->plan([
            'nomor_pkpt' => 'AP-2026-001', 'title' => 'Finance Department Audit Q1 2026', 'type' => 'Financial', 'status' => 'Completed',
            'risk_level' => 'HIGH', 'auditor_id' => $this->dian->id,
            'actual_start_date' => '2026-01-16', 'actual_end_date' => '2026-02-14',
            'objective' => 'Review financial reporting accuracy and internal controls.',
            'scope_description' => 'Financial statements, AP/AR processes, treasury operations.',
            'remarks' => 'Completed on schedule.',
        ]);
        $plan->applyAssessment(array_fill_keys(array_keys(AuditPlan::stages()), 100));

        $this->actingAs($this->user)->getJson(route('audit-plans.show', $plan))
            ->assertOk()
            ->assertJsonPath('plan.audit_id', 'AP-2026-001')
            ->assertJsonPath('plan.title', 'Finance Department Audit Q1 2026')
            ->assertJsonPath('plan.status', 'Completed')
            ->assertJsonPath('plan.priority_label', 'High')
            ->assertJsonPath('plan.overall_progress', 100)
            ->assertJsonPath('plan.current_stage', 'Selesai')
            ->assertJsonPath('plan.division.name', 'Accounting Group')
            ->assertJsonPath('plan.type', 'Financial')
            ->assertJsonPath('plan.lead_auditor', 'Dian Permatasari')
            ->assertJsonPath('plan.planned_start.value', '2026-01-15')
            ->assertJsonPath('plan.planned_start.label', '15 Jan 2026')
            ->assertJsonPath('plan.planned_end.value', '2026-02-15')
            ->assertJsonPath('plan.actual_start.value', '2026-01-16')
            ->assertJsonPath('plan.actual_end.value', '2026-02-14')
            ->assertJsonPath('plan.objective', 'Review financial reporting accuracy and internal controls.')
            ->assertJsonPath('plan.scope', 'Financial statements, AP/AR processes, treasury operations.')
            ->assertJsonPath('plan.remarks', 'Completed on schedule.')
            ->assertJsonPath('plan.urls.engagement', null)
            ->assertJsonPath('plan.urls.update', route('audit-plans.update', $plan));

        // Data kosong dikirim sebagai null (panel menampilkan "No remarks.", bukan undefined/null)
        $empty = $this->plan(['division_id' => null, 'auditor_id' => null, 'start_date' => null, 'end_date' => null]);
        $this->actingAs($this->user)->getJson(route('audit-plans.show', $empty))
            ->assertOk()
            ->assertJsonPath('plan.division', null)
            ->assertJsonPath('plan.lead_auditor', null)
            ->assertJsonPath('plan.planned_start', null)
            ->assertJsonPath('plan.actual_end', null)
            ->assertJsonPath('plan.objective', null)
            ->assertJsonPath('plan.remarks', null)
            ->assertJsonPath('plan.overall_progress', 0);

        $this->actingAs($this->user)->getJson(route('audit-plans.show', 999999))->assertNotFound();
    }

    public function test_view_opens_side_panel_instead_of_a_new_page(): void
    {
        $plan = $this->plan(['title' => 'Finance Audit']);

        $this->actingAs($this->user)->get(route('audit-plans.index'))
            ->assertOk()
            ->assertSee('Annual Audit')->assertDontSee('Annual Audit Plan')->assertDontSee('>Audit Plan<', false)
            ->assertSee('aria-label="Audit Detail"', false)
            ->assertSee('Loading Audit Detail...')
            ->assertSee('Unable to load audit details.')
            ->assertSee('Try Again')
            ->assertSee('View Engagement')
            ->assertSee('Tidak ada catatan.')
            // Panel View sama untuk Annual Audit lama & baru: tanpa Lead Auditor, tanggal rencana, tujuan, ruang lingkup
            ->assertDontSee("'Lead Auditor'", false)->assertDontSee('Planned Start')->assertDontSee('Tujuan Audit')->assertDontSee("'Ruang Lingkup'", false)
            ->assertSee('@click="show('.$plan->id.')"', false)
            // Tambah, ubah, hapus hanya untuk Administrator
            ->assertDontSee('New Annual Audit')
            ->assertDontSee('Hapus Annual Audit')
            // Tombol View tidak lagi berupa tautan ke halaman detail
            ->assertDontSee('href="'.route('audit-plans.show', $plan).'"', false);

        // Tautan lama ke halaman detail membuka daftar dengan panel terbuka
        $this->actingAs($this->user)->get(route('audit-plans.show', $plan))
            ->assertRedirect(route('audit-plans.index', ['detail' => $plan->id]));
        $this->actingAs($this->user)->get(route('audit-plans.edit', $plan))->assertForbidden();
        $this->assertFalse($this->actingAs($this->user)->get(route('audit-plans.index', ['detail' => $plan->id, 'edit' => 1]))->viewData('openInEditMode'));
        // Tombol Edit Plan di side panel mengikuti plan.can_edit
        $this->actingAs($this->user)->getJson(route('audit-plans.show', $plan))->assertJsonPath('plan.can_edit', false);
        $this->actingAs($this->admin())->getJson(route('audit-plans.show', $plan))->assertJsonPath('plan.can_edit', true);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('audit-plans.index'))
            ->assertSee('New Annual Audit')->assertSee('Edit Plan')->assertSee('Hapus Annual Audit');
        $this->actingAs($admin)->get(route('audit-plans.edit', $plan))
            ->assertRedirect(route('audit-plans.index', ['detail' => $plan->id, 'edit' => 1]));

        $response = $this->actingAs($admin)->get(route('audit-plans.index', ['detail' => $plan->id, 'edit' => 1]))->assertOk();
        $this->assertSame($plan->id, $response->viewData('openDetailId'));
        $this->assertTrue($response->viewData('openInEditMode'));
    }

    public function test_only_admin_deletes_audit_plan_that_is_not_used(): void
    {
        $plan = $this->plan(['title' => 'Rencana Dihapus']);
        $used = $this->plan(['title' => 'Rencana Dipakai']);
        Spt::create([
            'nomor_surat' => 'ST-001', 'perihal' => 'Audit', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang', 'department_id' => $this->finance->id,
            'audit_plan_id' => $used->id, 'penanggungjawab_id' => $this->user->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);

        $this->actingAs($this->user)->delete(route('audit-plans.destroy', $plan))->assertForbidden();
        $this->assertNotSoftDeleted($plan);

        $admin = $this->admin();
        $this->actingAs($admin)->getJson(route('audit-plans.show', $plan))->assertJsonPath('plan.urls.destroy', route('audit-plans.destroy', $plan));

        $this->actingAs($admin)->delete(route('audit-plans.destroy', $used))
            ->assertRedirect(route('audit-plans.index', ['year' => $used->fiscal_year]))->assertSessionHas('error', 'Annual Audit '.$used->nomor_pkpt.' masih dipakai (SPT 1) sehingga tidak dapat dihapus.');
        $this->assertNotSoftDeleted($used);

        $this->actingAs($admin)->delete(route('audit-plans.destroy', $plan))->assertRedirect(route('audit-plans.index', ['year' => $plan->fiscal_year]))->assertSessionHas('status');
        $this->assertSoftDeleted($plan);
        $this->assertSame(1, AuditLog::where('action', 'audit_plan.deleted')->count());
    }

    public function test_edit_plan_from_side_panel(): void
    {
        $plan = $this->plan(['title' => 'Finance Audit', 'type' => 'Financial']); // tipe lama tetap boleh dipertahankan

        $payload = [
            'title' => 'Finance Audit (Revisi)', 'type' => 'Financial', 'division_id' => $this->it->id, 'risk_level' => 'CRITICAL',
            'auditor_id' => $this->dian->id, 'status' => 'In Progress', 'start_date' => '2026-03-01', 'end_date' => '2026-04-15',
            'actual_start_date' => '2026-03-02', 'actual_end_date' => null, 'progress' => 50, 'overall_progress' => 50,
            'objective' => 'Tujuan baru', 'scope_description' => 'Lingkup baru', 'remarks' => 'Catatan baru',
        ];

        $this->actingAs($this->user)->putJson(route('audit-plans.update', $plan), $payload)->assertForbidden();
        $this->user = $this->admin();

        $response = $this->actingAs($this->user)->putJson(route('audit-plans.update', $plan), $payload)
            ->assertOk()
            ->assertJsonPath('plan.title', 'Finance Audit (Revisi)')
            ->assertJsonPath('plan.division.name', 'Information Technology Group')
            ->assertJsonPath('plan.priority_label', 'Critical')
            ->assertJsonPath('plan.overall_progress', 0) // tidak bisa diisi manual
            ->assertJsonPath('plan.actual_start.value', '2026-03-02')
            ->assertJsonPath('plan.remarks', 'Catatan baru');

        // Baris daftar dikirim ulang agar tabel diperbarui tanpa reload
        $this->assertStringContainsString('data-plan-row="'.$plan->id.'"', $response->json('row'));
        $this->assertStringContainsString('Finance Audit (Revisi)', $response->json('row'));
        $this->assertStringContainsString('Information Technology Group', $response->json('row'));

        $plan->refresh();
        $this->assertSame([$this->it->id, 'CRITICAL', 'In Progress', 0, 'Catatan baru'], [$plan->division_id, $plan->risk_level, $plan->status, $plan->overall_progress, $plan->remarks]);
        // Tanggal rencana, Lead Auditor, Tujuan, dan Ruang Lingkup tidak lagi diubah lewat form Annual Audit
        $this->assertNotSame('Tujuan baru', $plan->objective);
        $this->assertNotSame('Lingkup baru', $plan->scope_description);
        $this->assertNotSame('2026-03-01', $plan->start_date?->toDateString());
        $this->assertNotSame($this->dian->id, $plan->auditor_id);

        // Validasi: Divisi wajib dari master, tanggal & pilihan harus sah
        $this->actingAs($this->user)->putJson(route('audit-plans.update', $plan), ['division_id' => 999999,
            'status' => 'Selesai', 'type' => 'Operational', 'actual_end_date' => '2026-01-01'] + $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['division_id', 'status', 'type', 'actual_end_date']);
        $this->actingAs($this->user)->putJson(route('audit-plans.update', $plan), ['division_id' => '', 'title' => ''] + $payload)
            ->assertJsonValidationErrors(['division_id', 'title']);

        $this->assertSame('Finance Audit (Revisi)', $plan->fresh()->title);
    }

    public function test_overall_progress_is_weight_times_assessment(): void
    {
        // Bobot sesuai ketentuan, total 100
        $this->assertSame(
            ['Surat Perintah Tugas' => 10, 'Audit Program' => 20, 'Kertas Kerja Pemeriksaan' => 20, 'Daftar Temuan Sementara' => 25,
                'Laporan Hasil Pemeriksaan' => 15, 'Executive Summary' => 5, 'Berita Acara Tindak Lanjut' => 5],
            array_column(AuditPlan::stages(), 'weight', 'label')
        );
        $this->assertSame(100, array_sum(array_column(AuditPlan::stages(), 'weight')));

        $plan = $this->plan();

        // Contoh pada requirement: 10 + 20 + 10 + 5 + 0 + 0 + 0 = 45%
        $plan->applyAssessment(['spt' => 100, 'audit_program' => 100, 'kkp' => 50, 'dts' => 20, 'lhp' => 0, 'executive_summary' => 0, 'batl' => 0]);

        $this->assertSame(45, $plan->fresh()->overall_progress);
        $this->assertSame(
            ['spt' => 10.0, 'audit_program' => 20.0, 'kkp' => 10.0, 'dts' => 5.0, 'lhp' => 0.0, 'executive_summary' => 0.0, 'batl' => 0.0],
            array_column($plan->fresh()->assessment(), 'progress', 'key')
        );
        $this->assertSame('Kertas Kerja Pemeriksaan', $plan->fresh()->currentStage()); // tahap pertama yang belum 100

        // Hasil Progress tahap = Bobot × Penilaian ÷ 100
        $this->assertSame(10, $plan->calculateOverallProgress(['spt' => 100]));
        $this->assertSame(10, $plan->calculateOverallProgress(['kkp' => 50]));
        $this->assertSame(13, $plan->calculateOverallProgress(['spt' => 100, 'audit_program' => 15]));
        $this->assertSame(0, $plan->calculateOverallProgress([]));
        $this->assertSame(100, $plan->calculateOverallProgress(array_fill_keys(array_keys(AuditPlan::stages()), 100)));

        // Total bobot selain 100 ditolak, bukan dihitung diam-diam
        config(['audit.stages.spt.weight' => 15]);
        $this->expectException(\LogicException::class);
        AuditPlan::stages();
    }

    public function test_admin_assesses_stages_and_progress_updates_automatically(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        Role::findOrCreate('Admin');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $plan = $this->plan(['status' => 'Planned']);
        $scores = fn (array $overrides = []) => $overrides + array_fill_keys(array_keys(AuditPlan::stages()), 0);
        $assess = fn (array $overrides) => $this->actingAs($admin)->patchJson(route('audit-plans.assessment', $plan), ['scores' => $scores($overrides)]);

        // 0% + belum dimulai: status mengikuti workflow
        $this->actingAs($this->user)->getJson(route('audit-plans.show', $plan))
            ->assertJsonPath('plan.overall_progress', 0)
            ->assertJsonPath('plan.current_stage', null)
            ->assertJsonPath('plan.status', 'Planned')
            ->assertJsonCount(7, 'plan.assessment')
            ->assertJsonPath('plan.assessment.0', ['key' => 'spt', 'label' => 'Surat Perintah Tugas', 'weight' => 10, 'score' => 0, 'progress' => 0]);

        // Penilaian disimpan → Progress Keseluruhan, tahap, status, dan baris daftar ikut berubah
        $response = $assess(['spt' => 100, 'audit_program' => 15])
            ->assertOk()
            ->assertJsonPath('plan.overall_progress', 13)
            ->assertJsonPath('plan.current_stage', 'Audit Program')
            ->assertJsonPath('plan.status', 'In Progress')
            ->assertJsonPath('plan.assessment.1.score', 15)
            ->assertJsonPath('plan.assessment.1.progress', 3)
            ->assertJsonPath('plan.actual_start.value', '2026-03-10');
        $this->assertStringContainsString('style="width: 13%"', $response->json('row'));
        $this->assertStringContainsString('0% → 13%', $response->json('message'));

        $assess(['spt' => 100, 'audit_program' => 100, 'kkp' => 50, 'dts' => 20])->assertJsonPath('plan.overall_progress', 45);
        $this->assertSame([45, 'In Progress'], [$plan->fresh()->overall_progress, $plan->fresh()->status]);
        $this->assertNull($plan->fresh()->actual_end_date);

        // 100% = Completed, tanggal selesai terisi
        $this->travelTo('2026-05-20 09:00:00');
        $assess(array_fill_keys(array_keys(AuditPlan::stages()), 100))
            ->assertJsonPath('plan.overall_progress', 100)
            ->assertJsonPath('plan.current_stage', 'Selesai')
            ->assertJsonPath('plan.status', 'Completed')
            ->assertJsonPath('plan.actual_end.value', '2026-05-20');

        // Penilaian dikoreksi turun → status kembali In Progress
        $assess(['spt' => 100])->assertJsonPath('plan.overall_progress', 10)->assertJsonPath('plan.status', 'In Progress');

        // Validasi: semua tahap wajib, angka bulat 0–100
        $assess(['kkp' => 150])->assertStatus(422)->assertJsonValidationErrors('scores.kkp');
        $assess(['dts' => -1])->assertStatus(422)->assertJsonValidationErrors('scores.dts');
        $assess(['lhp' => 'banyak'])->assertStatus(422)->assertJsonValidationErrors('scores.lhp');
        $this->actingAs($admin)->patchJson(route('audit-plans.assessment', $plan), ['scores' => ['spt' => 100]])
            ->assertStatus(422)->assertJsonValidationErrors('scores.audit_program');
        $this->assertSame(10, $plan->fresh()->overall_progress);

        // Hanya Admin yang boleh menilai
        $this->actingAs($this->user)->patchJson(route('audit-plans.assessment', $plan), ['scores' => $scores(['spt' => 0])])->assertForbidden();
        $this->assertSame(10, $plan->fresh()->overall_progress);

        // Audit trail mencatat penilaian sebelum & sesudah
        $log = AuditLog::where('action', 'audit_plan.assessment_updated')->orderBy('id')->first();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame([0, 13], [$log->changes['before']['overall_progress'], $log->changes['after']['overall_progress']]);
        $this->assertSame(15, $log->changes['after']['scores']['audit_program']);
    }

    public function test_progress_is_not_typed_manually_and_engagement_only_affects_status(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $plan = $this->plan(['status' => 'Planned']);

        // Progress kiriman form Edit Plan diabaikan
        $this->actingAs($this->admin())->putJson(route('audit-plans.update', $plan), [
            'title' => $plan->title, 'type' => 'PKPT', 'division_id' => $this->finance->id, 'risk_level' => 'MEDIUM', 'auditor_id' => $this->user->id,
            'status' => 'Planned', 'start_date' => '2026-01-15', 'end_date' => '2026-02-15',
            'overall_progress' => 99, 'progress' => 99, 'stage_scores' => ['spt' => 100],
        ])->assertOk()->assertJsonPath('plan.overall_progress', 0);
        $this->assertNull($plan->fresh()->stage_scores);

        // Engagement mulai berjalan: status In Progress, progress tetap dari penilaian tahapan
        $engagement = AuditEngagement::create([
            'engagement_code' => 'AE-2026-001', 'audit_plan_id' => $plan->id, 'title' => 'Engagement', 'department_id' => $this->finance->id,
            'lead_auditor_id' => $this->user->id, 'start_date' => '2026-03-01', 'end_date' => '2026-06-30', 'current_stage' => 'SPT',
        ]);
        $this->assertSame(['Planned', 0], [$plan->fresh()->status, $plan->fresh()->overall_progress]);
        $this->assertNull($plan->fresh()->actual_start_date);

        $engagement->update(['current_stage' => 'Audit Program']);
        $plan->refresh();
        $this->assertSame(['In Progress', 0, '2026-03-10'], [$plan->status, $plan->overall_progress, $plan->actual_start_date->toDateString()]);

        $this->actingAs($this->user)->getJson(route('audit-plans.show', $plan))
            ->assertJsonPath('plan.urls.engagement', route('audit-engagements.show', $engagement))
            ->assertJsonPath('plan.engagements.0.code', 'AE-2026-001');

        // Progres mengikuti engagement: engagement ditutup = Annual Audit Completed (skor manual tidak berubah)
        $engagement->update(['current_stage' => 'Closed']);
        $this->assertSame(['Completed', 0], [$plan->fresh()->status, $plan->fresh()->overall_progress]);
        $this->assertNotNull($plan->fresh()->actual_end_date);

        // Rencana yang dibatalkan tidak diubah statusnya
        $plan->update(['status' => 'Cancelled']);
        $plan->applyAssessment(['spt' => 100]);
        $this->assertSame(['Cancelled', 10], [$plan->fresh()->status, $plan->fresh()->overall_progress]);
    }

    public function test_progress_column_and_side_panel_show_overall_progress(): void
    {
        $plan = $this->plan(['title' => 'Rencana berjalan']);
        $plan->applyAssessment(['spt' => 100, 'audit_program' => 15]);

        $this->actingAs($this->user)->get(route('audit-plans.index'))
            ->assertOk()
            ->assertSee('style="width: 13%"', false)
            ->assertSee('13%')
            ->assertSee('Progress Keseluruhan')
            ->assertSeeInOrder(['Tahapan', 'Bobot', 'Penilaian', 'Progress', 'Total'])
            ->assertSee('Current Stage')
            // Tombol penilaian hanya untuk Admin; tidak ada input progress manual maupun chart besar
            ->assertDontSee('Ubah Penilaian')
            ->assertDontSee('id="plan-progress"', false)
            ->assertDontSee('<canvas', false);

        Role::findOrCreate('Admin');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->get(route('audit-plans.index'))->assertSee('Ubah Penilaian')->assertSee('Simpan Penilaian');
    }

    public function test_add_audit_plan_uses_division(): void
    {
        $this->actingAs($this->user)->get(route('audit-plans.create'))->assertForbidden();
        $this->user = $this->admin();

        $this->actingAs($this->user)->get(route('audit-plans.create'))
            ->assertOk()
            ->assertSee('name="division_id"', false)
            ->assertSee('Pilih Group Divisi')
            ->assertSee('Accounting Group (JKTWAQG)')
            ->assertDontSee('name="department_id"', false)
            ->assertDontSee('(Department)')
            // Form: Program Kerja Audit, Tipe Audit, Divisi, Prioritas, Status, Catatan — tanpa tanggal,
            // Lead Auditor, Tujuan, dan Ruang Lingkup
            ->assertSeeInOrder(['Program Kerja Audit (Judul Audit)', 'Tipe Audit', 'Group Divisi', 'Prioritas', 'Catatan'])
            ->assertDontSee('Audit Title')->assertDontSee('(Audit Type)')->assertDontSee('Priority')->assertDontSee('(Remarks)')
            ->assertDontSee('Rencana Mulai')->assertDontSee('Rencana Selesai')->assertDontSee('Pilih Lead Auditor')
            ->assertDontSee('Tujuan Audit')->assertDontSee('Ruang Lingkup')
            ->assertDontSee('name="start_date"', false)->assertDontSee('name="end_date"', false)
            ->assertDontSee('name="auditor_id"', false)->assertDontSee('name="objective"', false)->assertDontSee('name="scope_description"', false);

        $penanggungjawab = $this->penanggungjawab(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $payload = [
            'title' => 'IT General Control Audit', 'type' => 'PKPT', 'division_id' => $this->it->id, 'risk_level' => 'HIGH',
            'auditor_id' => $this->dian->id, 'start_date' => '2026-05-04', 'end_date' => '2026-06-30', 'status' => 'Completed',
            'objective' => 'Menilai ITGC', 'scope_description' => 'Akses, perubahan, operasi', 'remarks' => 'Prioritas semester 1',
            'penanggungjawab_id' => $penanggungjawab->id, 'fiscal_year' => (int) date('Y'),
        ];

        // Penanggungjawab wajib dipilih dari daftar Penanggungjawab
        $this->actingAs($this->user)->get(route('audit-plans.create'))->assertSee('name="penanggungjawab_id"', false)->assertSee('Rudi Djusin');
        $this->actingAs($this->user)->post(route('audit-plans.store'), ['penanggungjawab_id' => ''] + $payload)->assertSessionHasErrors('penanggungjawab_id');
        $this->actingAs($this->user)->post(route('audit-plans.store'), ['penanggungjawab_id' => $this->dian->id] + $payload)->assertSessionHasErrors('penanggungjawab_id');
        $this->actingAs($this->user)->post(route('audit-plans.store'), ['division_id' => ''] + $payload)->assertSessionHasErrors('division_id');
        $this->actingAs($this->user)->post(route('audit-plans.store'), ['division_id' => 999999] + $payload)->assertSessionHasErrors('division_id');
        $this->assertSame(0, AuditPlan::count());

        // Status hanya Planned, In Progress, Completed (form buat, form ubah, dan tab daftar)
        $this->assertSame(['Planned', 'In Progress', 'Completed'], AuditPlan::STATUSES);
        foreach (['Draft', 'Proposed', 'Approved', 'Cancelled'] as $old) {
            $this->actingAs($this->user)->post(route('audit-plans.store'), ['status' => $old] + $payload)->assertSessionHasErrors('status');
        }
        $this->actingAs($this->user)->get(route('audit-plans.create'))
            ->assertSeeInOrder(['<option value="Planned"', '<option value="In Progress"', '<option value="Completed"'], false)
            ->assertDontSee('<option value="Draft"', false)->assertDontSee('<option value="Cancelled"', false);
        $this->actingAs($this->user)->get(route('audit-plans.index'))
            ->assertDontSee('<option value="Draft">', false)->assertDontSee('<option value="Cancelled">', false)
            ->assertDontSee('status=Draft', false)->assertDontSee('status=Proposed', false)->assertDontSee('status=Cancelled', false);

        $this->actingAs($this->user)->post(route('audit-plans.store'), $payload)->assertRedirect(route('audit-plans.index', ['year' => date('Y')]));

        $plan = AuditPlan::firstOrFail();
        $this->assertSame([$this->it->id, 'Prioritas semester 1', $this->user->id, (int) date('Y')], [$plan->division_id, $plan->remarks, $plan->created_by, $plan->fiscal_year]);
        $this->assertSame($penanggungjawab->id, $plan->penanggungjawab_id);
        $this->assertSame(1, $penanggungjawab->notifications()->count()); // Penanggungjawab diberi tahu
        // Isian yang sudah dihapus dari form diabaikan walau dikirim
        $this->assertSame([null, null, null, null, null], [$plan->start_date, $plan->end_date, $plan->auditor_id, $plan->objective, $plan->scope_description]);

        // Draft SPT tetap dapat dibuat dari Annual Audit tanpa tanggal & Lead Auditor (ditetapkan di SPT)
        // Pemilih "Add Draft Annual Audit" hanya memuat Annual Audit berstatus Planned / In Progress
        $this->actingAs($this->user)->get(route('spt.index'))->assertOk()->assertDontSee('IT General Control Audit');
        $plan->update(['status' => 'Planned', 'penyelia_id' => $this->user->id]); // SPT dibuat oleh Penyelia Annual Audit
        $this->actingAs($this->user)->get(route('spt.index'))->assertOk()->assertSee('IT General Control Audit');
        $this->actingAs($this->user)->get(route('spt.create', ['audit_plan' => $plan->id]))->assertOk()
            ->assertSee('IT General Control Audit')->assertSee('Tanggal dan susunan tim audit ditetapkan pada SPT ini.');
        $this->actingAs($this->user)->get(route('audit-plans.index'))->assertOk()
            ->assertSee('Program Kerja Audit')->assertSee('Prioritas')->assertDontSee('Planned Period');
        $this->assertSame('AA-'.date('Y').'-001', $plan->nomor_pkpt);

        // Nomor berikutnya tidak bentrok walau ada rencana yang dihapus
        $plan->delete();
        $this->actingAs($this->user)->post(route('audit-plans.store'), ['title' => 'Rencana kedua'] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('AA-'.date('Y').'-002', AuditPlan::firstOrFail()->nomor_pkpt);
    }

    public function test_year_is_chosen_in_form_shown_in_table_and_drives_audit_id(): void
    {
        $admin = $this->admin();
        $penanggungjawab = $this->penanggungjawab();
        $payload = [
            'title' => 'Evaluasi Loyalty Program', 'type' => 'Desk Audit', 'division_id' => $this->it->id, 'risk_level' => 'MEDIUM',
            'status' => 'Planned', 'penanggungjawab_id' => $penanggungjawab->id,
        ];

        // Form tambah: pilihan tahun saja (tanpa tanggal/bulan), default tahun berjalan
        $this->actingAs($admin)->get(route('audit-plans.create'))->assertOk()
            ->assertSee('name="fiscal_year"', false)
            ->assertSee('<option value="'.date('Y').'" selected', false)
            ->assertSee('<option value="'.AuditPlan::FIRST_YEAR.'"', false);

        // Tahun wajib dan harus dari pilihan
        $this->actingAs($admin)->post(route('audit-plans.store'), $payload)->assertSessionHasErrors('fiscal_year');
        $this->actingAs($admin)->post(route('audit-plans.store'), ['fiscal_year' => 1999] + $payload)->assertSessionHasErrors('fiscal_year');
        $this->actingAs($admin)->post(route('audit-plans.store'), ['fiscal_year' => '2023-05'] + $payload)->assertSessionHasErrors('fiscal_year');

        // Audit ID memakai awalan AA dan tahun yang dipilih
        $this->actingAs($admin)->post(route('audit-plans.store'), ['fiscal_year' => 2023] + $payload)->assertSessionHasNoErrors();
        $plan = AuditPlan::firstOrFail();
        $this->assertSame([2023, 'AA-2023-001'], [$plan->fiscal_year, $plan->nomor_pkpt]);

        // Tahun tampil di bawah Audit ID (FY) pada tabel dan di panel detail
        $this->actingAs($admin)->get(route('audit-plans.index'))->assertOk()
            ->assertSeeInOrder(['<th class="py-3 px-4">Audit ID</th>', '<th class="py-3 px-4">Program Kerja Audit</th>'], false)
            ->assertSeeInOrder(['AA-2023-001', 'FY 2023', 'Evaluasi Loyalty Program']);
        $this->actingAs($admin)->getJson(route('audit-plans.show', $plan))->assertJsonPath('plan.fiscal_year', 2023);

        // Mengganti tahun lewat Edit memberi Audit ID baru pada tahun tersebut; tanpa perubahan tahun, Audit ID tetap
        $update = ['penanggungjawab_id' => $penanggungjawab->id] + $payload;
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['fiscal_year' => 2023] + $update)->assertOk();
        $this->assertSame('AA-2023-001', $plan->fresh()->nomor_pkpt);
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['fiscal_year' => 2025] + $update)
            ->assertOk()->assertJsonPath('plan.audit_id', 'AA-2025-001')->assertJsonPath('plan.fiscal_year', 2025);
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['fiscal_year' => 1999] + $update)->assertJsonValidationErrors('fiscal_year');
    }

    public function test_team_column_shows_all_roles_from_latest_spt(): void
    {
        $named = fn (string $first, string $last) => User::factory()->create(['first_name' => $first, 'last_name' => $last]);
        $pj = $named('Rudi', 'Penanggung');
        $penyelia = $named('Dirk', 'Penyelia');
        $ketua = $named('Ayu', 'Ketua');
        $anggota = [$named('Fenny', 'Anggota'), $named('Lidya', 'Anggota'), $named('Sofyan', 'Anggota')];

        $withSpt = $this->plan(['title' => 'Rencana dengan SPT', 'auditor_id' => $this->dian->id]);
        $withoutSpt = $this->plan(['title' => 'Rencana tanpa SPT', 'auditor_id' => $this->dian->id]);

        $spt = fn (array $attributes) => Spt::create($attributes + [
            'perihal' => 'Audit', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang', 'department_id' => $this->finance->id,
            'audit_plan_id' => $withSpt->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt(['nomor_surat' => 'ST-LAMA', 'penanggungjawab_id' => $this->user->id, 'ketua_tim_id' => $this->user->id]);
        $latest = $spt(['nomor_surat' => 'ST-BARU', 'penanggungjawab_id' => $pj->id, 'penyelia_id' => $penyelia->id, 'ketua_tim_id' => $ketua->id]);
        $latest->anggotaTim()->attach(array_map(fn (User $user) => $user->id, $anggota));

        // Tim lengkap mengikuti SPT terbaru, urut Penanggung Jawab → Penyelia → Ketua Tim → Anggota Tim
        $this->assertSame([
            ['role' => 'Penanggung Jawab', 'members' => ['Rudi Penanggung']],
            ['role' => 'Penyelia', 'members' => ['Dirk Penyelia']],
            ['role' => 'Ketua Tim', 'members' => ['Ayu Ketua']],
            ['role' => 'Anggota Tim', 'members' => ['Fenny Anggota', 'Lidya Anggota', 'Sofyan Anggota']],
        ], $withSpt->fresh()->auditTeam());

        // Sebelum ada SPT hanya Ketua Tim (Lead Auditor rencana) yang diketahui
        $this->assertSame([[], [], ['Dian Permatasari'], []], array_column($withoutSpt->fresh()->auditTeam(), 'members'));

        // Kolom & panel "Tim Audit" serta Actual Start / Actual End sudah dihapus dari tampilan Annual Audit
        $this->actingAs($this->user)->get(route('audit-plans.index'))
            ->assertOk()
            ->assertDontSee('Tim Audit')->assertDontSee('Audit Team')
            ->assertDontSee('Actual Start')->assertDontSee('Actual End')->assertDontSee('plan-actual-start');

        $this->actingAs($this->user)->getJson(route('audit-plans.show', $withSpt))
            ->assertJsonPath('plan.team.0.members.0', 'Rudi Penanggung')
            ->assertJsonPath('plan.team.3.members', ['Fenny Anggota', 'Lidya Anggota', 'Sofyan Anggota'])
            ->assertJsonPath('plan.team_source', 'ST-BARU');
        $this->actingAs($this->user)->getJson(route('audit-plans.show', $withoutSpt))->assertJsonPath('plan.team_source', null);

        // Nama anggota tim pada SPT ikut dapat dicari
        $this->assertSame(['Rencana dengan SPT'], $this->titles(['search' => 'lidya']));
        $this->assertSame(['Rencana dengan SPT'], $this->titles(['search' => 'rudi penanggung']));
        $this->assertSame(['Rencana dengan SPT', 'Rencana tanpa SPT'], $this->titles(['search' => 'permatasari'])); // Lead Auditor rencana
    }

    public function test_only_admin_and_penanggungjawab_manage_annual_audit_and_assign_penyelia(): void
    {
        $admin = $this->admin();
        // Penanggungjawab = akun di daftar Penanggungjawab; user lain tidak terikat role
        $rudi = $this->penanggungjawab(['first_name' => 'Rudi', 'last_name' => 'Djusin', 'employee_code' => '300674']);
        $ilham = $this->penanggungjawab(['first_name' => 'Ilham', 'last_name' => 'Badiuzzaman', 'employee_code' => '300336']);
        $rangga = User::factory()->create(['first_name' => 'Agata Rangga', 'last_name' => 'Pamungkas', 'employee_code' => '301878']);
        $plan = $this->plan(['title' => 'Fraud Audit', 'status' => 'Planned', 'penanggungjawab_id' => $rudi->id]);
        $payload = ['title' => 'Fraud Audit', 'type' => 'PKPT', 'division_id' => $this->finance->id, 'risk_level' => 'HIGH', 'status' => 'Planned', 'fiscal_year' => 2026];

        // Membuat Annual Audit: Administrator dan akun Penanggungjawab
        foreach ([$admin, $rudi, $ilham] as $manager) {
            $this->actingAs($manager)->get(route('audit-plans.index'))->assertOk()->assertSee('New Annual Audit');
            $this->actingAs($manager)->get(route('audit-plans.create'))->assertOk();
        }
        // Akun Penanggungjawab yang membuat otomatis terpilih sebagai Penanggungjawab-nya
        $this->assertSame($ilham->id, $this->actingAs($ilham)->get(route('audit-plans.create'))->viewData('defaultPenanggungjawabId'));
        $this->assertNull($this->actingAs($admin)->get(route('audit-plans.create'))->viewData('defaultPenanggungjawabId'));
        $this->actingAs($ilham)->post(route('audit-plans.store'), ['title' => 'Dibuat Ilham', 'penanggungjawab_id' => $ilham->id] + $payload)->assertRedirect(route('audit-plans.index', ['year' => 2026]));
        $this->assertSame([$ilham->id, $ilham->id], [AuditPlan::where('title', 'Dibuat Ilham')->sole()->created_by, AuditPlan::where('title', 'Dibuat Ilham')->sole()->penanggungjawab_id]);

        foreach ([$rangga, $this->user] as $other) {
            $this->actingAs($other)->get(route('audit-plans.index'))->assertOk()->assertDontSee('New Annual Audit');
            $this->actingAs($other)->get(route('audit-plans.create'))->assertForbidden();
            $this->actingAs($other)->post(route('audit-plans.store'), $payload)->assertForbidden();
        }

        // Mengubah (menetapkan Penyelia): Administrator & Penanggungjawab Annual Audit itu saja — Ilham tidak
        foreach ([$rangga, $this->user, $ilham] as $other) {
            $this->actingAs($other)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => $other->id] + $payload)->assertForbidden();
            $this->actingAs($other)->getJson(route('audit-plans.show', $plan))->assertJsonPath('plan.can_edit', false);
        }
        $this->actingAs($rudi)->getJson(route('audit-plans.show', $plan))->assertJsonPath('plan.can_edit', true)->assertJsonPath('plan.can_change_penanggungjawab', false);
        // Hapus tetap Administrator
        $this->actingAs($rudi)->delete(route('audit-plans.destroy', $plan))->assertForbidden();

        // Form pembuatan tidak memuat Penyelia; Penyelia ditetapkan saat mengubah, dari user mana pun
        $this->actingAs($admin)->get(route('audit-plans.create'))->assertDontSee('name="penyelia_id"', false);
        $this->actingAs($admin)->get(route('audit-plans.index'))->assertSee('plan-penyelia')->assertSee('Agata Rangga Pamungkas (301878)');
        $this->actingAs($rudi)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => 999999] + $payload)->assertJsonValidationErrors('penyelia_id');
        // Penanggungjawab tidak dapat mengganti dirinya; isian itu diabaikan
        $this->actingAs($rudi)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => $rangga->id, 'penanggungjawab_id' => $ilham->id] + $payload)
            ->assertOk()
            ->assertJsonPath('plan.penyelia', 'Agata Rangga Pamungkas (301878)')
            ->assertJsonPath('plan.penyelia_id', $rangga->id)
            ->assertJsonPath('plan.penanggungjawab_id', $rudi->id);
        $this->assertSame($rangga->id, $plan->fresh()->penyelia_id);
        $this->assertSame(1, $rangga->notifications()->count()); // Penyelia diberi tahu

        // Administrator mengganti Penanggungjawab, hanya dari daftar Penanggungjawab
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => $rangga->id, 'penanggungjawab_id' => $this->user->id] + $payload)
            ->assertJsonValidationErrors('penanggungjawab_id');
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => $rangga->id, 'penanggungjawab_id' => $ilham->id] + $payload)
            ->assertOk()->assertJsonPath('plan.penanggungjawab_id', $ilham->id);
        $this->assertTrue($plan->fresh()->canEdit($ilham));
        $this->assertFalse($plan->fresh()->canEdit($rudi));

        // Hanya Penyelia yang ditetapkan (Rangga) yang dapat membuat SPT; Penanggungjawab & Penyelia terkunci dari Annual Audit
        $this->actingAs($rangga)->get(route('spt.create', ['audit_plan' => $plan->id]))->assertOk()
            ->assertSee('name="audit_plan_id" value="'.$plan->id.'"', false)
            ->assertSee('name="penanggungjawab_id" value="'.$ilham->id.'"', false)
            ->assertSee('name="penyelia_id" value="'.$rangga->id.'"', false)
            ->assertSee('Ditetapkan pada Annual Audit.')
            ->assertSee('name="ketua_tim_id"', false);
        foreach ([$admin, $rudi, $ilham, $this->user] as $other) {
            $this->actingAs($other)->get(route('spt.create', ['audit_plan' => $plan->id]))->assertForbidden();
        }

        // Penyelia dikosongkan (Belum ditetapkan) oleh Administrator: Penanggungjawab (Ilham) diminta memilih Penyelia
        $this->actingAs($admin)->get(route('audit-plans.index'))->assertSee('data-penyelia-empty', false)->assertSee('!bg-orange-200', false)
            ->assertSee('Penanggungjawab diberi notifikasi untuk memilih Penyelia');
        $before = $ilham->notifications()->count();
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => null, 'penanggungjawab_id' => $ilham->id] + $payload)
            ->assertOk()->assertJsonPath('plan.penyelia_id', null);
        $this->assertSame($before + 1, $ilham->notifications()->count());
        $this->assertSame(1, $ilham->notifications()->get()->where('data.title', 'Pilih Penyelia Annual Audit')->count());
        // Disimpan lagi tanpa perubahan Penyelia / Penanggungjawab: tidak ada notifikasi berulang
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['penyelia_id' => null, 'penanggungjawab_id' => $ilham->id] + $payload)->assertOk();
        $this->assertSame($before + 1, $ilham->notifications()->count());
    }

    public function test_list_progress_matches_audit_engagement_progress(): void
    {
        $plan = $this->plan(['title' => 'Evaluasi Konsesi', 'status' => 'In Progress', 'overall_progress' => 0]);
        $this->assertSame(0, $plan->display_progress);

        // Engagement pada tahap Audit Program (tahap ke-2 dari 7) = 14%: angka yang sama tampil di daftar & panel
        $engagement = AuditEngagement::create([
            'audit_plan_id' => $plan->id, 'title' => 'Evaluasi Konsesi', 'department_id' => $this->finance->id, 'lead_auditor_id' => $this->user->id,
            'start_date' => '2026-10-09', 'end_date' => '2027-02-18', 'current_stage' => 'Audit Program',
        ]);
        $this->assertSame(14, $engagement->progress);
        $plan = $plan->fresh();
        $this->assertSame([0, 14], [$plan->overall_progress, $plan->display_progress]);
        $this->actingAs($this->user)->get(route('audit-plans.index'))->assertOk()->assertSee('style="width: 14%"', false)->assertSee('14%');
        $this->actingAs($this->user)->getJson(route('audit-plans.show', $plan))
            ->assertJsonPath('plan.display_progress', 14)->assertJsonPath('plan.overall_progress', 0)->assertJsonPath('plan.engagements.0.progress', 14);

        // Penilaian tahapan yang lebih tinggi tetap dipakai
        $plan->applyAssessment(['spt' => 100, 'audit_program' => 100]);
        $this->assertSame([30, 30], [$plan->fresh()->overall_progress, $plan->fresh()->display_progress]);
    }

    public function test_charter_view_shows_timeline_from_annual_audit_data(): void
    {
        $this->travelTo('2026-04-01 09:00:00');
        $ketua = User::factory()->create(['first_name' => 'Puti', 'last_name' => 'Umminah']);
        $anggota = User::factory()->create(['first_name' => 'Lidya', 'last_name' => 'Dewintha']);

        $overdue = $this->plan(['title' => 'Audit Terlambat', 'start_date' => '2026-01-01', 'end_date' => '2026-03-22', 'status' => 'In Progress']);
        $trending = $this->plan(['title' => 'Audit Lambat', 'start_date' => '2026-03-02', 'end_date' => '2026-05-01', 'status' => 'In Progress', 'overall_progress' => 25, 'division_id' => $this->it->id]);
        $onTrack = $this->plan(['title' => 'Audit Lancar', 'start_date' => '2026-03-02', 'end_date' => '2026-05-01', 'status' => 'In Progress', 'overall_progress' => 60]);
        $tooEarly = $this->plan(['title' => 'Audit Baru Mulai', 'start_date' => '2026-03-30', 'end_date' => '2026-05-01', 'status' => 'In Progress', 'overall_progress' => 1]);
        $done = $this->plan(['title' => 'Audit Selesai', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01', 'actual_end_date' => '2026-02-06', 'status' => 'Completed', 'overall_progress' => 100]);
        $fromSpt = $this->plan(['title' => 'Audit Jadwal SPT', 'start_date' => null, 'end_date' => null]);
        $unscheduled = $this->plan(['title' => 'Audit Tanpa Jadwal', 'start_date' => null, 'end_date' => null]);
        $this->plan(['title' => 'Audit Tahun Lalu', 'fiscal_year' => 2025, 'start_date' => '2025-01-01', 'end_date' => '2025-02-01']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-777/2026', 'perihal' => 'Uji', 'tanggal_surat' => '2026-04-01', 'lokasi' => 'Tangerang',
            'tanggal_mulai' => '2026-05-04', 'tanggal_selesai' => '2026-06-30', 'audit_plan_id' => $fromSpt->id, 'department_id' => $this->finance->id,
            'penanggungjawab_id' => $this->dian->id, 'ketua_tim_id' => $ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->sync([$anggota->id]);

        // Tanpa pilihan tahun: tahun terbaru; halaman dapat dibuka user biasa
        $response = $this->actingAs($this->user)->get(route('audit-plans.charter'))->assertOk()
            ->assertSee('data-plan-charter', false)->assertSee('Tampilan Tabel')->assertDontSee('New Annual Audit');
        $this->assertSame(2026, $response->viewData('year'));
        $timeline = $response->viewData('timeline');
        $rows = collect($timeline['rows'])->keyBy('id');
        $this->assertCount(7, $rows);

        $this->assertSame(['overdue', 10, '2026-04-01'], [$rows[$overdue->id]['state'], $rows[$overdue->id]['late'], $rows[$overdue->id]['late_until']]);
        // Berjalan 30 hari baru 25% → perkiraan 120 hari sejak 2 Maret = 30 Juni, 60 hari setelah 1 Mei
        $this->assertSame(['trending', 60, '2026-06-30'], [$rows[$trending->id]['state'], $rows[$trending->id]['late'], $rows[$trending->id]['late_until']]);
        $this->assertSame(['on_track', 'on_track'], [$rows[$onTrack->id]['state'], $rows[$tooEarly->id]['state']]);
        $this->assertSame(['done_late', 5], [$rows[$done->id]['state'], $rows[$done->id]['late']]);
        $this->assertSame(['spt', '2026-05-04', '2026-06-30'], [$rows[$fromSpt->id]['source'], $rows[$fromSpt->id]['start'], $rows[$fromSpt->id]['end']]);
        $this->assertSame(['SPT', 'CITILINK/JKTDZQG/ST-777/2026'], [$rows[$fromSpt->id]['children'][0]['kind'], $rows[$fromSpt->id]['children'][0]['label']]);
        $this->assertSame(['unscheduled', null], [$rows[$unscheduled->id]['state'], $rows[$unscheduled->id]['start']]);

        // Panel Tim (dari SPT) & Group Divisi
        $team = collect($timeline['team'])->keyBy('id');
        $this->assertSame(['1 Penanggung Jawab', '1 Ketua Tim', '1 Anggota Tim'], [$team[$this->dian->id]['roles'], $team[$ketua->id]['roles'], $team[$anggota->id]['roles']]);
        $this->assertSame([6, 1], [$team[$this->user->id]['count'], $team[$this->user->id]['overdue']]); // Ketua Tim rencana sebelum SPT dibuat
        $areas = collect($timeline['areas'])->keyBy('id');
        $this->assertSame([6, 1, 1, 0], [$areas[$this->finance->id]['count'], $areas[$this->finance->id]['overdue'], $areas[$this->it->id]['count'], $areas[$this->it->id]['overdue']]);

        // Tahun tertentu & Semua Tahun
        $this->assertCount(1, $this->actingAs($this->user)->get(route('audit-plans.charter', ['year' => 2025]))->viewData('timeline')['rows']);
        $this->assertCount(8, $this->actingAs($this->user)->get(route('audit-plans.charter', ['year' => 'all']))->viewData('timeline')['rows']);

        // Tombol di daftar: kiri "New Annual Audit", dan tetap tampil untuk user biasa
        $this->actingAs($this->user)->get(route('audit-plans.index'))->assertSee(route('audit-plans.charter'))->assertSee('Progress Audit')->assertDontSee('Tampilan Charter');
        $this->actingAs($this->admin())->get(route('audit-plans.index'))->assertSeeInOrder(['Progress Audit', 'New Annual Audit']);
        $this->actingAs($this->user)->get(route('audit-plans.index', ['year' => 2025]))->assertSee(route('audit-plans.charter', ['year' => 2025]));
        auth()->logout();
        $this->get(route('audit-plans.charter'))->assertRedirect(route('login'));
    }

    public function test_charter_view_does_not_query_per_row(): void
    {
        $count = function () {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            \App\Support\AuditPlanTimeline::build(AuditPlan::with(\App\Support\AuditPlanTimeline::relations())->get(), $this->user);

            return count(\Illuminate\Support\Facades\DB::getQueryLog());
        };
        $this->plan();
        $this->user->isSuperAdmin(); // peran user dimuat sekali, di luar hitungan
        $one = $count();
        foreach (range(1, 8) as $i) {
            $this->plan();
        }
        $this->assertSame($one, $count());
    }

    public function test_progress_audit_shows_kkp_dts_and_laporan_progress(): void
    {
        $this->travelTo('2026-04-01 09:00:00');
        $plan = $this->plan();
        $empty = $this->plan();
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-888/2026', 'perihal' => 'Uji', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'tanggal_mulai' => '2026-01-15', 'tanggal_selesai' => '2026-03-31', 'audit_plan_id' => $plan->id, 'department_id' => $this->finance->id,
            'penanggungjawab_id' => $this->dian->id, 'ketua_tim_id' => $this->user->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $engagement = AuditEngagement::create([
            'audit_plan_id' => $plan->id, 'spt_id' => $spt->id, 'title' => 'Uji', 'department_id' => $this->finance->id, 'lead_auditor_id' => $this->user->id,
            'start_date' => '2026-01-15', 'end_date' => '2026-03-31', 'current_stage' => 'KKP',
        ]);
        $outsider = User::factory()->create();
        $rows = function (User $user, ?AuditPlan $of = null) use ($plan) {
            $timeline = $this->actingAs($user)->get(route('audit-plans.charter'))->assertOk()->viewData('timeline');

            return collect(collect($timeline['rows'])->firstWhere('id', ($of ?? $plan)->id)['children'])->keyBy('type');
        };

        // Belum ada dokumen: kelima baris tetap tampil
        $this->assertSame(['spt', 'engagement', 'kkp', 'dts', 'lhp'], $rows($this->user)->keys()->all());
        $this->assertSame(array_fill(0, 5, [null, 'Belum dibuat', null]), $rows($this->user, $empty)->map(fn ($row) => [$row['progress'], $row['note'], $row['start']])->values()->all());

        // KKP: 1 disetujui + 1 diajukan = 75%; DTS: 1 sudah disetujui Ketua Tim + 1 Draft = 25%
        $first = $this->kkpFinding($engagement, ['title' => 'Judul Rahasia Satu', 'dts_stage' => 'DTS']);
        $second = $this->kkpFinding($engagement, ['title' => 'Judul Rahasia Dua'], 'submitted');
        $paper = \App\Models\WorkingPaper::where('audit_engagement_id', $engagement->id)->first();
        $paper->forceFill(['status' => 'In Review', 'created_at' => '2026-03-02 08:00:00'])->saveQuietly();
        $lhp = \App\Models\Lhp::create(['nomor_lhp' => 'LHP-RAHASIA', 'tanggal_lhp' => '2026-04-01', 'spt_id' => $spt->id, 'judul_lhp' => 'Laporan', 'status' => 'PENDING_APPROVAL', 'created_by' => $this->dian->id]);

        $named = $rows($this->user);
        $this->assertSame([75, 25, 33], [$named['kkp']['progress'], $named['dts']['progress'], $named['lhp']['progress']]);
        $this->assertSame([$paper->wp_code, '1 dari 2 Judul KKP disetujui Ketua Tim', '2026-03-02', '2026-04-01', true, route('working-papers.show', $paper)],
            [$named['kkp']['label'], $named['kkp']['note'], $named['kkp']['start'], $named['kkp']['end'], $named['kkp']['ongoing'], $named['kkp']['url']]);
        $this->assertSame(['0 dari 2 temuan disetujui Penyelia', route('findings.show', $first)], [$named['dts']['note'], $named['dts']['url']]);
        $this->assertSame(['LHP-RAHASIA', 'Menunggu persetujuan Penanggungjawab'], [$named['lhp']['label'], $named['lhp']['note']]);

        // Di luar SPT (termasuk Administrator): hanya persentase, tanpa nomor, rincian, dan tautan dokumen
        foreach ([$outsider, $this->admin()] as $user) {
            $public = $rows($user);
            $this->assertSame([75, 25, 33], [$public['kkp']['progress'], $public['dts']['progress'], $public['lhp']['progress']]);
            foreach (['kkp', 'dts', 'lhp'] as $kind) {
                $this->assertSame([null, 'Sedang berjalan', null], [$public[$kind]['label'], $public[$kind]['note'], $public[$kind]['url']]);
            }
            $this->get(route('audit-plans.charter'))->assertDontSee('LHP-RAHASIA')->assertDontSee('Judul Rahasia')->assertDontSee($paper->wp_code);
        }

        // Selesai: batang berhenti pada tanggal selesai; temuan yang ditolak Penyelia sudah selesai diputuskan
        $paper->forceFill(['status' => 'Reviewed', 'reviewed_at' => '2026-03-10 10:00:00'])->saveQuietly();
        $paper->sections()->update(['review_status' => 'approved']);
        $first->forceFill(['dts_stage' => 'Persetujuan', 'penyelia_approved_at' => '2026-03-20 10:00:00', 'created_at' => '2026-03-11 10:00:00'])->saveQuietly();
        $second->forceFill(['dts_stage' => 'Ditolak', 'penyelia_rejected_at' => '2026-03-22 10:00:00'])->saveQuietly();
        $lhp->forceFill(['status' => 'APPROVED'])->saveQuietly();
        $done = $rows($this->user);
        $this->assertSame([100, '2026-03-10', false], [$done['kkp']['progress'], $done['kkp']['end'], $done['kkp']['ongoing']]);
        $this->assertSame([100, '2026-03-11', '2026-03-22', '1 dari 2 temuan disetujui Penyelia, 1 ditolak'], [$done['dts']['progress'], $done['dts']['start'], $done['dts']['end'], $done['dts']['note']]);
        $this->assertSame(67, $done['lhp']['progress']);
        $lhp->forceFill(['signed_file_path' => 'x.pdf', 'signed_uploaded_at' => '2026-04-01 08:00:00'])->saveQuietly();
        $this->assertSame([100, 'Completed'], [$rows($this->user)['lhp']['progress'], $rows($this->user)['lhp']['note']]);
        $this->assertSame('Selesai', $rows($outsider)['dts']['note']);
    }
}
