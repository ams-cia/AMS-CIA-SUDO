<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Support\Portal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Portal Audit Khusus (Riksus): login tersembunyi, batas menu, pemisahan data, dan alur SPT → KKP → Laporan. */
class RiksusPortalTest extends TestCase
{
    use RefreshDatabase;

    private const RIKSUS = ['portal' => Portal::RIKSUS];

    private User $pj;

    private User $penyelia;

    private User $ketua;

    private User $anggota;

    private User $regular;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pj = User::factory()->create(['first_name' => 'Budi', 'last_name' => 'PJ', 'riksus_access' => true]);
        $this->penyelia = User::factory()->create(['first_name' => 'Sari', 'last_name' => 'Penyelia', 'riksus_access' => true]);
        $this->ketua = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Ketua', 'riksus_access' => true]);
        $this->anggota = User::factory()->create(['first_name' => 'Sofyan', 'last_name' => 'Anggota', 'riksus_access' => true]);
        $this->regular = User::factory()->create(['first_name' => 'Tono', 'last_name' => 'Reguler']);
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
    }

    private function spt(string $nomor, string $portal, array $attributes = []): Spt
    {
        $spt = Spt::create($attributes + [
            'portal' => $portal,
            'nomor_surat' => $nomor, 'perihal' => "Perihal {$nomor}", 'tanggal_surat' => '2026-12-01', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);
        $spt->anggotaTim()->attach($this->anggota->id);

        return $spt;
    }

    public function test_hidden_login_admits_only_accounts_with_riksus_access(): void
    {
        config(['auth.password_login' => true]);

        $this->get(route('riksus.login'))->assertOk()->assertSee('Audit Khusus')->assertSee('Masuk dengan Microsoft Account');
        // Halaman Riksus tanpa login → halaman login Riksus
        $this->get(route('riksus.dashboard'))->assertRedirect(route('riksus.login'));

        // Akun tanpa Akses Riksus ditolak
        $this->post(route('riksus.login.store'), ['email' => $this->regular->email, 'password' => 'password'])
            ->assertRedirect(route('riksus.login'))->assertSessionHasErrors('riksus');
        $this->assertGuest();

        // Akun ber-Akses Riksus masuk mode Riksus; sesi Reguler yang sedang terbuka diakhiri
        $this->actingAs($this->regular);
        $this->post(route('riksus.login.store'), ['email' => $this->ketua->email, 'password' => 'password'])
            ->assertRedirect(route('riksus.dashboard'))->assertSessionHas('portal', Portal::RIKSUS);
        $this->assertAuthenticatedAs($this->ketua);

        // Keluar dari Riksus kembali ke halaman login Riksus
        $this->post(route('logout'))->assertRedirect(route('riksus.login'));
        $this->assertGuest();
    }

    public function test_riksus_mode_shows_red_portal_with_only_its_menus(): void
    {
        $html = $this->actingAs($this->ketua)->withSession(self::RIKSUS)->get(route('riksus.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('portal-riksus', $html);
        $this->assertStringContainsString(route('riksus.ioc.index'), $html);
        $this->assertStringContainsString(route('working-papers.index'), $html);
        $this->assertStringNotContainsString(route('audit-plans.index'), $html);
        $this->assertStringNotContainsString(route('findings.index'), $html);

        $this->get(route('riksus.ioc.index'))->assertOk()->assertSee('Menu IOC segera tersedia');
        $this->get(route('spt.index'))->assertOk()->assertSee('Buat SPT Audit Khusus')->assertDontSee('Pilih Annual Audit (Planned / In Progress)');
        // Menu Reguler tidak tersedia di mode Riksus
        foreach (['dashboard', 'audit-plans.index', 'audit-programs.index', 'findings.index', 'recommendations.index', 'audit-bank.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('riksus.dashboard'));
        }

        // Akses dicabut Super Admin: sesi Riksus langsung berakhir
        $this->ketua->forceFill(['riksus_access' => false])->save();
        $this->get(route('spt.index'))->assertRedirect(route('riksus.login'));
        $this->assertGuest();
    }

    public function test_regular_portal_is_unchanged_and_shortcut_button_only_for_riksus_accounts(): void
    {
        $html = $this->actingAs($this->regular)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('portal-riksus', $html);
        $this->assertStringNotContainsString('riksusEntry', $html);

        // Akun ber-Akses Riksus: tombol tersembunyi (muncul dengan Ctrl + Alt + K)
        $this->actingAs($this->ketua)->get(route('dashboard'))->assertOk()->assertSee('id="riksusEntryTemplate"', false);
    }

    public function test_riksus_and_regular_documents_never_mix(): void
    {
        $regular = $this->spt('ST-REG-001/2026', Portal::REGULER);
        $riksus = $this->spt('ST-RIKSUS-001/2026', Portal::RIKSUS);

        // Portal Reguler: SPT Riksus tidak tampil dan tidak dapat dibuka
        $this->actingAs($this->ketua)->get(route('spt.index'))->assertOk()->assertSee('ST-REG-001/2026')->assertDontSee('ST-RIKSUS-001/2026');
        $this->get(route('spt.show', $riksus))->assertNotFound();
        $this->getJson(route('search', ['q' => 'ST-RIKSUS']))->assertOk()->assertJsonPath('groups', []);

        // Portal Riksus: sebaliknya
        $this->withSession(self::RIKSUS)->get(route('spt.index'))->assertOk()->assertSee('ST-RIKSUS-001/2026')->assertDontSee('ST-REG-001/2026');
        $this->get(route('spt.show', $regular))->assertNotFound();
        $this->getJson(route('search', ['q' => 'ST-REG']))->assertOk()->assertJsonPath('groups', []);
        $this->getJson(route('search', ['q' => 'ST-RIKSUS']))->assertOk()->assertJsonPath('groups.0.key', 'spt');
    }

    public function test_riksus_audit_runs_from_spt_to_kkp_to_report_without_audit_program_or_dts(): void
    {
        $this->withSession(self::RIKSUS);

        // SPT Audit Khusus dibuat langsung (tanpa Annual Audit); tim hanya akun ber-Akses Riksus
        $payload = [
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-RIKSUS-001/2026', 'perihal' => 'Pemeriksaan Khusus Pengadaan',
            'tanggal_surat' => '2026-12-01', 'lokasi' => 'Tangerang', 'department_id' => $this->department->id,
            'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id, 'ketua_tim_id' => $this->ketua->id,
            'menimbang' => 'a. Indikasi.', 'mengingat' => 'a. IOC Review Bukti Awal.', 'memutuskan' => 'Melakukan Pemeriksaan Khusus.',
        ];
        $this->actingAs($this->penyelia)->get(route('spt.create'))->assertOk()->assertSee('ST-RIKSUS-')->assertDontSee('Tono Reguler');
        $this->post(route('spt.store'), $payload + ['anggota_ids' => [$this->regular->id]])->assertSessionHasErrors('anggota_ids.0');
        $this->post(route('spt.store'), $payload + ['anggota_ids' => [$this->anggota->id]])->assertSessionHasNoErrors()->assertRedirect(route('spt.index'));

        $spt = Spt::inPortal(Portal::RIKSUS)->sole();
        $this->assertSame(['DA-003SPT', null, 'REVIEW'], [$spt->tipe_spt, $spt->audit_plan_id, $spt->status]);
        // Notifikasi ke Penanggungjawab hanya tampil di portal Riksus
        $this->assertSame(Portal::RIKSUS, $this->pj->notifications()->sole()->data['portal']);
        $this->actingAs($this->pj)->withSession(['portal' => Portal::REGULER])->getJson(route('notifications.feed'))->assertJsonPath('unread_count', 0);
        $this->withSession(self::RIKSUS)->getJson(route('notifications.feed'))->assertJsonPath('unread_count', 1);

        // Disetujui Penanggungjawab → engagement Riksus untuk wadah KKP
        $this->post(route('spt.approve', $spt))->assertRedirect();
        $engagement = AuditEngagement::inPortal(Portal::RIKSUS)->sole();
        $this->assertSame($spt->id, $engagement->spt_id);

        // KKP dibuat langsung (tanpa Audit Program); Sasaran s.d. Teknik diisi di form
        $this->actingAs($this->anggota)->get(route('working-papers.create'))->assertOk()->assertSee('Sasaran &amp; Ruang Lingkup Pemeriksaan Khusus', false);
        $this->post(route('working-papers.store'), [
            'audit_engagement_id' => $engagement->id, 'area' => 'Pengadaan', 'prepared_date' => '2026-12-05',
            'sasaran_pemeriksaan' => 'Proses pengadaan barang 2026', 'tujuan' => 'Menguji indikasi mark-up',
            'sections' => [[
                'title' => 'Mark-up Harga Vendor', 'prepared_by' => $this->anggota->id,
                'kondisi' => 'Harga 30% di atas pasar.', 'kriteria' => 'SOP Pengadaan.', 'rekomendasi' => 'Agar dilakukan negosiasi ulang.',
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $paper = WorkingPaper::inPortal(Portal::RIKSUS)->sole();
        $this->assertSame(['Proses pengadaan barang 2026', 'Menguji indikasi mark-up'], [$paper->sasaran_pemeriksaan, $paper->tujuan]);

        // Judul KKP disetujui Ketua Tim → temuan langsung siap untuk Laporan (tanpa tahap DTS)
        $section = $paper->sections()->sole();
        $section->update(['review_status' => 'submitted', 'submitted_at' => now()]);
        $this->actingAs($this->ketua)->patch(route('working-papers.sections.review', [$paper, $section]), ['action' => 'approve'])
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'siap dituangkan ke Laporan Audit'));
        $finding = Finding::inPortal(Portal::RIKSUS)->sole();
        $this->assertSame('Persetujuan', $finding->dts_stage);
        $this->assertNotNull($finding->penyelia_approved_at);
        $this->assertSame([$finding->id], (new Lhp(['spt_id' => $spt->id]))->uraianFindings()->pluck('id')->all());

        // Penyelia menyusun Laporan Audit Riksus
        $this->actingAs($this->penyelia)->get(route('lhps.create'))->assertOk()->assertSee('Mark-up Harga Vendor');

        // Tidak ada yang bocor ke portal Reguler
        $this->withSession(['portal' => Portal::REGULER])->get(route('working-papers.index'))->assertOk()->assertDontSee($paper->wp_code);
        $this->assertSame(0, Spt::inPortal(Portal::REGULER)->count());
    }
}
