<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditLog;
use App\Models\BankDocument;
use App\Models\BankDocumentCategory;
use App\Models\BankDocumentVersion;
use App\Models\Batl;
use App\Models\Department;
use App\Models\Exsum;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditBankTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ketua;

    private User $anggota;

    private User $outsider;

    private Spt $spt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->admin = $this->admin();
        $this->ketua = User::factory()->create();
        $this->anggota = User::factory()->create();
        $this->outsider = User::factory()->create();
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);

        $this->spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-010/2025', 'perihal' => 'Audit Pengadaan', 'tanggal_surat' => '2025-03-10',
            'tanggal_mulai' => '2025-03-17', 'tanggal_selesai' => '2025-06-30', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->admin->id, 'ketua_tim_id' => $this->ketua->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED', 'created_by' => $this->admin->id,
        ]);
        $this->spt->anggotaTim()->attach($this->anggota->id);
    }

    private function category(string $code): BankDocumentCategory
    {
        return BankDocumentCategory::where('code', $code)->firstOrFail();
    }

    private function upload(User $user, string $code, string $file = 'kkp-final.pdf', string $mime = 'application/pdf', int $kb = 120)
    {
        return $this->actingAs($user)->post(route('audit-bank.documents.store', $this->spt), [
            'category_id' => $this->category($code)->id,
            'title' => "{$code} Audit Pengadaan",
            'description' => 'Dokumen final.',
            'file' => UploadedFile::fake()->create($file, $kb, $mime),
        ]);
    }

    public function test_categories_are_seeded_with_fixed_names(): void
    {
        $this->assertSame(['KKP', 'DTS', 'LHP', 'Exsum', 'MTL', 'BATL'], BankDocumentCategory::audit()->ordered()->pluck('name')->all());
        $this->assertSame(['SOP', 'Manual', 'Dokumen Pendukung Lainnya'], BankDocumentCategory::supporting()->ordered()->pluck('name')->all());
    }

    public function test_index_lists_approved_spts_with_completeness(): void
    {
        Spt::create([
            'nomor_surat' => 'DRAFT-001', 'perihal' => 'Masih Review', 'tanggal_surat' => '2026-01-10', 'lokasi' => '-',
            'penanggungjawab_id' => $this->admin->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);
        // Dokumen audit terhubung dari menunya: KKP & DTS (engagement SPT), Laporan Audit disetujui (LHP & Exsum), BATL;
        // MTL (menu Follow Up = temuan yang memiliki rekomendasi) belum ada
        $engagement = AuditEngagement::create([
            'title' => 'Audit Pengadaan', 'department_id' => $this->spt->department_id, 'spt_id' => $this->spt->id,
            'start_date' => '2025-03-17', 'end_date' => '2025-06-30', 'current_stage' => 'KKP',
        ]);
        $this->kkp($engagement, 'KKP-2025-001');
        $finding = $this->kkpFinding($engagement, ['title' => 'Vendor tidak terdaftar']);
        $finding->forceFill(['rekomendasi' => null])->saveQuietly();
        $lhp = Lhp::create(['nomor_lhp' => 'LHP/IA/2025/001', 'tanggal_lhp' => '2025-07-01', 'spt_id' => $this->spt->id, 'judul_lhp' => 'LHP Pengadaan', 'status' => 'APPROVED']);
        // Exsum = dokumen EXSUM (PKPT) dari menu Laporan Audit
        Exsum::create(['lhp_id' => $lhp->id, 'spt_id' => $this->spt->id, 'nomor' => 'CITILINK/JKTDA/SUM-001/2025', 'tanggal' => '2025-07-05', 'perihal' => 'LHP Pengadaan', 'status' => 'FINAL']);
        Batl::create(['nomor_batl' => 'BATL/IA/2025/001', 'tanggal_batl' => '2025-08-01', 'spt_id' => $this->spt->id, 'judul_batl' => 'BATL Pengadaan']);
        $this->upload($this->admin, 'SOP')->assertSessionHasNoErrors();

        $response = $this->actingAs($this->outsider)->get(route('audit-bank.index'));
        $response->assertOk()->assertSee('Audit Bank')->assertSee('Cari nomor SPT atau judul audit...');

        $row = $response->viewData('rows')->sole();
        $this->assertSame($this->spt->nomor_surat, $row['nomor']);
        $this->assertSame('2025', $row['year']);
        $this->assertSame(5, $row['available']);
        $this->assertSame(6, $row['total']);
        $this->assertSame(83.33, $row['percent']);
        $this->assertSame(['MTL'], $row['missing']);
        $this->assertSame(1, $row['supporting']);

        $this->actingAs($this->outsider)->get(route('audit-bank.show', $this->spt))
            ->assertOk()->assertSee('5 dari 6 dokumen tersedia (83,33%)')->assertSee('Data Pendukung')
            // Nama di luar SPT: kelengkapan & BATL terlihat, isi KKP / DTS / LHP / Exsum tidak
            ->assertDontSee('KKP-2025-001')->assertDontSee('Vendor tidak terdaftar')->assertDontSee('LHP Pengadaan')->assertDontSee('Buka menu Laporan Audit')
            ->assertSee('Terbatas')->assertSee('Hanya dapat dibuka oleh nama yang ada di SPT ini')
            ->assertSee('BATL/IA/2025/001')->assertSee('Dokumen Pendukung Lainnya');
        $this->actingAs($this->anggota)->get(route('audit-bank.show', $this->spt))->assertOk()
            ->assertSee('KKP-2025-001')->assertSee('Vendor tidak terdaftar')->assertSee('Executive Summary — LHP Pengadaan')->assertDontSee('Terbatas');

        // Rekomendasi diisi → tampil di Follow Up (MTL) → kelengkapan 6/6, VIEW menuju menu Follow Up
        $finding->forceFill(['rekomendasi' => 'Perbarui daftar vendor.', 'status' => 'DTS_ISSUED'])->saveQuietly();
        $this->actingAs($this->anggota)->get(route('audit-bank.show', $this->spt))
            ->assertSee('6 dari 6 dokumen tersedia (100,00%)')
            ->assertSee(route('tindak-lanjut.index', ['q' => $finding->nomor_dts]), false)
            ->assertSee('Buka menu Follow Up (MTL)')->assertSee('Buka menu Laporan Audit');
        $this->actingAs($this->outsider)->get(route('tindak-lanjut.index', ['q' => $finding->nomor_dts]))->assertOk()->assertSee('Vendor tidak terdaftar');
    }

    public function test_every_logged_in_user_can_upload_supporting_documents(): void
    {
        $this->upload($this->admin, 'SOP', 'kkp-final.pdf')->assertRedirect()->assertSessionHasNoErrors();
        $this->upload($this->ketua, 'MANUAL')->assertRedirect()->assertSessionHasNoErrors();
        $this->upload($this->anggota, 'LAINNYA', 'notulen.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')->assertSessionHasNoErrors();
        $this->upload($this->outsider, 'SOP', 'sop-umum.pdf')->assertRedirect()->assertSessionHasNoErrors();

        // Dokumen audit tidak diunggah: terhubung otomatis dari menunya
        $this->upload($this->admin, 'KKP')->assertSessionHasErrors('category_id');

        $this->assertSame(4, BankDocument::count());
        $version = BankDocument::first()->currentVersion;
        Storage::disk('local')->assertExists($version->file_path);
        $this->assertStringStartsWith('audit-bank/'.$this->spt->id.'/', $version->file_path);
        $this->assertSame('kkp-final.pdf', $version->file_name);
        $this->assertSame(1, $version->version_no);

        $this->post(route('logout'));
        $this->get(route('audit-bank.files.show', $version))->assertRedirect(route('login'));
    }

    public function test_signed_spt_thumbnail_opens_popup_for_every_user(): void
    {
        $this->actingAs($this->outsider)->get(route('audit-bank.show', $this->spt))
            ->assertOk()->assertSee('SPT bertanda tangan belum diunggah di menu SPT.');

        $path = UploadedFile::fake()->create('spt-ttd.pdf', 50, 'application/pdf')->storeAs('spt-signed', 'contoh.pdf', 'local');
        $this->spt->forceFill(['signed_file_path' => $path, 'signed_file_name' => 'SPT TTD.pdf', 'signed_uploaded_at' => now()])->saveQuietly();

        $response = $this->actingAs($this->outsider)->get(route('audit-bank.show', $this->spt))->assertOk()
            ->assertSee('amsPdfFirstPage', false)->assertSee('Buka SPT bertanda tangan');
        $this->assertSame('pdf', $response->viewData('signedFile')['kind']);
        $this->assertSame('SPT TTD.pdf', $response->viewData('signedFile')['name']);
        $this->assertSame(route('spt.signed', $this->spt), $response->viewData('signedFile')['url']);
        $this->actingAs($this->outsider)->get(route('spt.signed', $this->spt))->assertOk();
    }

    public function test_upload_validates_type_and_size_on_the_server(): void
    {
        $this->upload($this->admin, 'SOP', 'script.php', 'application/x-php')->assertSessionHasErrors('file');
        $this->upload($this->admin, 'SOP', 'besar.pdf', 'application/pdf', 50000)->assertSessionHasErrors('file');
        $this->upload($this->admin, 'SOP', 'palsu.pdf', 'application/x-msdownload')->assertSessionHasErrors('file');
        $this->assertSame(0, BankDocument::count());
    }

    public function test_replace_keeps_previous_version_and_allows_activating_it(): void
    {
        $this->upload($this->admin, 'SOP', 'lhp-v1.pdf');
        $document = BankDocument::sole();
        $first = $document->currentVersion;

        $this->actingAs($this->ketua)->post(route('audit-bank.documents.versions.store', $document), [
            'note' => 'Revisi setelah tanggapan auditee',
            'file' => UploadedFile::fake()->create('lhp-v2.pdf', 80, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertSame(2, $document->currentVersion->version_no);
        $this->assertSame('Revisi setelah tanggapan auditee', $document->currentVersion->note);
        $this->assertSame(2, $document->versions()->count());
        Storage::disk('local')->assertExists($first->file_path);

        $this->actingAs($this->ketua)->patch(route('audit-bank.documents.versions.activate', [$document, $first]))->assertSessionHasNoErrors();
        $this->assertSame($first->id, $document->fresh()->current_version_id);

        $this->actingAs($this->outsider)->patch(route('audit-bank.documents.versions.activate', [$document, $first]))->assertSessionHasNoErrors();
    }

    public function test_preview_and_download_are_logged(): void
    {
        $this->upload($this->admin, 'SOP');
        $version = BankDocumentVersion::sole();

        $this->actingAs($this->outsider)->get(route('audit-bank.files.show', $version))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->outsider)->get(route('audit-bank.files.show', $version).'?download=1')
            ->assertOk()->assertDownload('kkp-final.pdf');

        $actions = AuditLog::orderBy('id')->pluck('action')->all();
        $this->assertSame(['audit_bank.upload', 'audit_bank.preview', 'audit_bank.download'], $actions);
        $this->assertSame((string) $this->spt->id, AuditLog::latest('id')->first()->changes['spt_id']);

        $logs = $this->actingAs($this->admin)->get(route('audit-bank.show', $this->spt))->viewData('logs');
        $this->assertCount(3, $logs);
    }

    public function test_archive_and_restore_document(): void
    {
        $this->upload($this->admin, 'MANUAL');
        $document = BankDocument::sole();

        $this->actingAs($this->outsider)->patch(route('audit-bank.documents.archive', $document))->assertSessionHasNoErrors();
        $this->assertNotNull($document->fresh()->archived_at);
        Storage::disk('local')->assertExists($document->currentVersion->file_path);

        $this->actingAs($this->admin)->patch(route('audit-bank.documents.restore', $document))->assertSessionHasNoErrors();
        $this->assertNull($document->fresh()->archived_at);
    }

    public function test_supporting_document_can_be_moved_to_another_supporting_category(): void
    {
        $this->upload($this->outsider, 'LAINNYA', 'sop-salah.pdf');
        $document = BankDocument::sole();
        $versionId = $document->current_version_id;

        $this->actingAs($this->outsider)->get(route('audit-bank.show', $this->spt))->assertOk()
            ->assertSee('data-bank-move', false)->assertSee('Pindah Kategori Dokumen');

        // Tujuan tidak valid: kategori yang sama, kategori dokumen audit
        $this->actingAs($this->outsider)->patch(route('audit-bank.documents.move', $document), ['category_id' => $this->category('LAINNYA')->id])->assertSessionHasErrors('category_id');
        $this->actingAs($this->outsider)->patch(route('audit-bank.documents.move', $document), ['category_id' => $this->category('KKP')->id])->assertSessionHasErrors('category_id');

        $this->actingAs($this->outsider)->patch(route('audit-bank.documents.move', $document), ['category_id' => $this->category('SOP')->id])->assertSessionHasNoErrors();
        $document->refresh();
        $this->assertSame($this->category('SOP')->id, $document->category_id);
        $this->assertSame($versionId, $document->current_version_id); // file & versi tetap
        $log = AuditLog::where('action', 'audit_bank.move')->sole();
        $this->assertSame(['Kategori', 'Dokumen Pendukung Lainnya', 'SOP'], [$log->changes['field'], $log->changes['from'], $log->changes['to']]);
        $this->actingAs($this->admin)->get(route('audit-bank.show', $this->spt))->assertSee('Memindahkan dokumen ke kategori lain');

        // Dokumen diarsipkan tidak dapat dipindahkan
        $this->actingAs($this->admin)->patch(route('audit-bank.documents.archive', $document));
        $this->actingAs($this->admin)->patch(route('audit-bank.documents.move', $document), ['category_id' => $this->category('MANUAL')->id])->assertStatus(422);
    }

    public function test_spt_description_and_archive_are_admin_only(): void
    {
        $this->actingAs($this->ketua)->patch(route('audit-bank.update', $this->spt), ['description' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->patch(route('audit-bank.update', $this->spt), ['description' => 'Audit pengadaan 2025.'])->assertSessionHasNoErrors();
        $this->assertSame('Audit pengadaan 2025.', $this->spt->bankProfile->description);

        $this->actingAs($this->admin)->patch(route('audit-bank.archive', $this->spt));
        $this->assertNotNull($this->spt->fresh()->bankProfile->archived_at);
        $this->assertTrue($this->actingAs($this->admin)->get(route('audit-bank.index'))->viewData('rows')->sole()['archived']);

        // SPT diarsipkan: dokumen tidak dapat diubah
        $this->upload($this->admin, 'SOP')->assertStatus(422);

        $this->actingAs($this->admin)->patch(route('audit-bank.restore', $this->spt));
        $this->assertNull($this->spt->fresh()->bankProfile->archived_at);
    }

    public function test_admin_manages_categories_and_required_flag_changes_completeness(): void
    {
        $this->actingAs($this->ketua)->get(route('audit-bank.categories.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('audit-bank.categories.index'))->assertOk()->assertSee('Tambah Kategori');

        $this->actingAs($this->admin)->post(route('audit-bank.categories.store'), ['group' => 'supporting', 'name' => 'Kebijakan'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('audit-bank.categories.store'), ['group' => 'audit', 'name' => 'Memo'])->assertSessionHasErrors('group');
        $this->assertTrue(BankDocumentCategory::where('name', 'Kebijakan')->where('group', 'supporting')->exists());

        $exsum = $this->category('EXSUM');
        $this->actingAs($this->admin)->put(route('audit-bank.categories.update', $exsum), ['name' => 'Ringkasan', 'is_active' => 1])->assertSessionHasNoErrors();
        $exsum->refresh();
        $this->assertSame('Exsum', $exsum->name);   // nama kategori inti tidak berubah
        $this->assertFalse($exsum->is_required);

        $row = $this->actingAs($this->admin)->get(route('audit-bank.index'))->viewData('rows')->sole();
        $this->assertSame(5, $row['total']);
    }

    public function test_bank_temuan_moved_to_dts_menu(): void
    {
        $this->actingAs($this->outsider)->get(route('findings.bank'))->assertOk()->assertSee('Bank Temuan')->assertSee('Semua Direktorat');
        $this->actingAs($this->outsider)->get(route('findings.index'))->assertOk()->assertSee(route('findings.bank'));
    }
}
