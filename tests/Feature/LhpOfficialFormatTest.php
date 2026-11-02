<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** LHP format resmi: form disinkronkan dari SPT / Audit Program / DTS dan dokumen mengikuti susunan LHP. */
class LhpOfficialFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $pj;

    private User $penyelia;

    private Spt $spt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->pj = User::factory()->create(['first_name' => 'Ilham', 'last_name' => 'Noor']);
        $this->penyelia = User::factory()->create(['first_name' => 'Triksy', 'last_name' => 'Rishen']);
        $ketua = User::factory()->create(['first_name' => 'Puti', 'last_name' => 'Umminah']);
        $department = Department::create(['name' => 'Ground Operation', 'code' => 'JKTOG']);
        $this->spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-20025/2025', 'perihal' => 'Evaluasi Konsesi', 'tanggal_surat' => '2025-02-10', 'lokasi' => 'Tangerang',
            'tanggal_mulai' => '2025-02-17', 'tanggal_selesai' => '2025-04-17',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id, 'ketua_tim_id' => $ketua->id,
            'menimbang' => 'Bahwa perlunya dilakukan Evaluasi Implementasi Pemberian Konsesi Pihak Ketiga.', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $engagement = AuditEngagement::create([
            'title' => 'Evaluasi Implementasi Pemberian Konsesi Pihak Ketiga', 'department_id' => $department->id, 'spt_id' => $this->spt->id,
            'lead_auditor_id' => $ketua->id, 'start_date' => '2025-02-17', 'end_date' => '2025-04-17', 'current_stage' => 'LHA',
        ]);
        AuditProcedure::create([
            'audit_engagement_id' => $engagement->id, 'procedure_code' => 'APR-2025-001', 'working_paper_code' => 'KKP-2025-001', 'area' => 'Konsesi',
            'objective' => 'Memastikan pemberian tiket konsesi berjalan efektif.', 'scope' => 'Pemberian konsesi periode Oktober 2024 - Januari 2025.',
            'method' => 'Observasi, Wawancara', 'sample_type' => 'Population', 'status' => 'Reviewed',
        ]);
        Finding::create([
            'audit_engagement_id' => $engagement->id, 'spt_id' => $this->spt->id, 'department_id' => $department->id, 'title' => 'Anggaran dan Realisasi Konsesi Pihak Ketiga',
            'severity' => 'HIGH', 'pic' => 'JKTOG', 'kondisi' => 'Penggunaan FOC melebihi anggaran per bulan.', 'kriteria' => 'RKAP disetujui.', 'sebab' => 'Kontrol lemah.',
            'akibat' => 'Potensi hilangnya pendapatan.', 'rekomendasi' => 'Membuat estimasi anggaran setiap tahun.', 'tanggapan_auditee' => 'JKTOG setuju.',
            'target_selesai' => '2025-12-31', 'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan', 'created_by' => $ketua->id,
        ]);
    }

    public function test_draft_form_is_synced_from_spt_audit_program_and_dts(): void
    {
        $response = $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertOk()
            ->assertSee('data-lhp-synced', false)
            ->assertSeeInOrder(['Sampul &amp; Identitas LHP', 'Surat Pengantar', 'I. Kesimpulan dan Rekomendasi', 'A. Pendahuluan', 'B. Uraian Hasil Pemeriksaan', 'C. Lampiran', 'Simpan Draft LHP'], false);

        $lhp = $response->viewData('lhp');
        $this->assertSame('CITILINK/JKTDAQG/LHP-001/'.date('Y'), $lhp->nomor_lhp);
        $this->assertSame(['Evaluasi Implementasi Pemberian Konsesi Pihak Ketiga', 'Direktur Utama', 'Komite Audit', 'Ilham Noor'], [$lhp->judul_lhp, $lhp->kepada, $lhp->tembusan, $lhp->signer_name]);
        $this->assertStringContainsString('Sesuai Surat Perintah Tugas No. CITILINK/JKTDZQG/ST-20025/2025 tanggal 10 Februari 2025', $lhp->pembuka);
        $this->assertStringContainsString('Surat Tugas No. CITILINK/JKTDZQG/ST-20025/2025 tanggal 10 Februari 2025 perihal', $lhp->dasar_pemeriksaan);
        $this->assertStringContainsString('Bahwa perlunya dilakukan Evaluasi', $lhp->latar_belakang);
        $this->assertStringContainsString('Memastikan pemberian tiket konsesi berjalan efektif.', $lhp->tujuan_pemeriksaan);
        $this->assertStringContainsString('Pemberian konsesi periode Oktober 2024 - Januari 2025.', $lhp->ruang_lingkup);
        $this->assertStringContainsString('Observasi, Wawancara', $lhp->metodologi);
        $this->assertStringContainsString('<li>Penggunaan FOC melebihi anggaran per bulan.</li>', $lhp->kesimpulan);
        $this->assertStringContainsString('<strong>JKTOG</strong> agar membuat estimasi anggaran setiap tahun.', $lhp->rekomendasi);
        $this->assertStringContainsString('<h3>1. Anggaran dan Realisasi Konsesi Pihak Ketiga</h3>', $lhp->uraian_hasil);
        $this->assertStringContainsString('JKTOG setuju.', $lhp->uraian_hasil);
    }

    public function test_saved_lhp_renders_official_document(): void
    {
        $defaults = Lhp::defaultsFromSpt($this->spt);
        $this->actingAs($this->penyelia)->post(route('lhps.store'), [
            'spt_id' => $this->spt->id, 'nomor_lhp' => 'CITILINK/JKTDAQG/LHP-005/2025', 'tanggal_lhp' => '2025-08-22',
            'dari' => 'Head of Planning and Special Audit Department', 'signer_name' => 'Agata Rangga Pamungkas',
            'uraian_hasil' => $defaults['uraian_hasil'].'<table><tbody><tr><td>Budget</td><td>1.141.510.122</td></tr></tbody></table>'
                .'<p><img src="/lhp-images/abc.png" alt="bukti" onerror="alert(1)"></p><script>alert(1)</script>',
            'surat_kuasa' => UploadedFile::fake()->image('surat-kuasa.png'),
        ] + $defaults)->assertRedirect();

        $lhp = Lhp::sole();
        $this->assertSame(['CITILINK/JKTDAQG/LHP-005/2025', 'DRAFT', 'surat-kuasa.png'], [$lhp->nomor_lhp, $lhp->status, $lhp->surat_kuasa_name]);
        $this->assertStringContainsString('<img src="/lhp-images/abc.png" alt="bukti"', $lhp->uraian_hasil); // gambar dipertahankan
        $this->assertStringNotContainsString('onerror', $lhp->uraian_hasil);
        $this->assertStringNotContainsString('<script', $lhp->uraian_hasil);
        Storage::disk('local')->assertExists($lhp->surat_kuasa_path);

        foreach (['lhps.show', 'lhps.print'] as $route) {
            $this->actingAs($this->pj)->get(route($route, $lhp))->assertOk()->assertSeeInOrder([
                // Sampul
                'LAPORAN HASIL PEMERIKSAAN', 'EVALUASI IMPLEMENTASI PEMBERIAN KONSESI PIHAK KETIGA', 'NOMOR: CITILINK/JKTDAQG/LHP-005/2025', 'TANGGAL 22 AGUSTUS 2025', 'INTERNAL AUDIT', 'PT CITILINK INDONESIA',
                // Daftar isi
                'DAFTAR ISI', 'KESIMPULAN DAN REKOMENDASI', 'HASIL PEMERIKSAAN', 'PENDAHULUAN', 'Dasar Pemeriksaan', 'Metodologi Pemeriksaan', 'URAIAN HASIL PEMERIKSAAN', '1. Anggaran dan Realisasi Konsesi Pihak Ketiga', 'LAMPIRAN',
                // Surat pengantar
                'Kepada Yth', 'Direktur Utama', 'Tembusan', 'Komite Audit', 'Dari', 'Head of Planning and Special Audit Department', 'Perihal', 'Nomor', 'Lampiran', 'Surat Perintah Tugas (SPT)', 'Matriks Tindak Lanjut (MTL)', '22 Agustus 2025',
                'Sesuai Surat Perintah Tugas No. CITILINK/JKTDZQG/ST-20025/2025', 'KESIMPULAN DAN REKOMENDASI', 'Penggunaan FOC melebihi anggaran per bulan.', 'kami memberikan rekomendasi sebagai berikut',
                'Demikian Laporan Hasil Pemeriksaan ini kami sampaikan', 'Hormat kami,', 'Head of Planning and Special Audit Department', 'Agata Rangga Pamungkas',
                // Hasil pemeriksaan
                'HASIL PEMERIKSAAN', 'A. PENDAHULUAN', '1. Dasar Pemeriksaan', '2. Latar Belakang Pemeriksaan', '3. Tujuan Pemeriksaan', '4. Ruang Lingkup Pemeriksaan', '5. Metodologi Pemeriksaan',
                'B. URAIAN HASIL PEMERIKSAAN', '1. Anggaran dan Realisasi Konsesi Pihak Ketiga', '1.141.510.122',
                // Lampiran
                'C. LAMPIRAN', '1. Surat Tugas', 'SURAT PERINTAH TUGAS', 'CITILINK/JKTDZQG/ST-20025/2025', '2. Surat Kuasa',
                '3. MATRIKS TINDAK LANJUT', 'REF. CITILINK/JKTDZQG/ST-20025/2025', 'Target Waktu', 'Penggunaan FOC melebihi anggaran per bulan.', 'Membuat estimasi anggaran setiap tahun.', 'JKTOG', 'Open', '31 Des 2025',
            ], false);
        }
        $this->actingAs($this->pj)->get(route('lhps.surat-kuasa', $lhp))->assertOk();

        // Sinkronkan ulang: isi dari sumber data dimuat kembali ke form (belum tersimpan)
        $lhp->update(['kesimpulan' => '<p>Diubah manual.</p>']);
        $form = $this->actingAs($this->penyelia)->get(route('lhps.edit', $lhp))->assertOk()->assertDontSee('data-lhp-synced', false);
        $this->assertSame('<p>Diubah manual.</p>', $form->viewData('lhp')->kesimpulan);
        $form = $this->actingAs($this->penyelia)->get(route('lhps.edit', [$lhp, 'sync' => 1]))->assertOk()->assertSee('data-lhp-synced', false);
        $this->assertStringContainsString('Penggunaan FOC melebihi anggaran per bulan.', $form->viewData('lhp')->kesimpulan);
        $this->assertSame('<p>Diubah manual.</p>', $lhp->fresh()->kesimpulan);

        // Hapus Surat Kuasa → penomoran lampiran menyesuaikan
        $this->actingAs($this->penyelia)->put(route('lhps.update', $lhp), ['spt_id' => $this->spt->id, 'judul_lhp' => $lhp->judul_lhp, 'tanggal_lhp' => '2025-08-22', 'remove_surat_kuasa' => 1])->assertRedirect();
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertDontSee('2. Surat Kuasa')->assertSee('2. MATRIKS TINDAK LANJUT');
    }

    public function test_editor_images_are_uploaded_by_lhp_drafters_only(): void
    {
        $this->actingAs($this->pj)->post(route('lhps.images.store'), ['file' => UploadedFile::fake()->image('bukti.png')])->assertForbidden();
        $this->actingAs($this->penyelia)->postJson(route('lhps.images.store'), ['file' => UploadedFile::fake()->create('virus.exe', 10)])->assertStatus(422);

        $location = $this->actingAs($this->penyelia)->postJson(route('lhps.images.store'), ['file' => UploadedFile::fake()->image('bukti.png')])
            ->assertOk()->json('location');
        $this->assertStringStartsWith('/lhp-images/', $location);
        $this->actingAs($this->pj)->get($location)->assertOk();
        auth()->logout();
        $this->get($location)->assertRedirect(route('login'));
    }
}
