<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Summary\ExtractiveSummarizer;
use App\Services\Summary\KkpSectionSummarizer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

/** Ringkasan otomatis per bagian KKP: uraian hasil analisis + isi lampiran, tanpa server AI. */
class WorkingPaperSummaryTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $auditor;

    private AuditEngagement $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->lead = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Barus']);
        $this->auditor = User::factory()->create(['first_name' => 'Sofyan', 'last_name' => 'Irawan']);
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-006/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->lead->id, 'ketua_tim_id' => $this->lead->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->auditor->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'KKP',
        ]);
        $this->approveAuditProgram($this->engagement); // KKP dibuat setelah Audit Program disetujui
    }

    private function payload(array $section, array $overrides = []): array
    {
        return $overrides + [
            'audit_engagement_id' => $this->engagement->id,
            'area' => 'Account Payable',
            'prepared_date' => '2026-02-01',
            'sections' => [$section + ['title' => 'Pengujian Pembayaran Vendor']],
        ];
    }

    private function upload(string $name, string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function xlsx(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Rekap');
        $sheet->fromArray([['No', 'Vendor', 'Nilai'], [1, 'PT Angkasa', 1500000], [2, 'PT Bahari', 250000], [3, 'PT Cakra', 250000]]);
        $path = tempnam(sys_get_temp_dir(), 'kkp').'.xlsx';
        (new Xlsx($book))->save($path);

        return (string) file_get_contents($path);
    }

    private function docx(string $text): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kkp').'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return (string) file_get_contents($path);
    }

    public function test_summary_is_built_on_save_from_fields_and_every_attachment(): void
    {
        $kondisi = '<p>Ditemukan <strong>3 pembayaran ganda</strong> kepada vendor senilai Rp120 juta pada periode Januari 2026, lihat <a class="kkp-mention" href="#lampiran-new-1">@rekap.xlsx</a>.</p>'
            .'<p>Pembayaran ganda terjadi pada invoice yang diinput dua kali oleh petugas berbeda.</p>'
            .'<p>Seluruh pembayaran ganda tersebut belum dikembalikan oleh vendor sampai 15 Februari 2026.</p>'
            .'<p>Cuaca saat pemeriksaan cerah.</p>';

        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([
            'kriteria' => '<p>SOP Pembayaran Vendor mewajibkan pengecekan duplikasi invoice sebelum pembayaran.</p>',
            'kondisi' => $kondisi,
            'sebab' => '<ul><li>Kontrol duplikasi invoice belum aktif</li><li>Tidak ada rekonsiliasi bulanan</li></ul>',
            'akibat' => 'Perusahaan berpotensi rugi Rp120 juta.',
            'rekomendasi' => '<p>Aktifkan kontrol duplikasi invoice pada sistem ERP. Lakukan rekonsiliasi pembayaran vendor setiap bulan.</p>',
        ], [
            'attachments' => [
                $this->upload('rekap.xlsx', $this->xlsx()),
                $this->upload('memo.docx', $this->docx('Memo konfirmasi vendor menyatakan pengembalian dana Rp120 juta dilakukan paling lambat 30 Maret 2026.')),
                $this->upload('catatan.txt', "Catatan wawancara dengan Finance Controller.\nKontrol duplikasi belum aktif sejak migrasi sistem."),
                $this->upload('laporan.pdf', Pdf::loadHTML('<p>Laporan rekonsiliasi pembayaran vendor menunjukkan selisih 5% dari total tagihan.</p>')->output()),
                UploadedFile::fake()->image('foto.png'),
            ],
            'attachment_tokens' => ['new-1'],
        ]))->assertRedirect();

        $section = WorkingPaper::sole()->sections->sole();
        $summary = $section->ai_summary;
        $this->assertNotNull($section->ai_summary_at);
        $this->assertSame($this->auditor->id, $section->ai_summary_by);

        // Rangkuman deskriptif: alur temuan dirangkai menjadi paragraf (kutipan isi, tanpa tag HTML)
        $narrative = $summary['narrative'];
        $this->assertSame(KkpSectionSummarizer::VERSION, $summary['version']);
        $this->assertCount(4, $narrative);
        $this->assertStringStartsWith('Pemeriksaan ini mengacu pada kriteria bahwa SOP Pembayaran Vendor mewajibkan pengecekan duplikasi invoice sebelum pembayaran. '
            .'Hasil pemeriksaan menunjukkan bahwa ditemukan 3 pembayaran ganda kepada vendor senilai Rp120 juta pada periode Januari 2026, lihat @rekap.xlsx.', $narrative[0]);
        $this->assertStringNotContainsString('<', implode(' ', $narrative));
        $this->assertStringNotContainsString('Cuaca', implode(' ', $narrative));
        $this->assertSame('Sebab dirinci pada poin-poin di bawah. Akibatnya, perusahaan berpotensi rugi Rp120 juta.', $narrative[1]);
        $this->assertSame('Rekomendasi dirinci pada poin-poin di bawah.', $narrative[2]);
        $this->assertSame('Uraian Hasil konfirmasi belum diisi pada bagian ini.', $narrative[3]);

        // Poin per poin hanya untuk isi yang berupa rincian: daftar pada Sebab dan beberapa rekomendasi
        $lists = collect($summary['lists'])->pluck('items', 'field');
        $this->assertSame(['sebab', 'rekomendasi'], $lists->keys()->all());
        $this->assertSame(['Kontrol duplikasi invoice belum aktif', 'Tidak ada rekonsiliasi bulanan'], $lists['sebab']);
        $this->assertSame(['Aktifkan kontrol duplikasi invoice pada sistem ERP.', 'Lakukan rekonsiliasi pembayaran vendor setiap bulan.'], $lists['rekomendasi']);
        $this->assertSame(['Hasil konfirmasi'], $summary['missing']);
        $this->assertContains('Rp120 juta', $summary['figures']);
        $this->assertContains('15 Februari 2026', $summary['figures']);

        // Lampiran: semua file KKP, yang di-mention ditandai; dokumen dirangkum deskriptif, tabel dirinci per sheet
        $this->assertSame('KKP ini didukung 5 lampiran; 1 di antaranya dirujuk langsung pada uraian bagian ini (rekap.xlsx). Isi 1 lampiran tidak dapat dibaca otomatis.', $summary['files_intro']);
        $files = collect($summary['files'])->keyBy('name');
        $this->assertSame(['rekap.xlsx', 'memo.docx', 'catatan.txt', 'laporan.pdf', 'foto.png'], $files->keys()->all());
        $this->assertSame(['Uraian KONDISI'], $files['rekap.xlsx']['mentioned_in']);
        $this->assertSame([], $files['memo.docx']['mentioned_in']);
        $sheet = $files['rekap.xlsx']['sheets'][0];
        $this->assertSame(['Rekap', 3, ['No', 'Vendor', 'Nilai']], [$sheet['name'], $sheet['rows'], $sheet['headers']]);
        $this->assertSame([['column' => 'Nilai', 'sum' => 2000000]], $sheet['totals']);
        $this->assertNull($files['rekap.xlsx']['description']);
        $this->assertStringStartsWith('Memo konfirmasi vendor', $files['memo.docx']['description']);
        $this->assertContains('30 Maret 2026', $files['memo.docx']['figures']);
        $this->assertSame('Catatan wawancara dengan Finance Controller. Kontrol duplikasi belum aktif sejak migrasi sistem.', $files['catatan.txt']['description']);
        $this->assertStringContainsString('Laporan rekonsiliasi pembayaran vendor', $files['laporan.pdf']['description']);
        $this->assertContains('5%', $files['laporan.pdf']['figures']);
        $this->assertFalse($files['foto.png']['readable']);
        $this->assertStringContainsString('gambar', $files['foto.png']['note']);
    }

    public function test_summary_refreshes_only_when_content_changes_and_button_rebuilds_it(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['kondisi' => 'Ditemukan selisih stok gudang sebanyak 12 unit.']));
        $paper = WorkingPaper::sole();
        $section = $paper->sections->sole();
        $hash = $section->ai_summary_hash;

        // Simpan ulang tanpa perubahan: ringkasan tidak dibuat ulang
        $this->travel(10)->minutes();
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload(['id' => $section->id, 'kondisi' => 'Ditemukan selisih stok gudang sebanyak 12 unit.']));
        $this->assertSame($hash, $section->fresh()->ai_summary_hash);
        $this->assertTrue($section->ai_summary_at->equalTo($section->fresh()->ai_summary_at));

        // Isi berubah: ringkasan mengikuti
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload(['id' => $section->id, 'kondisi' => 'Ditemukan selisih stok gudang sebanyak 40 unit.']));
        $this->assertNotSame($hash, $section->fresh()->ai_summary_hash);
        $this->assertSame(['Hasil pemeriksaan menunjukkan bahwa ditemukan selisih stok gudang sebanyak 40 unit.', 'Uraian Kriteria, Sebab, Akibat, Hasil konfirmasi dan Rekomendasi belum diisi pada bagian ini.'], $section->fresh()->ai_summary['narrative']);

        // Form menampilkan panel & ringkasan tersimpan; halaman detail dan cetak tidak
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertOk()
            ->assertSee('Ringkasan Otomatis KKP')->assertSee('data-kkp-summary', false)->assertSee('40 unit');
        $this->actingAs($this->auditor)->get(route('working-papers.show', $paper))->assertOk()->assertDontSee('Ringkasan Otomatis');
        $this->actingAs($this->auditor)->get(route('working-papers.print', $paper))->assertOk()->assertDontSee('Ringkasan Otomatis');

        // Tombol "Buat Ulang": tim pemeriksaan (termasuk bukan penyusun bagian), bukan orang luar, bukan setelah Reviewed
        $section->forceFill(['ai_summary' => null, 'ai_summary_hash' => null])->save();
        $url = route('working-papers.sections.summary', [$paper, $section]);
        $this->actingAs(User::factory()->create())->postJson($url)->assertForbidden();
        $this->actingAs($this->lead)->postJson($url)->assertOk()
            ->assertJsonPath('summary.narrative.0', 'Hasil pemeriksaan menunjukkan bahwa ditemukan selisih stok gudang sebanyak 40 unit.')
            ->assertJsonPath('summary.files_intro', 'KKP ini belum memiliki lampiran.')
            ->assertJsonPath('summary.files', []);
        $this->assertSame($this->lead->id, $section->fresh()->ai_summary_by);

        $other = WorkingPaper::create(['wp_code' => 'KKP-2026-099', 'audit_engagement_id' => $this->engagement->id, 'title' => 'Lain', 'area' => 'x', 'prepared_date' => '2026-02-01', 'status' => 'In Progress']);
        $this->actingAs($this->lead)->postJson(route('working-papers.sections.summary', [$other, $section]))->assertNotFound();

        $paper->update(['status' => 'Reviewed']);
        $this->actingAs($this->auditor)->postJson($url)->assertForbidden();
    }

    public function test_extractive_summarizer_picks_key_sentences_and_figures(): void
    {
        $summarizer = new ExtractiveSummarizer;
        $text = "Pengujian dilakukan atas 50 sampel pembayaran vendor.\n"
            ."Dari 50 sampel pembayaran vendor, 3 pembayaran vendor tercatat ganda senilai Rp 120.500.000.\n"
            ."Hari itu hujan.\n"
            .'Tingkat kesalahan pembayaran vendor mencapai 6% per 31/12/2025.';

        $this->assertCount(2, $key = $summarizer->keySentences($text, 2));
        $this->assertStringContainsString('3 pembayaran vendor tercatat ganda', implode(' ', $key));
        $this->assertStringNotContainsString('hujan', implode(' ', $key));
        $this->assertSame(['Rp 120.500.000', '6%', '31/12/2025'], $summarizer->figures($text));
        $this->assertSame(['Satu kalimat pendek saja di sini.'], $summarizer->keySentences('Satu kalimat pendek saja di sini.', 2));
    }
}
