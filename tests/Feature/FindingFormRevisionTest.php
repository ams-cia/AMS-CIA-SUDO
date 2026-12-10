<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Finding;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\Constraints\SeeInOrder;
use Tests\TestCase;

/**
 * Form temuan sesuai template DTS revisi: lampiran per bagian, Audit Finding, Direktorat & Group Divisi (checklist),
 * Klasifikasi Temuan (Compliance / Process / Technology / People), Risk Rating, Potensi Exposure,
 * Rencana Tindak Lanjut, dan menu Audit Bank.
 */
class FindingFormRevisionTest extends TestCase
{
    use RefreshDatabase;

    private User $anggota;

    private User $admin;

    private Department $finance;

    private Directorate $financeDirectorate;

    private Department $it;

    private Department $hc;

    private AuditEngagement $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-29 09:00:00');
        Storage::fake(AuditDocument::FILE_DISK);

        $this->anggota = User::factory()->create(['first_name' => 'Lidya', 'last_name' => 'Laksmi']);
        $this->admin = $this->superAdmin(); // catat, ubah, dan hapus temuan hanya oleh Administrator
        $ketua = User::factory()->create();
        $penyelia = User::factory()->create();
        $pj = User::factory()->create();
        // Unit kerja Citilink tersedia dari migrasi sync_departments_with_citilink_units
        $unit = fn (string $code) => Department::where('code', $code)->firstOrFail();
        $this->finance = $unit('JKTWAQG');
        $this->financeDirectorate = Directorate::where('code', 'DF')->firstOrFail();
        $this->it = $unit('JKTIXQG');
        $this->hc = $unit('JKTIDQG');

        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-010/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $this->finance->id, 'penanggungjawab_id' => $pj->id, 'penyelia_id' => $penyelia->id, 'ketua_tim_id' => $ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->anggota->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Audit Treasury', 'department_id' => $this->finance->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $ketua->id, 'start_date' => '2026-02-01', 'end_date' => '2026-05-29', 'current_stage' => 'DTS',
        ]);
        $this->kkp($this->engagement); // 1 KKP = 1 DTS
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'audit_engagement_id' => $this->engagement->id,
            'department_id' => $this->finance->id,
            'audit_funding' => 'RKAP Internal Audit Group',
            'title' => 'Rekonsiliasi Bank Tidak Tepat Waktu',
            'severity' => 'HIGH',
            'pic' => 'Accounting Group Head',
            'assigned_to' => $this->anggota->id,
            'kondisi' => 'Rekonsiliasi terlambat 3 bulan.',
            'kriteria' => 'SOP Treasury.',
            'sebab' => 'Kurang SDM.',
            'akibat' => 'Selisih tidak terdeteksi.',
            'rekomendasi' => 'Lakukan rekonsiliasi bulanan.',
            'directorate_ids' => [$this->financeDirectorate->id, $this->itDirectorate()->id],
            'division_ids' => [$this->finance->id, $this->it->id, $this->hc->id],
            'classification' => 'Process',
            'potensi_exposure' => '125000000',
            'rencana_tindak_lanjut' => 'Menyusun jadwal rekonsiliasi bulanan.',
        ];
    }

    private function itDirectorate(): Directorate
    {
        return Directorate::where('code', 'DI')->firstOrFail();
    }

    public function test_form_shows_fields_in_revised_order(): void
    {
        $finding = $this->kkpFinding($this->engagement);
        $html = $this->actingAs($this->admin)->get(route('findings.edit', $finding))
            ->assertOk()
            ->assertSee('Audit Finding')
            ->assertSee('multipart/form-data', false)
            // I. Informasi Penugasan
            ->assertSeeInOrder(['I. Informasi Penugasan', 'No. Dokumen DTS', 'No. Surat Tugas', 'Periode Audit', 'Ketua Tim Audit', 'Anggota Tim Audit', 'Unit / Divisi Auditee'])
            ->assertSee('DTS-2026-001')
            ->getContent();

        // II. Daftar Temuan: 1. Judul, 2. Direktorat, 3. Group Divisi, 4. Klasifikasi, 5. Kondisi, 6. Kriteria, dst.
        $fields = str($html)->after('data-dts-fields')->toString();
        $this->assertStringContainsString('Kode Temuan', $fields);
        $this->assertThat([
            'Judul Temuan', 'Direktorat', 'Group Divisi', 'Klasifikasi Temuan', 'Compliance', 'Process', 'Technology', 'People',
            'Uraian Kondisi', 'Upload File Kondisi', 'Uraian Kriteria (sebutkan referensi SOP / Kebijakan / Peraturan)', 'Upload File Kriteria',
            'Uraian Sebab', 'Upload File Sebab', 'Uraian Akibat', 'Risk Rating', 'High', 'Medium', 'Low', 'Potensi Exposure (Rp)', 'Rekomendasi',
            'Unit / PIC Penanggung Jawab (Auditi)', 'Tanggapan Auditee (Substantif) saat Exit Meeting', 'Upload File Tanggapan Auditee',
            'Rencana Tindak Lanjut',
        ], new SeeInOrder($fields));
        // Target Waktu tidak lagi diisi di DTS (ditetapkan di Laporan / LHP)
        $this->assertStringNotContainsString('Target Waktu Penyelesaian', $fields);
        $this->assertStringNotContainsString('target_selesai', $html);
        // Risk Rating 4 tingkat: Extreme (nilai CRITICAL) / High / Medium / Low; field tambahan sudah tidak ada
        $this->assertStringContainsString('value="CRITICAL"', $fields);
        $this->assertStringContainsString('Extreme', $fields);
        $this->assertStringNotContainsString('name="additional_field"', $html);

        $form = $this->actingAs($this->admin)->get(route('findings.edit', $finding));
        // Direktorat dari master Direktorat (checklist); baris direktorat lama (nonaktif) tidak ditawarkan sebagai Group Divisi
        $this->assertTrue($form->viewData('directorates')->contains('code', 'DF'));
        $form->assertSee('Direktur Keuangan')
            ->assertDontSee('Finance Directorate (JKTDFQG)')
            ->assertSee('Process')
            ->assertDontSee('name="process"', false);
    }

    public function test_store_saves_new_fields_divisions_and_attachments_per_section(): void
    {
        $this->actingAs($this->admin)->put(route('findings.update', $this->kkpFinding($this->engagement)), $this->payload([
            'attachments' => [
                'kondisi' => [UploadedFile::fake()->create('rekon-jan.pdf', 100), UploadedFile::fake()->create('rekon-feb.pdf', 100)],
                'kriteria' => [UploadedFile::fake()->create('sop-treasury.pdf', 50)],
                'tanggapan_auditee' => [UploadedFile::fake()->create('tanggapan.docx', 20)],
            ],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $finding = Finding::sole();
        $this->assertSame('RKAP Internal Audit Group', $finding->audit_funding);
        // Direktorat utama = yang pertama dicentang; seluruh centang tersimpan
        $this->assertSame($this->financeDirectorate->id, $finding->directorate_id);
        $this->assertEqualsCanonicalizing([$this->financeDirectorate->id, $this->itDirectorate()->id], $finding->directorates->pluck('id')->all());
        $this->assertSame('Process', $finding->classification);
        $this->assertSame('Rp 125.000.000', $finding->exposure_label);
        $this->assertSame('Menyusun jadwal rekonsiliasi bulanan.', $finding->rencana_tindak_lanjut);
        $this->assertSame('Human Capital Management Group, Information Technology Group, Accounting Group', $finding->division_names);

        $this->assertSame(['kondisi' => 2, 'kriteria' => 1, 'tanggapan_auditee' => 1], $finding->attachments->countBy('finding_section')->all());
        $this->assertSame('Management Response', $finding->attachments->firstWhere('finding_section', 'tanggapan_auditee')->category);
        $this->assertCount(0, $finding->documents);
        $finding->attachments->each(fn ($d) => Storage::disk(AuditDocument::FILE_DISK)->assertExists($d->file_path));

        $this->actingAs($this->anggota)->get(route('findings.show', $finding))
            ->assertOk()
            ->assertSee('DF — Direktur Keuangan')
            ->assertSee('DI — ')
            ->assertSee('Human Capital Management Group, Information Technology Group, Accounting Group')
            ->assertSee('Rp 125.000.000')
            ->assertSee('rekon-feb.pdf')
            ->assertSee('tanggapan.docx');
    }

    public function test_update_removes_marked_attachments_and_adds_new_ones(): void
    {
        $this->actingAs($this->admin)->put(route('findings.update', $this->kkpFinding($this->engagement)), $this->payload([
            'attachments' => ['sebab' => [UploadedFile::fake()->create('lama.pdf', 10), UploadedFile::fake()->create('tetap.pdf', 10)]],
        ]));
        $finding = Finding::sole();
        $old = $finding->attachments->firstWhere('file_name', 'lama.pdf');

        $this->actingAs($this->admin)->get(route('findings.edit', $finding))->assertOk()->assertSee('lama.pdf');

        $this->actingAs($this->admin)->put(route('findings.update', $finding), $this->payload([
            'division_ids' => [$this->it->id],
            'directorate_ids' => [$this->itDirectorate()->id],
            'remove_attachments' => [$old->id],
            'attachments' => ['sebab' => [UploadedFile::fake()->create('baru.pdf', 10)]],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $finding->refresh()->load(['attachments', 'divisions']);
        $this->assertSame(['tetap.pdf', 'baru.pdf'], $finding->attachments->pluck('file_name')->all());
        $this->assertSame('Information Technology Group', $finding->division_names);
        $this->assertSame([$this->itDirectorate()->id], $finding->directorates()->pluck('directorates.id')->all());
        $this->assertSame($this->itDirectorate()->id, $finding->directorate_id);
        $this->assertDatabaseMissing('audit_documents', ['id' => $old->id]);
        Storage::disk(AuditDocument::FILE_DISK)->assertMissing($old->file_path);
        $this->assertSame('DTS diperbarui', last($finding->dts_history)['action']);
    }

    public function test_validation_rejects_unknown_options_and_wrong_unit_level(): void
    {
        $this->actingAs($this->admin)->put(route('findings.update', $this->kkpFinding($this->engagement)), $this->payload([
            'classification' => '',
            'audit_funding' => 'Dana Lain',
            'directorate_ids' => [999999],
            'severity' => 'URGENT', // hanya Extreme / High / Medium / Low
            'potensi_exposure' => 'seratus juta',
            // Group Divisi nonaktif (baris direktorat lama JKTDFQG) tidak dapat dipilih
            'division_ids' => [Department::where('code', 'JKTDFQG')->value('id')],
            'attachments' => ['akibat' => [UploadedFile::fake()->create('x.pdf', 10)], 'kondisi' => [UploadedFile::fake()->create('virus.exe', 10)]],
        ]))->assertSessionHasErrors(['classification', 'audit_funding', 'directorate_ids.0', 'severity', 'potensi_exposure', 'division_ids.0', 'attachments', 'attachments.kondisi.0']);

        $this->assertNull(Finding::sole()->audit_funding);
        $this->assertSame(0, AuditDocument::count());
    }

    public function test_legacy_critical_and_classifications_follow_template_options(): void
    {
        $this->actingAs($this->admin)->put(route('findings.update', $this->kkpFinding($this->engagement)), $this->payload());
        // Data lama: temuan lain dalam engagement yang sama
        $first = Finding::sole();
        foreach (['Temuan kedua', 'Temuan ketiga'] as $index => $title) {
            $first->replicate()->forceFill(['title' => $title, 'nomor_dts' => 'DTS-LAMA-'.($index + 2), 'working_paper_section_id' => null])->saveQuietly();
        }
        [$first, $second, $third] = Finding::orderBy('id')->get();
        // Data lama sebelum template DTS revisi
        $first->forceFill(['severity' => 'CRITICAL', 'classification' => 'Ketidakpatuhan terhadap Ketentuan / SOP'])->saveQuietly();
        $second->forceFill(['classification' => 'Kerugian Perusahaan'])->saveQuietly();
        $third->forceFill(['classification' => 'Klasifikasi tak dikenal'])->saveQuietly();
        $recommendation = $first->recommendations()->create(['rec_code' => 'REC-2026-901', 'recommendation' => 'Uji', 'priority' => 'Critical', 'pic' => 'PIC', 'target_date' => '2026-12-31']);

        (require database_path('migrations/2026_11_10_000002_normalize_findings_to_dts_template_options.php'))->up();

        $this->assertSame(['HIGH', 'Compliance'], [$first->fresh()->severity, $first->fresh()->classification]);
        $this->assertSame(['Process', 'Process'], [$second->fresh()->classification, $third->fresh()->classification]);
        $this->assertSame('High', $recommendation->fresh()->priority);

        // Klasifikasi lama tidak lagi diterima saat mengubah temuan
        $this->actingAs($this->admin)->put(route('findings.update', $second), $this->payload(['classification' => 'Kerugian Perusahaan']))
            ->assertSessionHasErrors('classification');
    }

    public function test_deleting_draft_removes_its_attachments(): void
    {
        $this->actingAs($this->admin)->put(route('findings.update', $this->kkpFinding($this->engagement)), $this->payload([
            'attachments' => ['kondisi' => [UploadedFile::fake()->create('bukti.pdf', 10)]],
        ]));
        $finding = Finding::sole();
        $path = $finding->attachments->first()->file_path;

        $this->actingAs($this->admin)->delete(route('findings.destroy', $finding))->assertRedirect(route('findings.index'));

        $this->assertSame(0, AuditDocument::count());
        Storage::disk(AuditDocument::FILE_DISK)->assertMissing($path);
    }

    public function test_bank_temuan_lists_findings_with_classification_and_units(): void
    {
        $this->actingAs($this->admin)->put(route('findings.update', $this->kkpFinding($this->engagement)), $this->payload([
            'attachments' => ['kondisi' => [UploadedFile::fake()->create('bukti.pdf', 10)]],
        ]));

        $response = $this->actingAs($this->anggota)->get(route('findings.bank'));
        $response->assertOk()->assertSee('Bank Temuan')->assertSee('Semua Direktorat')->assertSee('Semua Audit Finding');

        $row = $response->viewData('rows')->sole();
        $this->assertSame('Rekonsiliasi Bank Tidak Tepat Waktu', $row['title']);
        $this->assertSame('2026', $row['year']);
        $this->assertStringContainsString('DF — Direktur Keuangan', $row['directorate']);
        $this->assertEqualsCanonicalizing([(string) $this->financeDirectorate->id, (string) $this->itDirectorate()->id], $row['directorate_ids']);
        $this->assertEqualsCanonicalizing([(string) $this->finance->id, (string) $this->it->id, (string) $this->hc->id], $row['division_ids']);
        $this->assertSame('Process', $row['classification']);
        $this->assertSame(1, $row['attachments']);
        $this->assertSame(1, $response->viewData('byClassification')['Process']);

        $this->actingAs($this->anggota)->get(route('dashboard'))->assertSee(route('audit-bank.index'));
    }
}
