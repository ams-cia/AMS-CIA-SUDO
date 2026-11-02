<?php

namespace Tests\Feature;

use App\Http\Controllers\WorkingPaperController;
use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Support\SptText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SptDocumentTest extends TestCase
{
    use RefreshDatabase;

    private function makeSpt(string $type, array $overrides = []): Spt
    {
        $user = User::factory()->create();

        return Spt::create($overrides + [
            'tipe_spt' => $type,
            'nomor_surat' => "CITILINK/{$type}/001",
            'perihal' => 'Audit Uji',
            'tanggal_surat' => '2026-09-22',
            'lokasi' => 'Tangerang',
            'penanggungjawab_id' => $user->id,
            'menimbang' => 'Bahwa perlunya dilakukan Audit Tujuan Tertentu untuk memastikan kecukupan internal control dan mitigasi resiko.',
            'mengingat' => '1. Undang-Undang Republik Indonesia Nomor 19 tahun 2003 tentang Badan Usaha Milik Negara',
            'memutuskan' => "1. Melakukan Audit Tujuan Tertentu.\n2. Dengan waktu pelaksanaan tugas.\n3. Agar pemeriksaan ini berjalan lancar.",
            'status' => 'APPROVED',
        ]);
    }

    private function printAs(Spt $spt)
    {
        Role::findOrCreate('Admin');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        return $this->actingAs($admin)->get(route('spt.pdf', $spt));
    }

    public function test_desk_audit_uses_official_template(): void
    {
        $this->printAs($this->makeSpt('DA-002SPT'))
            ->assertOk()
            ->assertSee('images/logo-citilink.png', false)
            ->assertSee('KEPALA INTERNAL AUDIT')
            ->assertDontSee('DIREKTUR UTAMA')
            ->assertSee('<em>internal control</em>', false)
            // Memperhatikan satu butir tanpa penomoran "1." / "a."
            ->assertSee('<p class="spt-p">Undang-Undang Republik Indonesia', false)
            ->assertDontSee('<span class="spt-alpha-marker">', false)
            ->assertSee(str_repeat('.', 46).'</p>', false);
    }

    public function test_pkpt_keeps_its_signer_and_letter_list(): void
    {
        $this->printAs($this->makeSpt('DA-001SPT', [
            'mengingat' => "a. Undang-Undang BUMN\nb. Program Kerja Pengawasan Tahunan (PKPT)",
        ]))
            ->assertOk()
            ->assertSee('DIREKTUR UTAMA')
            ->assertDontSee('KEPALA INTERNAL AUDIT')
            ->assertSee('<span class="spt-alpha-marker">b.</span>', false);
    }

    public function test_special_audit_uses_official_template(): void
    {
        $this->printAs($this->makeSpt('DA-003SPT', [
            'menimbang' => "a. Bahwa berdasarkan indikasi maka dipandang perlu.\nb. Bahwa berdasarkan pertimbangan sebagaimana dimaksud dalam huruf a.",
            'mengingat' => "1. Undang-Undang BUMN\n2. IOC Review Bukti Awal Nomor 001 tentang Penelusuran",
        ]))
            ->assertOk()
            ->assertSee('images/logo-citilink.png', false)
            ->assertSee('DIREKTUR UTAMA')
            ->assertSee('<div class="spt-list-wide" data-section="menimbang"', false)
            ->assertSee('<span class="spt-alpha-marker">b.</span><span class="spt-alpha-text">IOC Review Bukti Awal', false)
            ->assertDontSee('KEPALA INTERNAL AUDIT');
    }

    public function test_team_names_are_written_as_name_then_employee_code(): void
    {
        $penyelia = User::factory()->create(['first_name' => 'Agata', 'last_name' => 'Rangga Pamungkas', 'employee_code' => '301878']);
        $anggota = User::factory()->create(['first_name' => 'Fenny', 'last_name' => 'Probowati', 'employee_code' => null]);

        foreach (['DA-001SPT', 'DA-002SPT', 'DA-003SPT'] as $type) {
            $spt = $this->makeSpt($type, ['nomor_surat' => "NO/{$type}", 'penyelia_id' => $penyelia->id]);
            $spt->anggotaTim()->sync([$anggota->id]);

            $this->printAs($spt)
                ->assertOk()
                ->assertSee('<td>Agata Rangga Pamungkas (301878)</td>', false)
                ->assertSee('<td>Fenny Probowati</td>', false)
                ->assertDontSee('[301878]');
        }
    }

    public function test_every_spt_type_has_an_official_layout(): void
    {
        foreach (['DA-001SPT', 'DA-002SPT', 'DA-003SPT'] as $type) {
            $this->assertNotNull((new Spt(['tipe_spt' => $type]))->officialLayout(), $type);
        }
        $this->assertSame('DA-001SPT', (new Spt)->documentType());
    }

    public function test_text_parser_and_inline_formatting(): void
    {
        $this->assertSame(['list' => false, 'items' => ['Undang-Undang BUMN']], SptText::parse('1. Undang-Undang BUMN'));
        $this->assertSame(['list' => true, 'items' => ['Satu', 'Dua']], SptText::parse("a. Satu\nb. Dua"));
        $this->assertSame(['list' => false, 'items' => ['Paragraf A', null, 'Paragraf B']], SptText::parse("Paragraf A\n\n\nParagraf B"));

        $this->assertSame('kecukupan <em>Internal Control</em> &amp; risiko', SptText::inline('kecukupan Internal Control & risiko'));
        $this->assertSame('&lt;b&gt;internalcontrol&lt;/b&gt;', SptText::inline('<b>internalcontrol</b>'));
    }

    public function test_ditugaskan_oleh_is_free_text_shown_on_signature_list_and_spt_info(): void
    {
        $admin = $this->admin();
        $penyelia = User::factory()->create();
        $department = Department::create(['name' => 'Divisi A', 'code' => 'A']);
        $payload = [
            'tipe_spt' => 'DA-001SPT', 'nomor_surat' => 'CITILINK/JKTDZQG/ST-009/2026', 'perihal' => 'Audit Operasional',
            'tanggal_surat' => '2026-10-09', 'lokasi' => 'Tangerang', 'department_id' => $department->id,
            'penanggungjawab_id' => $admin->id, 'penyelia_id' => $penyelia->id, 'ketua_tim_id' => $penyelia->id,
            'menimbang' => 'Bahwa perlu dilakukan pemeriksaan.', 'mengingat' => '1. Piagam Audit', 'memutuskan' => '1. Melakukan audit.',
        ];

        // Form: field teks bebas (bukan dropdown) pada semua tipe SPT
        foreach (['PKPT', 'Special Audit'] as $type) {
            $this->actingAs($admin)->get(route('spt.create', ['audit_plan' => $this->annualAudit($admin, $type)->id]))->assertOk()
                ->assertSee('Ditugaskan Oleh')->assertSee('type="text" name="ditugaskan_oleh"', false);
        }

        // Tanpa isian: tanda tangan tetap titik-titik, kolom daftar kosong
        $this->actingAs($admin)->post(route('spt.store'), ['audit_plan_id' => $this->annualAudit($admin)->id] + $payload)->assertRedirect(route('spt.index'));
        $spt = Spt::sole();
        $this->assertNull($spt->ditugaskan_oleh);
        $this->actingAs($admin)->get(route('spt.pdf', $spt))->assertOk()->assertSee(str_repeat('.', 38));

        // Diisi: nama langsung tampil di tanda tangan (menggantikan titik-titik) dan di daftar SPT
        $this->actingAs($admin)->put(route('spt.update', $spt), ['ditugaskan_oleh' => 'Dewa Kadek Rai'] + $payload)->assertRedirect();
        $this->assertSame('Dewa Kadek Rai', $spt->fresh()->ditugaskan_oleh);
        foreach (['spt.pdf', 'spt.show'] as $route) {
            $this->actingAs($admin)->get(route($route, $spt))->assertOk()
                ->assertSeeInOrder(['PT CITILINK INDONESIA', 'Dewa Kadek Rai', 'DIREKTUR UTAMA'])
                ->assertDontSee(str_repeat('.', 38));
        }
        $this->actingAs($admin)->get(route('spt.index'))->assertOk()->assertSeeInOrder(['Penyelia', 'Ditugaskan Oleh', 'Status', 'Dewa Kadek Rai']);
        $this->actingAs($admin)->get(route('spt.edit', $spt))->assertOk()->assertSee('value="Dewa Kadek Rai"', false);

        // Informasi SPT di modul lain (form KKP & Audit Program) ikut memuat "Ditugaskan Oleh"
        $engagement = AuditEngagement::create([
            'title' => 'Audit Operasional', 'department_id' => $department->id, 'spt_id' => $spt->id, 'lead_auditor_id' => $penyelia->id,
            'start_date' => '2026-10-09', 'end_date' => '2027-02-18', 'current_stage' => 'SPT',
        ]);
        $this->assertSame('Dewa Kadek Rai', WorkingPaperController::syncInfo($engagement->load('spt.anggotaTim', 'procedures'))['spt']['assigned_by']);
        // KKP dibuat Anggota Tim setelah Audit Program disetujui
        $anggota = User::factory()->create();
        $spt->anggotaTim()->attach($anggota->id);
        $this->approveAuditProgram($engagement);
        $this->actingAs($anggota)->get(route('working-papers.create', ['engagement' => $engagement->id]))->assertOk()->assertSee('Ditugaskan Oleh');
        $spt->update(['status' => 'APPROVED']); // Audit Program dibuat Ketua Tim setelah SPT disetujui
        AuditProcedure::query()->delete(); // satu SPT hanya satu Audit Program
        $this->actingAs($penyelia)->get(route('audit-programs.create', ['engagement' => $engagement->id]))->assertOk()->assertSee('Ditugaskan Oleh');
    }
}
