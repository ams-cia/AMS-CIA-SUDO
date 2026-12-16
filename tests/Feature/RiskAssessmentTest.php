<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use App\Models\User;
use Database\Seeders\RiskAssessmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RiskAssessmentTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role, ?Department $department = null): User
    {
        Role::findOrCreate($role);
        $user = User::factory()->create(['department_id' => $department?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function division(string $code = 'JKTIXQG'): Department
    {
        return Department::where('code', $code)->firstOrFail();
    }

    private function validPayload(array $overrides = []): array
    {
        return $overrides + [
            'year' => 2026,
            'department_id' => $this->division()->id,
            'unit_name' => 'IT Security',
            'risk_owner' => 'Information Technology Group Head',
            'process' => 'Pengelolaan hak akses aplikasi',
            'category' => 'IT Risk',
            'title' => 'Akses tidak sah ke sistem keuangan',
            'cause' => 'Hak akses pegawai mutasi belum dicabut.',
            'impact_description' => 'Transaksi tidak sah.',
            'control_description' => 'Role-based access control',
            'control_effectiveness' => 'Partially Effective',
            'likelihood' => 3,
            'impact' => 5,
            'mitigation' => 'Otomasi pencabutan akses',
            'action_plan' => 'Integrasi HR dan manajemen akses',
            'pic' => 'IT Security Manager',
            'target_date' => '2026-12-31',
            'status' => 'Open',
            'notes' => '',
        ];
    }

    private function makeRisk(array $overrides = []): RiskAssessment
    {
        return RiskAssessment::create($overrides + [
            'year' => 2026,
            'department_id' => $this->division()->id,
            'process' => 'Proses '.fake()->unique()->numerify('###'),
            'title' => 'Risiko '.fake()->unique()->numerify('###'),
            'likelihood' => 3,
            'impact' => 3,
        ]);
    }

    public function test_score_and_level_follow_the_5x5_matrix(): void
    {
        $this->assertSame('Low', RiskAssessment::levelForScore(1));
        $this->assertSame('Low', RiskAssessment::levelForScore(4));
        $this->assertSame('Medium', RiskAssessment::levelForScore(5));
        $this->assertSame('Medium', RiskAssessment::levelForScore(9));
        $this->assertSame('High', RiskAssessment::levelForScore(10));
        $this->assertSame('High', RiskAssessment::levelForScore(16));
        $this->assertSame('Extreme', RiskAssessment::levelForScore(17));
        $this->assertSame('Extreme', RiskAssessment::levelForScore(25));

        foreach ([[1, 1, 1], [2, 3, 6], [3, 4, 12], [4, 5, 20], [5, 5, 25]] as [$likelihood, $impact, $score]) {
            $this->assertSame($score, $this->makeRisk(['likelihood' => $likelihood, 'impact' => $impact])->risk_score);
        }

        $risk = $this->makeRisk(['likelihood' => 3, 'impact' => 5]);
        $this->assertSame('RA-006', $risk->risk_code);
        $this->assertSame(15, $risk->risk_score);
        $this->assertSame('High', $risk->risk_level);
        $this->assertSame('Open', $risk->status);

        // Skor dihitung ulang setiap kali Likelihood/Impact berubah; skor kiriman user diabaikan
        $risk->update(['likelihood' => 4, 'risk_score' => 1, 'risk_level' => 'Low']);
        $this->assertSame(20, $risk->fresh()->risk_score);
        $this->assertSame('Extreme', $risk->fresh()->risk_level);

        $this->assertSame('RA-007', RiskAssessment::nextCode());
    }

    public function test_admin_can_add_risk_assessment_manually(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->get(route('risk-assessments.create'))
            ->assertOk()
            ->assertSee('A. Identitas Risiko')
            ->assertSee('B. Identifikasi Risiko')
            ->assertSee('C. Penilaian Risiko')
            ->assertSee('D. Mitigasi')
            ->assertSee('name="likelihood"', false)
            ->assertDontSee('name="risk_score"', false);

        $response = $this->actingAs($admin)->post(route('risk-assessments.store'), $this->validPayload());

        $risk = RiskAssessment::first();
        $response->assertRedirect(route('risk-assessments.show', $risk));

        $this->assertSame(15, $risk->risk_score);
        $this->assertSame('High', $risk->risk_level);
        $this->assertSame($admin->id, $risk->created_by);
        $this->assertSame('2026-12-31', $risk->target_date->format('Y-m-d'));
        $this->assertSame('Pengelolaan hak akses aplikasi', $risk->process);

        $this->actingAs($admin)->get(route('risk-assessments.show', $risk))
            ->assertOk()
            ->assertSee('Information Technology Group')
            ->assertSee('Hak akses pegawai mutasi belum dicabut.')
            ->assertSee('3 × 5 = 15')
            ->assertSee('Otomasi pencabutan akses')
            ->assertSee('Possible')
            ->assertSee('Severe');
    }

    public function test_store_validates_required_fields_scale_and_division(): void
    {
        $this->actingAs($this->userWithRole('Admin'))
            ->post(route('risk-assessments.store'), $this->validPayload([
                'title' => '', 'process' => '', 'likelihood' => 6, 'impact' => 0, 'department_id' => 999999,
                'category' => 'Random', 'status' => 'Selesai', 'year' => '',
            ]))
            ->assertSessionHasErrors(['title', 'process', 'likelihood', 'impact', 'department_id', 'category', 'status', 'year']);

        $this->assertSame(0, RiskAssessment::count());
    }

    public function test_duplicate_risk_is_rejected_on_manual_input(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->post(route('risk-assessments.store'), $this->validPayload())->assertSessionHasNoErrors();

        // Tahun + Divisi + Proses + Risiko sama (huruf besar/kecil dan spasi tidak membedakan)
        $this->actingAs($admin)->post(route('risk-assessments.store'), $this->validPayload([
            'process' => '  PENGELOLAAN hak akses aplikasi ', 'title' => 'akses tidak sah ke sistem keuangan',
        ]))->assertSessionHasErrors('title');

        // Tahun berbeda bukan duplikat
        $this->actingAs($admin)->post(route('risk-assessments.store'), $this->validPayload(['year' => 2027]))->assertSessionHasNoErrors();

        $this->assertSame(2, RiskAssessment::count());
    }

    public function test_edit_and_delete_are_recorded_in_audit_trail(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->post(route('risk-assessments.store'), $this->validPayload());
        $risk = RiskAssessment::first();

        $this->actingAs($admin)->get(route('risk-assessments.edit', $risk))->assertOk()->assertSee('Simpan Perubahan');

        $this->actingAs($admin)->put(route('risk-assessments.update', $risk), $this->validPayload(['likelihood' => 5, 'status' => 'In Progress']))
            ->assertRedirect(route('risk-assessments.show', $risk));

        $risk->refresh();
        $this->assertSame(25, $risk->risk_score);
        $this->assertSame('Extreme', $risk->risk_level);
        $this->assertSame($admin->id, $risk->updated_by);

        $this->actingAs($admin)->delete(route('risk-assessments.destroy', $risk))->assertRedirect(route('risk-assessments.index'));

        $this->assertSoftDeleted($risk);
        $this->assertSame($admin->id, $risk->fresh()->deleted_by);

        $logs = AuditLog::where('entity_type', 'RiskAssessment')->orderBy('id')->get();
        $this->assertSame(['risk.created', 'risk.updated', 'risk.deleted'], $logs->pluck('action')->all());
        $this->assertTrue($logs->every(fn (AuditLog $log) => $log->user_id === $admin->id));

        // Data sebelum & sesudah perubahan
        $updated = $logs[1]->changes;
        $this->assertSame(3, $updated['before']['likelihood']);
        $this->assertSame(5, $updated['after']['likelihood']);
        $this->assertSame(15, $updated['before']['risk_score']);
        $this->assertSame(25, $updated['after']['risk_score']);
        $this->assertSame('Open', $updated['before']['status']);
        $this->assertSame('In Progress', $updated['after']['status']);
        $this->assertSame('Akses tidak sah ke sistem keuangan', $logs[2]->changes['before']['title']);

        $this->actingAs($admin)->get(route('risk-assessments.audit-trail'))
            ->assertOk()
            ->assertSee('Tambah data')
            ->assertSee('Ubah data')
            ->assertSee('Hapus data')
            ->assertSee($risk->risk_code);
    }

    public function test_list_supports_search_filters_sorting_and_pagination(): void
    {
        $admin = $this->userWithRole('Admin');
        $it = $this->division('JKTIXQG');
        $finance = $this->division('JKTWAQG');

        $this->makeRisk(['title' => 'Ransomware pada sistem reservasi', 'department_id' => $it->id, 'likelihood' => 5, 'impact' => 5, 'status' => 'In Progress']);
        $this->makeRisk(['title' => 'Salah saji laporan keuangan', 'department_id' => $finance->id, 'likelihood' => 2, 'impact' => 2, 'year' => 2025, 'category' => 'Financial Risk']);
        $this->makeRisk(['title' => 'Selisih stok suku cadang', 'department_id' => $finance->id, 'likelihood' => 3, 'impact' => 4, 'status' => 'Closed']);

        $titles = fn (array $query) => $this->actingAs($admin)->get(route('risk-assessments.index', $query))->assertOk()
            ->viewData('risks')->pluck('title')->all();

        // Default: Risk Score tertinggi lebih dulu
        $this->assertSame(['Ransomware pada sistem reservasi', 'Selisih stok suku cadang', 'Salah saji laporan keuangan'], $titles([]));
        $this->assertSame('Salah saji laporan keuangan', $titles(['sort' => 'score_asc'])[0]);

        $this->assertSame(['Ransomware pada sistem reservasi'], $titles(['q' => 'ransomware']));
        $this->assertSame(['Ransomware pada sistem reservasi'], $titles(['q' => 'Information Technology']));
        $this->assertCount(2, $titles(['department' => $finance->id]));
        $this->assertSame(['Ransomware pada sistem reservasi'], $titles(['level' => 'Extreme']));
        $this->assertSame(['Selisih stok suku cadang'], $titles(['status' => 'Closed']));
        $this->assertSame(['Salah saji laporan keuangan'], $titles(['year' => 2025]));
        $this->assertSame(['Salah saji laporan keuangan'], $titles(['category' => 'Financial Risk']));
        $this->assertSame([], $titles(['department' => $it->id, 'status' => 'Closed']));

        // Pagination: 15 per halaman
        foreach (range(1, 14) as $i) {
            $this->makeRisk(['likelihood' => 1, 'impact' => 1]);
        }
        $page = $this->actingAs($admin)->get(route('risk-assessments.index'))->viewData('risks');
        $this->assertSame(17, $page->total());
        $this->assertCount(10, $page->items());
        $this->assertCount(7, $this->actingAs($admin)->get(route('risk-assessments.index', ['page' => 2]))->viewData('risks')->items());

        $this->actingAs($admin)->get(route('risk-assessments.index'))
            ->assertSee('Add Risk Assessment')
            ->assertSee('Import Risk Assessment')
            ->assertSee('Download Template')
            ->assertSee('Export Excel');
    }

    public function test_export_follows_filters_and_is_recorded(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->makeRisk(['title' => '=HYPERLINK("http://jahat")', 'likelihood' => 5, 'impact' => 5]);
        $this->makeRisk(['title' => 'Risiko rendah', 'likelihood' => 1, 'impact' => 1]);

        $response = $this->actingAs($admin)->get(route('risk-assessments.export', ['level' => 'Extreme']))->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'risk-export').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame('Risk ID', $sheet->getCell('B1')->getValue());
        $this->assertSame(2, $sheet->getHighestDataRow());
        $this->assertSame(25, (int) $sheet->getCell('O2')->getValue());
        $this->assertSame('Extreme', $sheet->getCell('P2')->getValue());
        // Teks yang diawali "=" tetap teks, bukan formula
        $this->assertSame('s', $sheet->getCell('I2')->getDataType());

        $log = AuditLog::where('action', 'risk.exported')->first();
        $this->assertSame(1, $log->changes['total']);
        $this->assertSame(['level' => 'Extreme'], $log->changes['filters']);
    }

    public function test_access_follows_role_matrix(): void
    {
        $risk = $this->makeRisk();
        $payload = $this->validPayload();

        // User biasa (tanpa role akun): view, dashboard, export, audit trail, template — tanpa tambah/ubah/hapus/import
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('risk-assessments.index'))->assertOk()->assertDontSee('Add Risk Assessment');
        $this->actingAs($user)->get(route('risk-assessments.show', $risk))->assertOk()->assertDontSee('Delete Risk Assessment');
        $this->actingAs($user)->get(route('risk-assessments.dashboard'))->assertOk();
        $this->actingAs($user)->get(route('risk-assessments.export'))->assertOk();
        $this->actingAs($user)->get(route('risk-assessments.audit-trail'))->assertOk();
        $this->actingAs($user)->get(route('risk-assessments.template'))->assertOk();
        $this->actingAs($user)->get(route('risk-assessments.create'))->assertForbidden();
        $this->actingAs($user)->post(route('risk-assessments.store'), $payload)->assertForbidden();
        $this->actingAs($user)->put(route('risk-assessments.update', $risk), $payload)->assertForbidden();
        $this->actingAs($user)->delete(route('risk-assessments.destroy', $risk))->assertForbidden();
        $this->actingAs($user)->get(route('risk-assessments.import.create'))->assertForbidden();
        $this->actingAs($user)->get(route('risk-assessments.levels'))->assertForbidden();
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('<span class="sb-label">Risk Assessment</span>', false);

        // Akun Penanggungjawab sama dengan user biasa di modul ini
        $penanggungjawab = $this->penanggungjawab();
        $this->actingAs($penanggungjawab)->get(route('risk-assessments.index'))->assertOk()->assertDontSee('Add Risk Assessment');
        $this->actingAs($penanggungjawab)->post(route('risk-assessments.store'), $payload)->assertForbidden();

        $this->assertSame(1, RiskAssessment::count());
    }

    public function test_every_user_views_all_divisions_read_only(): void
    {
        $it = $this->division('JKTIXQG');
        $finance = $this->division('JKTWAQG');
        // User tidak terikat role (tidak ada lagi Risk Owner per divisi): seluruh divisi terlihat, hanya baca
        $user = User::factory()->create(['department_id' => $it->id]);

        $own = $this->makeRisk(['department_id' => $it->id, 'title' => 'Risiko divisi sendiri']);
        $other = $this->makeRisk(['department_id' => $finance->id, 'title' => 'Risiko divisi lain']);

        $this->actingAs($user)->get(route('risk-assessments.index'))
            ->assertOk()->assertSee('Risiko divisi sendiri')->assertSee('Risiko divisi lain');
        $this->actingAs($user)->get(route('risk-assessments.show', $other))->assertOk()->assertDontSee(route('risk-assessments.edit', $other));

        // Tambah, ubah, dan hapus hanya oleh Administrator
        $this->actingAs($user)->get(route('risk-assessments.edit', $own))->assertForbidden();
        $this->actingAs($user)->put(route('risk-assessments.update', $own), $this->validPayload(['title' => 'Risiko diperbarui']))->assertForbidden();
        $this->actingAs($user)->delete(route('risk-assessments.destroy', $own))->assertForbidden();

        $this->assertSame('Risiko divisi sendiri', $own->fresh()->title);
        $this->assertSame(2, $this->actingAs($user)->get(route('risk-assessments.dashboard'))->assertOk()->viewData('total'));
    }

    public function test_admin_can_configure_risk_levels(): void
    {
        $admin = $this->userWithRole('Admin');
        $risk = $this->makeRisk(['likelihood' => 3, 'impact' => 4]); // skor 12 = High
        $levels = RiskLevel::ordered()->keyBy('name');

        $input = fn (array $ranges) => ['levels' => collect($ranges)->mapWithKeys(fn ($range, $name) => [
            $levels[$name]->id => ['name' => $range[2] ?? $name, 'min_score' => $range[0], 'max_score' => $range[1]],
        ])->all()];

        $this->actingAs($admin)->get(route('risk-assessments.levels'))->assertOk()->assertSee('Pengaturan Risk Level');

        // Celah (skor 10–11 tidak tercakup) dan tumpang tindih ditolak
        $this->actingAs($admin)->put(route('risk-assessments.levels.update'), $input(['Extreme' => [17, 25], 'High' => [12, 16], 'Medium' => [5, 9], 'Low' => [1, 4]]))
            ->assertSessionHasErrors('levels');
        $this->actingAs($admin)->put(route('risk-assessments.levels.update'), $input(['Extreme' => [15, 25], 'High' => [10, 16], 'Medium' => [5, 9], 'Low' => [1, 4]]))
            ->assertSessionHasErrors('levels');
        $this->assertSame('High', $risk->fresh()->risk_level);

        // Matriks baru: skor 12 menjadi level tertinggi yang diganti namanya
        $this->actingAs($admin)->put(route('risk-assessments.levels.update'), $input(['Extreme' => [12, 25, 'Very High'], 'High' => [8, 11], 'Medium' => [4, 7], 'Low' => [1, 3]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('risk-assessments.levels'));

        $this->assertSame('Very High', $risk->fresh()->risk_level);
        $this->assertSame('Very High', RiskAssessment::levelForScore(12));
        $this->assertSame('Medium', RiskAssessment::levelForScore(4));
        $this->assertSame('Very High', $this->makeRisk(['likelihood' => 4, 'impact' => 3])->risk_level);
        $this->assertSame(1, AuditLog::where('action', 'risk.levels_updated')->count());

        $this->actingAs($this->userWithRole('Ketua Tim'))->put(route('risk-assessments.levels.update'), $input(['Extreme' => [17, 25], 'High' => [10, 16], 'Medium' => [5, 9], 'Low' => [1, 4]]))
            ->assertForbidden();
    }

    public function test_sidebar_order_submenu_and_search(): void
    {
        $this->seed(RiskAssessmentSeeder::class);
        $admin = $this->userWithRole('Admin');

        $html = $this->actingAs($admin)->get(route('dashboard'))->getContent();
        $menu = ['Dashboard', 'Risk Assessment', 'Annual Audit', 'Surat Perintah Tugas', 'Audit Program', 'Kertas Kerja Pemeriksaan',
            'Daftar Temuan Sementara', 'Laporan Audit', 'Recommendations', 'Follow Up', 'BATL',
            'Arsip &amp; Engagement', 'Audit Bank', 'Audit Engagement',
            'Alat Kerja', 'Documents', 'Reports', 'Kalender Kerja', 'Notifications',
            'Group Divisi', 'Direktorat'];
        $positions = array_map(fn ($label) => strpos($html, "<span class=\"sb-label\">{$label}") ?: strpos($html, "tracking-wider\">{$label}<"), $menu);
        $sorted = $positions;
        sort($sorted);
        $this->assertNotContains(false, $positions);
        $this->assertSame($sorted, $positions, 'Urutan sidebar: '.implode(', ', $menu));
        $this->assertStringNotContainsString('<span class="sb-label">Working Papers', $html);
        $this->assertStringNotContainsString('<span class="sb-label">Audit Findings', $html);

        // Submenu modul: Dashboard Risk, Risk Assessment List, Import Risk Assessment, Download Template
        $this->actingAs($admin)->get(route('risk-assessments.index'))
            ->assertSeeInOrder(['Dashboard Risk', 'Risk Assessment List', 'Import Risk Assessment', 'Download Template']);

        $this->actingAs($admin)->getJson(route('search', ['q' => 'ransomware']))
            ->assertOk()
            ->assertJsonFragment(['key' => 'risk']);
    }
}
