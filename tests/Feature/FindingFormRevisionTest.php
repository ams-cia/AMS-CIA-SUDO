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
use Tests\TestCase;

/**
 * Revisi form temuan: lampiran per bagian, Audit Finding, Risk Level, Direktorat, Divisi (multi),
 * Klasifikasi Temuan, field tambahan, dan menu Audit Bank.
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
        $this->admin = $this->admin(); // catat, ubah, dan hapus temuan hanya oleh Administrator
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
            'directorate_id' => $this->financeDirectorate->id,
            'division_ids' => [$this->finance->id, $this->it->id, $this->hc->id],
            'classification' => 'Kelemahan Sistem Pengendalian Intern',
            'additional_field' => 'Catatan tambahan.',
        ];
    }

    public function test_form_shows_fields_in_revised_order(): void
    {
        $this->actingAs($this->admin)->get(route('findings.create', ['engagement' => $this->engagement->id]))
            ->assertOk()
            ->assertSee('Audit Finding')
            ->assertSee('multipart/form-data', false)
            ->assertSeeInOrder([
                'Uraian KONDISI', 'Upload File Kondisi', 'Uraian KRITERIA', 'Upload File Kriteria', 'Uraian SEBAB', 'Upload File Sebab',
                'Risk Level', 'REKOMENDASI', 'Direktorat', 'Group Divisi Terkait', 'Klasifikasi Temuan', 'Field Tambahan',
                'KOMENTAR PEJABAT', 'Upload File Komentar Pejabat', 'TARGET WAKTU',
            ])
            // Direktorat dari master Direktorat; baris direktorat lama (nonaktif) tidak ditawarkan sebagai Group Divisi
            ->assertSee('DF — Direktur Keuangan')
            ->assertDontSee('Finance Directorate (JKTDFQG)')
            ->assertSee('Kelemahan Sistem Pengendalian Intern')
            ->assertDontSee('name="process"', false);
    }

    public function test_store_saves_new_fields_divisions_and_attachments_per_section(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload([
            'attachments' => [
                'kondisi' => [UploadedFile::fake()->create('rekon-jan.pdf', 100), UploadedFile::fake()->create('rekon-feb.pdf', 100)],
                'kriteria' => [UploadedFile::fake()->create('sop-treasury.pdf', 50)],
                'tanggapan_auditee' => [UploadedFile::fake()->create('tanggapan.docx', 20)],
            ],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $finding = Finding::sole();
        $this->assertSame('RKAP Internal Audit Group', $finding->audit_funding);
        $this->assertSame($this->financeDirectorate->id, $finding->directorate_id);
        $this->assertSame('Kelemahan Sistem Pengendalian Intern', $finding->classification);
        $this->assertSame('Catatan tambahan.', $finding->additional_field);
        $this->assertSame('Human Capital Management Group, Information Technology Group, Accounting Group', $finding->division_names);

        $this->assertSame(['kondisi' => 2, 'kriteria' => 1, 'tanggapan_auditee' => 1], $finding->attachments->countBy('finding_section')->all());
        $this->assertSame('Management Response', $finding->attachments->firstWhere('finding_section', 'tanggapan_auditee')->category);
        $this->assertCount(0, $finding->documents);
        $finding->attachments->each(fn ($d) => Storage::disk(AuditDocument::FILE_DISK)->assertExists($d->file_path));

        $this->actingAs($this->anggota)->get(route('findings.show', $finding))
            ->assertOk()
            ->assertSee('DF — Direktur Keuangan')
            ->assertSee('Human Capital Management Group, Information Technology Group, Accounting Group')
            ->assertSee('rekon-feb.pdf')
            ->assertSee('tanggapan.docx');
    }

    public function test_update_removes_marked_attachments_and_adds_new_ones(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload([
            'attachments' => ['sebab' => [UploadedFile::fake()->create('lama.pdf', 10), UploadedFile::fake()->create('tetap.pdf', 10)]],
        ]));
        $finding = Finding::sole();
        $old = $finding->attachments->firstWhere('file_name', 'lama.pdf');

        $this->actingAs($this->admin)->get(route('findings.edit', $finding))->assertOk()->assertSee('lama.pdf');

        $this->actingAs($this->admin)->put(route('findings.update', $finding), $this->payload([
            'division_ids' => [$this->it->id],
            'remove_attachments' => [$old->id],
            'attachments' => ['sebab' => [UploadedFile::fake()->create('baru.pdf', 10)]],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $finding->refresh()->load(['attachments', 'divisions']);
        $this->assertSame(['tetap.pdf', 'baru.pdf'], $finding->attachments->pluck('file_name')->all());
        $this->assertSame('Information Technology Group', $finding->division_names);
        $this->assertDatabaseMissing('audit_documents', ['id' => $old->id]);
        Storage::disk(AuditDocument::FILE_DISK)->assertMissing($old->file_path);
        $this->assertSame('DTS diperbarui', last($finding->dts_history)['action']);
    }

    public function test_validation_rejects_unknown_options_and_wrong_unit_level(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload([
            'classification' => '',
            'audit_funding' => 'Dana Lain',
            'directorate_id' => 999999,
            // Group Divisi nonaktif (baris direktorat lama JKTDFQG) tidak dapat dipilih
            'division_ids' => [Department::where('code', 'JKTDFQG')->value('id')],
            'attachments' => ['akibat' => [UploadedFile::fake()->create('x.pdf', 10)], 'kondisi' => [UploadedFile::fake()->create('virus.exe', 10)]],
        ]))->assertSessionHasErrors(['classification', 'audit_funding', 'directorate_id', 'division_ids.0', 'attachments', 'attachments.kondisi.0']);

        $this->assertSame(0, Finding::count());
        $this->assertSame(0, AuditDocument::count());
    }

    public function test_deleting_draft_removes_its_attachments(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload([
            'attachments' => ['kondisi' => [UploadedFile::fake()->create('bukti.pdf', 10)]],
        ]));
        $finding = Finding::sole();
        $path = $finding->attachments->first()->file_path;

        $this->actingAs($this->admin)->delete(route('findings.destroy', $finding))->assertRedirect(route('findings.index'));

        $this->assertSame(0, AuditDocument::count());
        Storage::disk(AuditDocument::FILE_DISK)->assertMissing($path);
    }

    public function test_audit_bank_lists_findings_with_classification_and_units(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload([
            'attachments' => ['kondisi' => [UploadedFile::fake()->create('bukti.pdf', 10)]],
        ]));

        $response = $this->actingAs($this->anggota)->get(route('audit-bank.index'));
        $response->assertOk()->assertSee('Audit Bank')->assertSee('Semua Direktorat')->assertSee('Semua Audit Finding');

        $row = $response->viewData('rows')->sole();
        $this->assertSame('Rekonsiliasi Bank Tidak Tepat Waktu', $row['title']);
        $this->assertSame('2026', $row['year']);
        $this->assertSame('DF — Direktur Keuangan', $row['directorate']);
        $this->assertSame((string) $this->financeDirectorate->id, $row['directorate_id']);
        $this->assertEqualsCanonicalizing([(string) $this->finance->id, (string) $this->it->id, (string) $this->hc->id], $row['division_ids']);
        $this->assertSame('Kelemahan Sistem Pengendalian Intern', $row['classification']);
        $this->assertSame(1, $row['attachments']);
        $this->assertSame(1, $response->viewData('byClassification')['Kelemahan Sistem Pengendalian Intern']);

        $this->actingAs($this->anggota)->get(route('dashboard'))->assertSee(route('audit-bank.index'));
    }
}
