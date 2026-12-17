<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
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
            'penyelia_approved_at' => now(),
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
        // Uraian Hasil Pemeriksaan diisi per temuan: pengantar kosong, editor temuan kosong + draf DTS siap disalin
        $this->assertSame('', $lhp->uraian_hasil);
        $this->assertSame(['Anggaran dan Realisasi Konsesi Pihak Ketiga'], $response->viewData('uraianFindings')->pluck('title')->all());
        $response->assertSee('0</span> dari 1 temuan sudah diuraikan', false)
            ->assertSee('Salin isi DTS sebagai draf')
            ->assertSee('data-lhp-actionbar', false)->assertSee('0</span>/1 temuan diuraikan', false)
            ->assertSee('name="uraian_temuan['.Finding::sole()->id.']"', false)
            ->assertSee('JKTOG setuju.'); // referensi DTS & draf
    }

    public function test_saved_lhp_renders_official_document(): void
    {
        $defaults = Lhp::defaultsFromSpt($this->spt);
        $this->actingAs($this->penyelia)->post(route('lhps.store'), [
            'spt_id' => $this->spt->id, 'nomor_lhp' => 'CITILINK/JKTDAQG/LHP-005/2025', 'tanggal_lhp' => '2025-08-22',
            'dari' => 'Head of Planning and Special Audit Department', 'signer_name' => 'Agata Rangga Pamungkas',
            'uraian_hasil' => '<p>Pengantar uraian.</p><table><tbody><tr><td>Budget</td><td>1.141.510.122</td></tr></tbody></table>'
                .'<p><img src="/lhp-images/abc.png" alt="bukti" onerror="alert(1)"></p><script>alert(1)</script>',
            'uraian_temuan' => [Finding::sole()->id => '<p>Uraian temuan konsesi.</p><p><img src="/lhp-images/def.png" alt="foc" onerror="alert(1)"></p><script>alert(2)</script>'],
            'surat_kuasa' => UploadedFile::fake()->image('surat-kuasa.png'),
        ] + $defaults)->assertRedirect();

        $lhp = Lhp::sole();
        $this->assertSame(['CITILINK/JKTDAQG/LHP-005/2025', 'DRAFT', 'surat-kuasa.png'], [$lhp->nomor_lhp, $lhp->status, $lhp->surat_kuasa_name]);
        $this->assertStringContainsString('<img src="/lhp-images/abc.png" alt="bukti"', $lhp->uraian_hasil); // gambar dipertahankan
        $this->assertStringNotContainsString('onerror', $lhp->uraian_hasil);
        $this->assertStringNotContainsString('<script', $lhp->uraian_hasil);
        Storage::disk('local')->assertExists($lhp->surat_kuasa_path);
        $narrative = $lhp->narratives()->sole();
        $this->assertStringContainsString('Uraian temuan konsesi.', $narrative->uraian);
        $this->assertStringContainsString('<img src="/lhp-images/def.png" alt="foc"', $narrative->uraian);
        $this->assertStringNotContainsString('onerror', $narrative->uraian);
        $this->assertStringNotContainsString('<script', $narrative->uraian);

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
                'B. URAIAN HASIL PEMERIKSAAN', 'Pengantar uraian.', '1.141.510.122', '1. Anggaran dan Realisasi Konsesi Pihak Ketiga', 'Uraian temuan konsesi.',
                // Lampiran
                'C. LAMPIRAN', '1. Surat Tugas', 'SURAT PERINTAH TUGAS', 'CITILINK/JKTDZQG/ST-20025/2025', '2. Surat Kuasa',
                '3. MATRIKS TINDAK LANJUT', 'REF. CITILINK/JKTDZQG/ST-20025/2025', 'Anggaran dan Realisasi Konsesi Pihak Ketiga',
                'UIC', 'Target Waktu', 'JKTOG', 'Open', '31 Des 2025',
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

    public function test_uraian_is_filled_one_by_one_for_penyelia_approved_findings_only(): void
    {
        $approved = Finding::sole();
        $engagementId = $approved->audit_engagement_id;
        $dept = $approved->department_id;
        $second = Finding::create([
            'audit_engagement_id' => $engagementId, 'spt_id' => $this->spt->id, 'department_id' => $dept, 'title' => 'Rekonsiliasi Tiket Konsesi', 'severity' => 'LOW',
            'kondisi' => 'Rekonsiliasi belum rutin.', 'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan', 'penyelia_approved_at' => now(),
        ]);
        $pending = Finding::create([
            'audit_engagement_id' => $engagementId, 'spt_id' => $this->spt->id, 'department_id' => $dept, 'title' => 'Temuan Masih Ditinjau', 'severity' => 'MEDIUM',
            'kondisi' => 'Masih draf.', 'status' => 'DTS_ISSUED', 'dts_stage' => 'DTS',
        ]);
        $otherSpt = Spt::create([
            'nomor_surat' => 'ST-LAIN', 'perihal' => 'Lain', 'tanggal_surat' => '2025-03-01', 'lokasi' => 'Tangerang', 'menimbang' => '-',
            'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED', 'penyelia_id' => $this->penyelia->id, 'penanggungjawab_id' => $this->pj->id, 'department_id' => $dept,
        ]);
        $foreign = Finding::create(['spt_id' => $otherSpt->id, 'department_id' => $dept, 'title' => 'Temuan SPT Lain', 'kondisi' => 'x', 'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan', 'penyelia_approved_at' => now()]);

        // Form: daftar temuan disetujui + temuan menunggu persetujuan (tidak dapat diisi)
        $form = $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertOk();
        $this->assertSame([$approved->id, $second->id], $form->viewData('uraianFindings')->pluck('id')->all());
        $this->assertSame([$pending->id], $form->viewData('pendingFindings')->pluck('id')->all());
        $form->assertSee('Menunggu Persetujuan (1)')->assertSee('Temuan Masih Ditinjau')
            ->assertDontSee('name="uraian_temuan['.$pending->id.']"', false)
            ->assertSee('Temuan 2 dari 2');

        // Simpan uraian satu temuan saja; temuan belum disetujui / SPT lain diabaikan
        $this->actingAs($this->penyelia)->post(route('lhps.store'), Lhp::defaultsFromSpt($this->spt) + [
            'spt_id' => $this->spt->id, 'tanggal_lhp' => '2025-08-22',
            'uraian_temuan' => [$second->id => '<p>Uraian rekonsiliasi.</p>', $approved->id => '', $pending->id => '<p>X</p>', $foreign->id => '<p>Y</p>'],
        ])->assertRedirect();
        $lhp = Lhp::sole();
        $this->assertSame([$second->id => '<p>Uraian rekonsiliasi.</p>'], $lhp->narrativeTexts());

        // Edit: progres & isian tersimpan tampil; uraian dikosongkan → dihapus
        $this->actingAs($this->penyelia)->get(route('lhps.edit', $lhp))->assertOk()->assertSee('1</span> dari 2 temuan sudah diuraikan', false);
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()
            ->assertSeeInOrder(['URAIAN HASIL PEMERIKSAAN', '1. Anggaran dan Realisasi Konsesi Pihak Ketiga', '2. Rekonsiliasi Tiket Konsesi', 'LAMPIRAN'])
            ->assertSeeInOrder(['B. URAIAN HASIL PEMERIKSAAN', '1. Anggaran dan Realisasi Konsesi Pihak Ketiga', 'Uraian temuan ini belum diisi.', '2. Rekonsiliasi Tiket Konsesi', 'Uraian rekonsiliasi.'])
            ->assertDontSee('Temuan Masih Ditinjau');

        $this->actingAs($this->penyelia)->put(route('lhps.update', $lhp), [
            'spt_id' => $this->spt->id, 'judul_lhp' => $lhp->judul_lhp, 'tanggal_lhp' => '2025-08-22', 'uraian_temuan' => [$second->id => '<p> </p>'],
        ])->assertRedirect();
        $this->assertSame([], $lhp->fresh()->narrativeTexts());
    }

    public function test_target_waktu_is_set_per_temuan_in_lhp_matriks_tindak_lanjut(): void
    {
        $approved = Finding::sole();
        $recommendation = Recommendation::createFromFinding($approved->load('department'));
        $pending = Finding::create([
            'audit_engagement_id' => $approved->audit_engagement_id, 'spt_id' => $this->spt->id, 'department_id' => $approved->department_id,
            'title' => 'Temuan Masih Ditinjau', 'kondisi' => 'x', 'status' => 'DTS_ISSUED', 'dts_stage' => 'DTS',
        ]);

        // Form LHP: tabel Target Waktu di II.C Lampiran hanya untuk temuan yang disetujui Penyelia (target lama ikut tampil)
        $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertOk()
            ->assertSeeInOrder(['II. Hasil Pemeriksaan — C. Lampiran', 'Matriks Tindak Lanjut', $approved->title, 'Target Waktu'])
            ->assertSeeInOrder(['name="target_temuan['.$approved->id.']"', 'value="2025-12-31"'], false)
            ->assertDontSee('name="target_temuan['.$pending->id.']"', false);

        // Simpan: target ditulis ke temuan & rekomendasi MTL; temuan belum disetujui diabaikan; target opsional
        $payload = fn (array $targets) => Lhp::defaultsFromSpt($this->spt) + ['spt_id' => $this->spt->id, 'tanggal_lhp' => '2025-08-22', 'target_temuan' => $targets];
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $payload([$approved->id => 'bukan-tanggal']))->assertSessionHasErrors('target_temuan.'.$approved->id);
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $payload([$approved->id => '2026-03-31', $pending->id => '2026-01-01']))->assertRedirect();
        $lhp = Lhp::sole();
        $this->assertSame('2026-03-31', $approved->fresh()->target_selesai->toDateString());
        $this->assertSame('2026-03-31', $recommendation->fresh()->target_date->toDateString());
        $this->assertNull($pending->fresh()->target_selesai);

        // Matriks Tindak Lanjut pada dokumen LHP memakai target tersebut
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()->assertSeeInOrder(['MATRIKS TINDAK LANJUT', 'Target Waktu', '31 Mar 2026']);

        // Dikosongkan: target temuan dihapus (rekomendasi tetap menyimpan tanggal terakhir)
        $this->actingAs($this->penyelia)->put(route('lhps.update', $lhp), [
            'spt_id' => $this->spt->id, 'judul_lhp' => $lhp->judul_lhp, 'tanggal_lhp' => '2025-08-22', 'target_temuan' => [$approved->id => ''],
        ])->assertRedirect();
        $this->assertNull($approved->fresh()->target_selesai);
    }

    public function test_matriks_tindak_lanjut_is_free_text_and_syncs_to_recommendations_after_signed_upload(): void
    {
        $finding = Finding::sole();
        $ketua = User::find($this->spt->ketua_tim_id);
        // Kesimpulan temuan di DTS (Temuan & Rekomendasi): sumber "Salin DTS" & isi MTL selama form Laporan kosong
        $finding->update(['kesimpulan_temuan' => '• Kesimpulan: FOC melebihi anggaran.', 'kesimpulan_rekomendasi' => '1. Kesimpulan: susun estimasi anggaran.']);
        $draft = new Lhp(['spt_id' => $this->spt->id]);
        $this->assertSame(['• Kesimpulan: FOC melebihi anggaran.', ['1. Kesimpulan: susun estimasi anggaran.']],
            [$draft->mtlRows()->sole()['temuan'], $draft->mtlRows()->sole()['rekomendasi']]);

        // Form: kolom Temuan & Rekomendasi MTL kosong + tombol Salin DTS (dari Kesimpulan DTS, bukan Kondisi)
        $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertOk()
            ->assertSee('name="mtl_temuan['.$finding->id.']"', false)->assertSee('name="mtl_rekomendasi['.$finding->id.']"', false)
            ->assertSee('Salin DTS')->assertSee('Belum diisi')->assertDontSee('Lihat referensi DTS')
            ->assertSee('data-mtl-copy="temuan"', false)->assertSee('data-mtl-copy="rekomendasi"', false);

        // Simpan isian bebas: tampil di MTL (judul tetap tebal) tetapi belum masuk menu Recommendations
        $this->actingAs($this->penyelia)->post(route('lhps.store'), Lhp::defaultsFromSpt($this->spt) + [
            'spt_id' => $this->spt->id, 'tanggal_lhp' => '2025-08-22',
            'mtl_temuan' => [$finding->id => "• Realisasi FOC melebihi anggaran.\r\n• Tidak ada monitoring bulanan."],
            'mtl_rekomendasi' => [$finding->id => "1. Agar JKTOG menyusun estimasi anggaran tahunan.\n2. Agar JKTOG memonitor realisasi FOC bulanan."],
        ])->assertRedirect();
        $lhp = Lhp::sole();
        $this->assertSame(1, $lhp->mtlItems()->count());
        $this->assertSame(0, Recommendation::count());
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()
            ->assertSeeInOrder(['MATRIKS TINDAK LANJUT', 'Anggaran dan Realisasi Konsesi Pihak Ketiga', 'Realisasi FOC melebihi anggaran.', 'Agar JKTOG menyusun estimasi anggaran tahunan.'])
            ->assertDontSee('Penggunaan FOC melebihi anggaran per bulan.</div>', false)
            ->assertDontSee('Upload Laporan Audit yang sudah Tertanda Tangani');

        // Belum disetujui → tidak dapat diunggah
        $file = fn () => UploadedFile::fake()->create('laporan-ttd.pdf', 200, 'application/pdf');
        $this->actingAs($this->penyelia)->post(route('lhps.signed.store', $lhp), ['signed_file' => $file()])->assertForbidden();

        $lhp->update(['status' => 'APPROVED', 'approved_by' => $this->pj->id, 'approved_at' => now()]);
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertSee('Upload Laporan Audit yang sudah Tertanda Tangani');
        $this->actingAs($ketua)->post(route('lhps.signed.store', $lhp), ['signed_file' => $file()])->assertForbidden();

        // Penyelia mengunggah Laporan bertanda tangan → Completed, isi MTL masuk menu Recommendations
        $this->actingAs($this->penyelia)->post(route('lhps.signed.store', $lhp), ['signed_file' => $file()])->assertRedirect()->assertSessionHas('status');
        $lhp->refresh();
        $this->assertTrue($lhp->isCompleted());
        Storage::disk('local')->assertExists($lhp->signed_file_path);
        $recommendation = Recommendation::sole();
        $this->assertSame("1. Agar JKTOG menyusun estimasi anggaran tahunan.\n2. Agar JKTOG memonitor realisasi FOC bulanan.", $recommendation->recommendation);
        $this->assertSame("• Realisasi FOC melebihi anggaran.\n• Tidak ada monitoring bulanan.", $recommendation->temuan);
        $this->assertSame('2025-12-31', $recommendation->target_date->toDateString());
        $this->assertTrue($ketua->notifications()->get()->contains(fn ($n) => str_contains(json_encode($n->data), 'Laporan Audit selesai (Completed)')));
        $this->actingAs($this->pj)->get(route('lhps.signed', $lhp))->assertOk();
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertSee('Completed');

        // Menu Recommendations menampilkan Temuan dari MTL; unggah ulang tidak menggandakan rekomendasi
        $this->actingAs($this->pj)->get(route('recommendations.show', $recommendation))->assertOk()->assertSee('Tidak ada monitoring bulanan.');
        $this->actingAs($this->penyelia)->post(route('lhps.signed.store', $lhp), ['signed_file' => $file()])->assertRedirect();
        $this->assertSame(1, Recommendation::count());
    }

    public function test_one_lhp_per_spt_disables_create_button(): void
    {
        $this->actingAs($this->penyelia)->get(route('lhps.index'))->assertOk()->assertSee(route('lhps.create'))->assertDontSee('data-lhp-create-disabled', false);
        $payload = Lhp::defaultsFromSpt($this->spt) + ['spt_id' => $this->spt->id, 'tanggal_lhp' => '2025-08-22'];
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $payload)->assertRedirect();

        // Laporan SPT ini sudah dibuat: tombol "Buat Draft LHP" nonaktif, form tidak dapat dibuka, simpan ganda ditolak
        $this->actingAs($this->penyelia)->get(route('lhps.index'))->assertOk()
            ->assertSee('data-lhp-create-disabled', false)->assertDontSee('href="'.route('lhps.create').'"', false);
        $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertForbidden();
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $payload)->assertSessionHasErrors('spt_id');
        $this->assertSame(1, Lhp::count());
        // Penyelia tetap dapat mengedit Laporannya (termasuk unggah gambar editor)
        $this->actingAs($this->penyelia)->get(route('lhps.edit', Lhp::sole()))->assertOk();
        $this->actingAs($this->penyelia)->postJson(route('lhps.images.store'), ['file' => UploadedFile::fake()->image('bukti.png')])->assertOk();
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

    public function test_penyelia_changes_risk_in_lhp_form_with_activity_log_and_team_notification(): void
    {
        $finding = Finding::sole();
        $ketua = User::where('first_name', 'Puti')->sole();
        $anggota = User::factory()->create(['first_name' => 'Kiki', 'last_name' => 'Yulianti']);
        $this->spt->anggotaTim()->attach($anggota->id);

        // Form: Penyelia mendapat pilihan Risk; Ketua Tim (bukan penyusun) tidak dapat membuka form
        $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertOk()
            ->assertSee('name="risk_temuan['.$finding->id.']"', false)->assertSee('Log Aktivitas — Perubahan Risk Temuan')
            // 4 tingkat Risk, urut Low → Medium → High → Extreme
            ->assertSeeInOrder(['Low</button>', 'Medium</button>', 'High</button>', 'Extreme</button>'], false);

        $payload = fn (array $extra) => Lhp::defaultsFromSpt($this->spt) + ['spt_id' => $this->spt->id, 'tanggal_lhp' => '2025-08-22'] + $extra;
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $payload(['risk_temuan' => [$finding->id => 'LOW']]))->assertRedirect();
        $lhp = Lhp::sole();

        // Risk berubah, tercatat di Log Aktivitas & Riwayat DTS, Ketua Tim + Anggota Tim diberi notifikasi
        $this->assertSame('LOW', $finding->fresh()->severity);
        $log = $lhp->riskLogs()->sole();
        $this->assertSame([$this->penyelia->id, 'High', 'Low', $finding->nomor_dts], [$log->user_id, $log->changes['before'], $log->changes['after'], $log->changes['nomor_dts']]);
        $this->assertSame('Risk diubah', last($finding->fresh()->dts_history)['action']);
        foreach ([$ketua, $anggota] as $member) {
            $this->assertContains('Risk temuan diubah Penyelia', $member->notifications()->pluck('data')->pluck('title')->all());
        }
        $this->assertNotContains('Risk temuan diubah Penyelia', $this->pj->notifications()->pluck('data')->pluck('title')->all());
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()->assertSee('Log Aktivitas — Perubahan Risk Temuan')->assertSee('data-lhp-risk-log-entry', false);

        // Tanpa perubahan (nilai sama) tidak menambah log; Administrator tidak dapat mengubah Risk
        $update = fn (User $user, string $risk) => $this->actingAs($user)->put(route('lhps.update', $lhp), [
            'spt_id' => $this->spt->id, 'judul_lhp' => $lhp->judul_lhp, 'tanggal_lhp' => '2025-08-22', 'risk_temuan' => [$finding->id => $risk],
        ]);
        $update($this->penyelia, 'LOW')->assertRedirect();
        $this->assertCount(1, $lhp->riskLogs());
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get(route('lhps.edit', $lhp))->assertOk()->assertDontSee('name="risk_temuan['.$finding->id.']"', false)->assertSee('Risk hanya dapat diubah oleh Penyelia SPT.');
        $update($admin, 'HIGH')->assertRedirect();
        $this->assertSame('LOW', $finding->fresh()->severity);

        // Penyelia mengubah lagi → log kedua (terbaru di atas)
        $update($this->penyelia, 'MEDIUM')->assertRedirect()->assertSessionHas('status', fn ($status) => str_contains($status, 'Risk 1 temuan diubah'));
        $this->assertSame(['Medium', 'Low'], $lhp->riskLogs()->map(fn ($log) => $log->changes['after'])->all());

        // Extreme (disimpan sebagai CRITICAL) juga dapat dipilih
        $update($this->penyelia, 'CRITICAL')->assertRedirect();
        $this->assertSame(['CRITICAL', 'Extreme'], [$finding->fresh()->severity, $finding->fresh()->risk_level]);
        $this->assertSame('Extreme', $lhp->riskLogs()->first()->changes['after']);
    }

    public function test_lhp_content_is_tidied_to_template_format_when_saved(): void
    {
        $finding = Finding::sole();
        $this->actingAs($this->penyelia)->get(route('lhps.create', ['spt' => $this->spt->id]))->assertOk()
            ->assertSee('data-lhp-tidy-note', false)->assertDontSee('Sinkronkan Ulang');

        $messy = '<p>&nbsp;</p><p style="font-size: 16pt; color: red;">Sesuai   Surat&nbsp;Tugas.<br><br>Paragraf kedua.</p><p>&nbsp;</p><p>&nbsp;</p>';
        $this->actingAs($this->penyelia)->post(route('lhps.store'), [
            'spt_id' => $this->spt->id, 'tanggal_lhp' => '2025-08-22', 'pembuka' => $messy,
            'penutup' => "  Demikian   laporan ini.\n\n\n\n\n\n\nTerima kasih.",
            'uraian_temuan' => [$finding->id => '<p style="font-family: Arial">Uraian&nbsp;&nbsp;temuan.</p><p><br></p>'],
        ] + Lhp::defaultsFromSpt($this->spt))->assertRedirect();
        $lhp = Lhp::sole();

        $this->assertSame('<p>Sesuai Surat Tugas.</p><p>Paragraf kedua.</p>', $lhp->pembuka);
        // Baris kosong buatan Penyelia dihormati, maksimal 3 beruntun
        $this->assertSame("Demikian laporan ini.\n\n\n\nTerima kasih.", $lhp->penutup);
        $this->assertSame('<p>Uraian temuan.</p>', $lhp->narratives()->sole()->uraian);
        // Isi awal Template (kesimpulan / daftar bernomor) tidak berubah bentuk
        $this->assertMatchesRegularExpression('~^<p>Berdasarkan hasil pengujian[^<]*</p><ol style="list-style-type:\s?decimal;"><li>~', $lhp->kesimpulan);

        // Tampilan review & cetak memakai isi yang sudah rapi; form edit juga
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()->assertSee('Sesuai Surat Tugas.')->assertDontSee('font-size: 16pt', false);
        $this->actingAs($this->pj)->get(route('lhps.print', $lhp))->assertOk()->assertSee('Paragraf kedua.')->assertDontSee('color: red', false);
        $this->actingAs($this->penyelia)->get(route('lhps.edit', $lhp))->assertOk()->assertDontSee('Sinkronkan Ulang')->assertDontSee('font-size: 16pt', false);
    }

    public function test_mtl_lists_approved_findings_per_block_and_review_attaches_the_signed_spt(): void
    {
        $approved = Finding::sole();
        $approved->directorates()->sync([Directorate::where('code', 'DO')->value('id')]);
        $recommendation = Recommendation::createFromFinding($approved->load('department'));
        // Status & keterangan tindak lanjut dari BATL (diterapkan ke rekomendasi)
        $recommendation->update(['status' => 'In Progress', 'progress_note' => 'Estimasi anggaran sedang disusun.']);
        Finding::create([
            'audit_engagement_id' => $approved->audit_engagement_id, 'spt_id' => $this->spt->id, 'department_id' => $approved->department_id,
            'title' => 'Temuan Masih Ditinjau', 'kondisi' => 'x', 'status' => 'DTS_ISSUED', 'dts_stage' => 'DTS',
        ]);
        $lhp = Lhp::create(Lhp::defaultsFromSpt($this->spt) + ['spt_id' => $this->spt->id, 'nomor_lhp' => 'LHP-T/2025', 'tanggal_lhp' => '2025-08-22', 'status' => 'DRAFT', 'created_by' => $this->penyelia->id]);

        // Rekomendasi MTL dari Kesimpulan DTS; tanda "(usulan tambahan)" tidak ikut tampil di MTL
        $approved->update(['kesimpulan_rekomendasi' => "1. Membuat estimasi anggaran.\n2. (usulan tambahan) Agar JKTOG memantau realisasi."]);
        $rows = $lhp->mtlRows();
        $this->assertCount(1, $rows); // hanya temuan yang disetujui Penyelia
        $this->assertSame(["1. Membuat estimasi anggaran.\n2. Agar JKTOG memantau realisasi."], $rows[0]['rekomendasi']);
        $this->assertSame(['Anggaran dan Realisasi Konsesi Pihak Ketiga', 'JKTOG', 'DO', 'In Progress', 'Estimasi anggaran sedang disusun.'],
            [$rows[0]['judul'], $rows[0]['uic'], $rows[0]['direktorat'], $rows[0]['status'], $rows[0]['keterangan']]);

        // SPT belum bertanda tangan: versi sistem + peringatan
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()
            ->assertSee('data-lhp-spt-unsigned', false)->assertDontSee('Temuan Masih Ditinjau')
            ->assertDontSee('Temuan 1.')->assertDontSee('Rekomendasi 1.')->assertDontSee('usulan tambahan')
            ->assertSeeInOrder(['Anggaran dan Realisasi Konsesi Pihak Ketiga', 'Agar JKTOG memantau realisasi.', 'UIC', 'Direktorat', 'Status Tindak Lanjut', 'Keterangan', 'Target Waktu', 'JKTOG', 'DO', 'In Progress', 'Estimasi anggaran sedang disusun.']);

        // SPT bertanda tangan sudah diunggah: Lampiran memuat berkas tersebut, bukan draft SPT
        Storage::disk('local')->put('spt-signed/ttd.pdf', '%PDF-1.4 test');
        $this->spt->update(['signed_file_path' => 'spt-signed/ttd.pdf', 'signed_file_name' => 'ttd.pdf', 'signed_uploaded_at' => now()]);
        foreach (['lhps.show', 'lhps.print'] as $route) {
            $this->actingAs($this->pj)->get(route($route, $lhp))->assertOk()
                ->assertSee('data-pdf-pages="'.route('spt.signed', $this->spt).'"', false)
                ->assertDontSee('data-lhp-spt-unsigned', false)
                ->assertDontSee('class="spt-paper', false);
        }
    }

    public function test_penyelia_edits_lhp_content_inline_in_review_mode(): void
    {
        $finding = Finding::sole();
        $pending = Finding::create([
            'audit_engagement_id' => $finding->audit_engagement_id, 'spt_id' => $this->spt->id, 'department_id' => $finding->department_id,
            'title' => 'Temuan Masih Ditinjau', 'kondisi' => 'x', 'status' => 'DTS_ISSUED', 'dts_stage' => 'DTS',
        ]);
        $lhp = Lhp::create(Lhp::defaultsFromSpt($this->spt) + ['spt_id' => $this->spt->id, 'nomor_lhp' => 'LHP-I/2025', 'tanggal_lhp' => '2025-08-22', 'status' => 'DRAFT', 'created_by' => $this->penyelia->id]);
        $ketua = User::where('first_name', 'Puti')->sole();
        $admin = $this->superAdmin();

        // Tombol "Edit di Review" & penanda isi hanya untuk Penyelia (Draft)
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertOk()
            ->assertSee('data-inline-start', false)->assertSee(route('lhps.inline', $lhp), false)
            ->assertSee('data-lhp-field="kesimpulan"', false)->assertSee('data-lhp-narrative="'.$finding->id.'"', false)
            // Ruang kerja review: bagian Laporan & uraian tiap temuan
            ->assertSee('data-rvw-chip="kesimpulan"', false)->assertSee('data-rvw-chip="temuan-'.$finding->id.'"', false)->assertSee('Kelengkapan Isi');
        foreach ([$ketua, $this->pj, $admin] as $user) {
            $this->actingAs($user)->get(route('lhps.show', $lhp))->assertOk()->assertDontSee('data-inline-start', false);
            $this->actingAs($user)->patchJson(route('lhps.inline', $lhp), ['fields' => ['pembuka' => '<p>x</p>']])->assertForbidden();
        }

        // Simpan dari review: dirapikan, baris kosong buatan Penyelia dipertahankan (maks. 3), field lain diabaikan
        $this->actingAs($this->penyelia)->patchJson(route('lhps.inline', $lhp), [
            'fields' => [
                'pembuka' => '<p style="color:red">Paragraf satu.</p><p><br></p><p><br></p><p>Paragraf dua.</p>'.str_repeat('<p><br></p>', 5).'<p>Tiga.</p>',
                'penutup' => "Demikian.\n\n\n\n\n\nTerima kasih.",
                'nomor_lhp' => 'DIRETAS', 'status' => 'APPROVED',
            ],
            'narratives' => [$finding->id => '<p>Uraian&nbsp;&nbsp;dari review.</p>', $pending->id => '<p>Tidak boleh.</p>'],
        ])->assertOk()->assertJson(['ok' => true]);

        $lhp->refresh();
        $this->assertSame("<p>Paragraf satu.</p><p>\u{00A0}</p><p>\u{00A0}</p><p>Paragraf dua.</p><p>\u{00A0}</p><p>\u{00A0}</p><p>\u{00A0}</p><p>Tiga.</p>", $lhp->pembuka);
        $this->assertSame("Demikian.\n\n\n\nTerima kasih.", $lhp->penutup);
        $this->assertSame(['LHP-I/2025', 'DRAFT'], [$lhp->nomor_lhp, $lhp->status]);
        $this->assertSame([$finding->id => '<p>Uraian dari review.</p>'], $lhp->narrativeTexts());

        // Setelah diajukan (bukan Draft lagi) tidak dapat diedit di review
        $lhp->update(['status' => 'PENDING_APPROVAL']);
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertDontSee('data-inline-start', false);
        $this->actingAs($this->penyelia)->patchJson(route('lhps.inline', $lhp), ['fields' => ['pembuka' => '<p>x</p>']])->assertForbidden();
    }
}
