<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\DocumentFormat;
use App\Models\DocumentFormatActivation;
use App\Models\Spt;
use App\Models\User;
use App\Support\Formats\DocumentFormats;
use App\Support\Formats\Renderer;
use App\Support\Formats\Sanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Backend · Perubahan Format Surat: draft → edit → aktif → front end ikut berubah; dokumen yang sudah disetujui tetap. */
class DocumentFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        DocumentFormats::flush();
        $this->superAdmin = $this->superAdmin();
    }

    private function procedure(array $attributes = []): AuditProcedure
    {
        $department = Department::firstOrFail();
        $users = User::factory()->count(3)->create();
        $spt = Spt::create([
            'nomor_surat' => 'UJI/ST-'.(Spt::count() + 1).'/2026', 'perihal' => 'Audit Uji', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang', 'tipe_spt' => 'DA-001SPT',
            'department_id' => $department->id, 'penanggungjawab_id' => $users[0]->id, 'penyelia_id' => $users[1]->id, 'ketua_tim_id' => $users[2]->id,
            'menimbang' => "1. Bahwa perlu.\n2. Bahwa wajib.", 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);
        $engagement = AuditEngagement::create(['title' => 'Audit Uji', 'department_id' => $department->id, 'spt_id' => $spt->id, 'lead_auditor_id' => $users[2]->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29']);

        return AuditProcedure::create($attributes + ['audit_engagement_id' => $engagement->id, 'area' => 'Sasaran <b>uji</b>', 'objective' => 'Tujuan uji.', 'scope' => 'Lingkup uji.', 'method' => 'Observation', 'sample_type' => 'Population', 'status' => 'Completed',
            'program_rows' => ['pendahuluan' => ['items' => [['text' => 'Langkah satu.'], ['text' => 'Langkah dua.']]], 'lanjutan' => ['items' => [['text' => 'Lanjutan satu.']]]]]);
    }

    private function payload(string $type, ?callable $change = null): array
    {
        $starter = DocumentFormats::type($type)->starter();
        $payload = ['name' => 'Format uji', 'note' => 'Catatan', 'settings' => $starter['settings'], 'content' => $starter['content']];

        return $change ? $change($payload) : $payload;
    }

    public function test_only_super_admin_manages_formats(): void
    {
        foreach ([User::factory()->create(), $this->admin()] as $user) {
            $this->actingAs($user)->get(route('backend.formats.index'))->assertForbidden();
            $this->actingAs($user)->post(route('backend.formats.store', 'kkp'))->assertForbidden();
        }
        $this->actingAs($this->superAdmin)->get(route('backend.formats.index'))->assertOk()
            ->assertSee('Perubahan Format Surat')->assertSeeInOrder(['Surat Perintah Tugas', 'Audit Program', 'Kertas Kerja Pemeriksaan', 'Daftar Temuan Sementara', 'Laporan Audit']);
        foreach (array_keys(DocumentFormats::GROUPS) as $group) {
            $this->get(route('backend.formats.group', $group))->assertOk()->assertSee('Format bawaan AMS');
        }
        $this->get(route('backend.formats.group', 'lain'))->assertNotFound();
        $this->get(route('backend.formats.edit', 'lain'))->assertNotFound();
        // Pratinjau data contoh tersedia untuk semua jenis, tanpa dokumen apa pun
        foreach (DocumentFormats::types() as $key => $type) {
            $this->assertSame([], $type->missing($type->starter()['content']), $key);
            $this->get(route('backend.formats.preview', ['type' => $key, 'format' => 'bawaan']))->assertOk()->assertSee('data-fmt-document', false)->assertDontSee('{{', false);
        }
    }

    public function test_active_format_changes_front_end_but_not_approved_documents(): void
    {
        $open = $this->procedure();
        $approved = $this->procedure(['status' => 'Reviewed', 'reviewed_at' => now()->subDay()]);
        $legacy = $this->procedure(['status' => 'Reviewed', 'reviewed_at' => null]);
        $page = fn (AuditProcedure $item, string $route = 'audit-programs.print') => $this->actingAs($this->superAdmin)->get(route($route, $item))->assertOk();
        $page($open)->assertDontSee('data-fmt-document', false);

        // Draft belum mengubah front end
        $this->actingAs($this->superAdmin)->post(route('backend.formats.store', 'audit-program'))->assertRedirect(route('backend.formats.edit', 'audit-program'));
        $this->get(route('backend.formats.edit', 'audit-program'))->assertOk()->assertSee('data-format-editor="audit-program"', false);
        $this->putJson(route('backend.formats.update', 'audit-program'), $this->payload('audit-program', function ($payload) {
            $payload['content']['parts']['isi'] = str_replace('AUDIT PROGRAM</div>', 'PROGRAM AUDIT REVISI</div>', $payload['content']['parts']['isi']);
            $payload['content']['footer'] = '<p>Halaman <span class="fmt-field" data-f="halaman">x</span></p>';
            $payload['settings']['margin']['left'] = 30;
            $payload['settings']['paper'] = 'Kertas Aneh';

            return $payload;
        }))->assertOk()->assertJson(['missing' => []]);
        $draft = DocumentFormat::sole();
        $this->assertSame(['A4', 30], [$draft->settings['paper'], (int) $draft->settings['margin']['left']]);
        $page($open)->assertDontSee('REVISI');

        // Aktif: dokumen yang belum disetujui memakai format baru (review & cetak), lengkap dengan penanda komentar
        $this->travel(1)->minutes();
        $this->post(route('backend.formats.publish', 'audit-program'))->assertRedirect(route('backend.formats.group', 'audit-program'))->assertSessionHas('status');
        foreach (['audit-programs.print', 'audit-programs.show'] as $route) {
            $page($open, $route)->assertSee('PROGRAM AUDIT REVISI')->assertSee('data-fmt-version="1"', false)->assertSee('data-section="pendahuluan.1"', false)
                ->assertSee('data-ap-item="lanjutan.0"', false)->assertSee('Langkah dua.')->assertSee('Sasaran &lt;b&gt;uji&lt;/b&gt;', false)->assertSee('data-page-no', false);
        }
        $page($approved)->assertDontSee('REVISI')->assertDontSee('data-fmt-document', false);
        $page($legacy)->assertDontSee('REVISI');

        // Disetujui selama format 1 berlaku: tetap format 1 walau format diganti lagi
        $this->travel(1)->minutes();
        $open->update(['status' => 'Reviewed', 'reviewed_at' => now()]);
        $this->travel(1)->minutes();
        $this->post(route('backend.formats.activate', 'audit-program'))->assertSessionHas('status');
        $page($open)->assertSee('PROGRAM AUDIT REVISI');
        $page($this->procedure())->assertDontSee('REVISI');
        $this->assertSame(2, DocumentFormatActivation::count());

        // Dibuka kembali: mengikuti format yang sedang aktif (bawaan), lalu versi 1 dipakai lagi
        $open->update(['status' => 'In Progress', 'reviewed_at' => null]);
        $page($open)->assertDontSee('REVISI');
        $this->travel(1)->minutes();
        $this->post(route('backend.formats.activate', 'audit-program'), ['format' => $draft->id])->assertSessionHas('status');
        $page($open)->assertSee('PROGRAM AUDIT REVISI');
        $this->get(route('backend.formats.group', 'audit-program'))->assertSee('Versi 1')->assertSee('AKTIF');

        // Versi yang sudah dipakai tidak dapat diubah; salinannya menjadi draft baru (versi 2)
        $this->putJson(route('backend.formats.update', 'audit-program'), $this->payload('audit-program'))->assertNotFound();
        $this->post(route('backend.formats.store', 'audit-program'), ['source' => (string) $draft->id]);
        $copy = DocumentFormat::where('status', 'draft')->sole();
        $this->assertSame($draft->fresh()->content, $copy->content);
        $this->post(route('backend.formats.publish', 'audit-program'));
        $this->assertSame(2, $copy->fresh()->version);
        // Jenis lain tidak terpengaruh
        $this->assertNull(DocumentFormats::active('kkp'));
        $this->actingAs($this->superAdmin)->get(route('spt.show', Spt::first()))->assertOk()->assertDontSee('fmt-sheet"', false);
    }

    public function test_spt_review_uses_active_format_with_editor(): void
    {
        $spt = $this->procedure()->engagement->spt;
        $this->actingAs($this->superAdmin)->post(route('backend.formats.store', 'spt-001'));
        $this->post(route('backend.formats.publish', 'spt-001'))->assertSessionHas('status');
        $this->actingAs($spt->penyelia)->get(route('spt.show', $spt))->assertOk()->assertSee('class="fmt-sheet"', false)
            ->assertSee('data-section="menimbang"', false)->assertSee("startEdit('menimbang')", false)->assertSee('x-ref="doc"', false)->assertSee('DIREKTUR UTAMA');
        // Penyelia memperbaiki teks langsung pada dokumen
        $this->actingAs($spt->penyelia)->patchJson(route('spt.section.update', $spt), ['section' => 'menimbang', 'value' => 'Bahwa baru.'])->assertOk();
    }

    public function test_required_fields_block_activation(): void
    {
        $this->actingAs($this->superAdmin)->post(route('backend.formats.store', 'kkp'));
        $this->putJson(route('backend.formats.update', 'kkp'), $this->payload('kkp', function ($payload) {
            $payload['content']['parts']['isi'] = str_replace(['data-f="judul_kkp.kondisi"', 'data-repeat="judul_kkp"'], '', $payload['content']['parts']['isi']);

            return $payload;
        }))->assertOk()->assertJsonFragment(['missing' => ['Pengulangan: Judul KKP', 'Data: Pengulangan: Judul KKP · Uraian KONDISI']]);
        $this->post(route('backend.formats.publish', 'kkp'))->assertRedirect(route('backend.formats.edit', 'kkp'))->assertSessionHas('error');
        $this->assertSame(0, DocumentFormatActivation::count());
        $this->delete(route('backend.formats.destroy', 'kkp'))->assertRedirect();
        $this->assertSame(0, DocumentFormat::count());
        $this->putJson(route('backend.formats.update', 'kkp'), ['name' => ''])->assertNotFound();
    }

    public function test_sanitizer_removes_active_content(): void
    {
        $clean = Sanitizer::clean('<p onclick="x()" x-data="{}" @click="y" :class="z" style="color: red; background: url(javascript:1); position: fixed; width: 10mm">A<script>alert(1)</script></p>'
            .'<img src="https://luar.example/x.png"><img src="/images/logo-citilink.png" onerror="x()"><img src="/images/../../etc">'
            .'<a href="javascript:alert(1)">t</a><iframe src="x"></iframe><form><input></form><svg onload="x()"></svg><span class="fmt-field" data-f="halaman" data-evil="1">h</span><table><tr data-repeat="temuan"><td colspan="2">s</td></tr></table>');
        foreach (['onclick', 'x-data', '@click', ':class', 'script', 'javascript', 'url(', 'fixed', 'luar.example', 'onerror', '..', 'iframe', '<form', '<input', 'svg', 'data-evil'] as $bad) {
            $this->assertStringNotContainsString($bad, $clean, $bad);
        }
        foreach (['color: red', 'width: 10mm', '/images/logo-citilink.png', 'data-f="halaman"', 'data-repeat="temuan"', 'colspan="2"'] as $good) {
            $this->assertStringContainsString($good, $clean, $good);
        }
        // Nilai data tidak pernah ditafsirkan sebagai kotak data / HTML
        $procedure = $this->procedure(['area' => '<script>x</script> {{tujuan}}']);
        $html = (new Renderer(DocumentFormats::type('audit-program')->bind($procedure->load('engagement.spt'))))->render('<p><span data-f="sasaran">x</span></p><p data-if="identifikasi_risiko">ada</p><p data-unless="identifikasi_risiko">kosong</p>');
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt; {{tujuan}}', $html);
        $this->assertStringNotContainsString('>ada<', $html);
        $this->assertStringContainsString('>kosong<', $html);
    }

    public function test_images_and_word_import(): void
    {
        Storage::fake('local');
        $this->actingAs($this->superAdmin)->post(route('backend.formats.store', 'spt-001'));
        $url = $this->postJson(route('backend.formats.image', 'spt-001'), ['file' => UploadedFile::fake()->image('logo.png', 20, 10)])->assertOk()->json('location');
        $this->assertTrue(Sanitizer::safeImage($url));
        $this->postJson(route('backend.formats.image', 'spt-001'), ['file' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertStatus(422);
        // Gambar tampil bagi seluruh user yang login, bukan tamu
        $this->actingAs(User::factory()->create())->get($url)->assertOk();
        $this->get('/format-surat/gambar/'.str_repeat('a', 40).'.png')->assertNotFound();

        $path = tempnam(sys_get_temp_dir(), 'fmt').'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $cell = fn ($text) => "<w:tc><w:p><w:r><w:t>{$text}</w:t></w:r></w:p></w:tc>";
        $zip->addFromString('word/document.xml', "<?xml version=\"1.0\"?><w:document {$w}><w:body>"
            .'<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:color w:val="C00000"/></w:rPr><w:t>SURAT &lt;script&gt; BARU</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Nomor : xxxxx/xxxx</w:t></w:r></w:p><w:p><w:r><w:t>Kode {{per</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>ihal}}</w:t></w:r></w:p>'
            .'<w:tbl><w:tblGrid><w:gridCol w:w="2000"/><w:gridCol w:w="300"/><w:gridCol w:w="5000"/></w:tblGrid>'
            ."<w:tr>{$cell('Menimbang')}{$cell(':')}{$cell('Bahwa contoh')}</w:tr><w:tr>{$cell('Anggota Tim')}{$cell(':')}{$cell('........')}</w:tr></w:tbl>"
            .'<w:sectPr><w:pgSz w:w="16838" w:h="11906"/><w:pgMar w:top="1440" w:right="1134" w:bottom="1134" w:left="1701" w:header="567" w:footer="567"/></w:sectPr></w:body></w:document>');
        $zip->close();
        $result = $this->actingAs($this->superAdmin)->post(route('backend.formats.import', 'spt-001'), ['file' => new UploadedFile($path, 'baru.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true)], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame(['landscape', 'A4', 30.0], [$result['settings']['orientation'], $result['settings']['paper'], round((float) $result['settings']['margin']['left'])]);
        $this->assertSame(4, $result['fields']);
        foreach (['data-f="nomor_surat"', 'data-f="perihal"', 'data-f="menimbang"', 'data-f="anggota.nama"', 'data-repeat="anggota"', 'color: #c00000', 'text-align: center', '&lt;script&gt;'] as $expected) {
            $this->assertStringContainsString($expected, $result['body']);
        }
        @unlink($path);
        $this->postJson(route('backend.formats.import', 'spt-001'), ['file' => UploadedFile::fake()->createWithContent('rusak.docx', 'bukan zip')])->assertStatus(422);
    }

    /**
     * Nomor halaman "Halaman x dari y" di kanan bawah semua halaman AP, KKP, DTS, Laporan (permintaan 2026-12-03);
     * Laporan: sampul tanpa nomor, Daftar Isi = halaman 1, Daftar Isi bertitik-titik + nomor halaman (permintaan 2026-12-08).
     */
    public function test_documents_number_every_page_bottom_right(): void
    {
        $laporan = DocumentFormats::type('laporan')->defaults()['parts'];
        $this->assertSame(['footer' => 'none'], $laporan['sampul']);
        $this->assertSame(['restart' => true], $laporan['daftar_isi']);
        $this->assertArrayNotHasKey('surat', $laporan);
        foreach (['laporan', 'dts'] as $type) {
            $footer = file_get_contents(resource_path("formats/{$type}/kaki.html"));
            $this->assertStringContainsString('Halaman {{halaman}} dari {{total_halaman}}', $footer);
            $this->assertStringContainsString('text-align: right', $footer);
        }

        $script = file_get_contents(resource_path('js/doc-paginate.js'));
        $this->assertStringContainsString("'Halaman ' + (index + 1) + ' dari ' + pages.length", $script);
        $this->assertStringContainsString('[data-ap-document], [data-kkp-document], [data-dts-document], [data-lhp-document]', $script);
        $this->assertStringContainsString('unnumbered: (page) => isCoverPage(page)', $script);
        $this->assertStringContainsString('function fillToc(doc, type)', $script);
        $this->assertStringContainsString('.lhp-toc-dots::after', file_get_contents(resource_path('views/lhp/document-styles.blade.php')));
    }
}
