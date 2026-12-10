<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use App\Support\KkpDtsSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FindingDtsTest extends TestCase
{
    use RefreshDatabase;

    private User $anggota;

    private User $ketua;

    private User $penyelia;

    private User $pj;

    private User $admin;

    private Department $department;

    private AuditEngagement $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-25 09:00:00');

        $this->anggota = User::factory()->create(['first_name' => 'Lidya', 'last_name' => 'Laksmi']);
        $this->ketua = User::factory()->create(['first_name' => 'Agata', 'last_name' => 'Pamungkas']);
        $this->penyelia = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Barus']);
        $this->pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $this->admin = $this->superAdmin(); // hapus temuan hanya oleh Administrator
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-004/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->anggota->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $this->department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->ketua->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'DTS',
        ]);
        // 1 KKP = 1 DTS: nomor DTS mengikuti nomor KKP engagement
        $this->kkp($this->engagement, 'KKP-2026-010');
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
            'department_id' => $this->department->id,
            'title' => 'Duplikasi Pembayaran Vendor',
            'classification' => 'Compliance',
            'severity' => 'HIGH',
            'pic' => 'Controller - Finance',
            'assigned_to' => $this->anggota->id,
            'kondisi' => 'Terdapat 3 pembayaran ganda.',
            'kriteria' => 'SOP Pembayaran Vendor.',
            'sebab' => 'Tidak ada kontrol duplikasi.',
            'akibat' => 'Kerugian Rp120 juta.',
            'rekomendasi' => 'Aktifkan kontrol duplikasi pembayaran di ERP.',
        ];
    }

    private function act(User $user, Finding $finding, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->patch(route('findings.workflow', $finding), array_filter(['action' => $action, 'note' => $note]));
    }

    public function test_kkp_sections_build_one_dts_and_index_shows_kkp_approval(): void
    {
        // Pencatatan manual sudah tidak ada: temuan hanya terbentuk dari Judul KKP
        $this->assertFalse(Route::has('findings.create'));
        $this->assertFalse(Route::has('findings.store'));

        $first = $this->kkpFinding($this->engagement, ['title' => 'Duplikasi Pembayaran Vendor', 'kondisi' => 'Terdapat 3 pembayaran ganda.'], 'submitted', $this->anggota->id);
        $second = $this->kkpFinding($this->engagement, ['title' => 'Budget Variance', 'severity' => 'LOW', 'target_selesai' => '2026-09-01', 'classification' => 'Process', 'pic' => 'Budget Head']);

        // 1 KKP = 1 DTS: Kode Temuan = nomor DTS (mengikuti nomor KKP) + urutan Judul KKP
        $this->assertSame(['DTS-2026-010-01', 'DTS-2026-010-02'], [$first->nomor_dts, $second->nomor_dts]);
        $this->assertSame(['Draft DTS', 'DTS_DRAFT', $this->engagement->spt_id, $this->anggota->id], [$first->dts_stage, $first->status, $first->spt_id, $first->assigned_to]);
        $this->assertSame('DTS-2026-010', Finding::documentNumber($this->engagement));
        $this->assertSame(0, Recommendation::count());

        // Kolom DTS dilengkapi lewat Edit DTS; Risk Rating hanya High / Medium / Low
        $this->actingAs($this->admin)->put(route('findings.update', $first), $this->payload(['pic' => '']))->assertSessionHasErrors('pic');
        $this->actingAs($this->admin)->put(route('findings.update', $first), $this->payload(['severity' => 'URGENT']))->assertSessionHasErrors('severity'); // Risk: Extreme / High / Medium / Low
        $this->actingAs($this->admin)->put(route('findings.update', $first), $this->payload())->assertSessionHasNoErrors();

        $response = $this->actingAs($this->penyelia)->get(route('findings.index'));
        $response->assertOk()->assertSee('Cari DTS / temuan...')->assertDontSee('Catat Temuan Baru')
            ->assertSee('Daftar Temuan Sementara')->assertDontSee('Audit Findings')->assertSee('KKP Belum Disetujui')
            ->assertSee('ID DTS')->assertSee('Judul Daftar Temuan Sementara')->assertDontSee('Finding ID')->assertDontSee('Finding Title')
            // DTS tanpa batas waktu: tidak ada status Open / Overdue, kartu & filter mengikuti tinjauan temuan
            ->assertDontSee('>Overdue<', false)->assertDontSee('statusLabels[item.status]', false)->assertSee('Menunggu Tinjauan')->assertSee('Disetujui Penyelia');
        $row = $response->viewData('rows')->sole();
        $this->assertSame(['DTS-2026-010', 'AE-2026-001', 'Finance', 2, 1], [$row['code'], $row['engagement'], $row['department'], $row['total'], $row['approved']]);
        // Tampilan baru: tahun, peran user (DTS Saya), sebaran risiko
        $this->assertSame(['2026', true, ['Penyelia']], [$row['year'], $row['mine'], $row['roles']]);
        $this->assertSame(['High' => 1, 'Low' => 1], collect($row['risks'])->sortKeys()->all());
        $response->assertSee('DTS Saya')->assertSee('Extreme / High Risk');
        [$a, $b] = $row['items'];
        $this->assertSame(['DTS-2026-010-01', 'Duplikasi Pembayaran Vendor', 'submitted', 'Menunggu approval Ketua Tim', 'Compliance', 'High', 'Controller - Finance', 'Open', 'Draft DTS'],
            [$a['code'], $a['title'], $a['kkp']['key'], $a['kkp']['label'], $a['classification'], $a['risk'], $a['pic'], $a['status'], $a['stage']]);
        // KKP disetujui, tetapi review awal & validasi DTS oleh Ketua Tim belum selesai
        $this->assertSame(['approved', 'KKP Disetujui', 'ketua', 'Menunggu ditinjau Ketua Tim', 'Overdue', 'Low'],
            [$b['kkp']['key'], $b['kkp']['label'], $b['review']['key'], $b['review']['label'], $b['status'], $b['risk']]);
        // KKP belum disetujui → temuan belum dapat ditinjau
        $this->assertSame(['blocked', 'Menunggu KKP disetujui'], [$a['review']['key'], $a['review']['label']]);
        $this->assertSame(0, $row['reviewed']);
        // "Lihat DTS" membuka mode DTS (aksi untuk seluruh temuan)
        $this->assertSame(route('findings.show', [$first, 'scope' => 'dts']), $row['url']);
        $this->assertSame([1, 1], [$response->viewData('high'), $response->viewData('pendingKkp')]);
        $response->assertDontSee('>Critical<', false); // kartu & tab Critical sudah dihapus
    }

    public function test_edit_form_and_dts_document_follow_template(): void
    {
        $finding = $this->kkpFinding($this->engagement, [
            'title' => 'Duplikasi Pembayaran Vendor', 'kondisi' => 'Terdapat 3 pembayaran ganda.', 'kriteria' => 'SOP Pembayaran Vendor.',
            'rekomendasi' => 'Aktifkan kontrol duplikasi pembayaran di ERP.', 'classification' => 'Compliance', 'severity' => 'HIGH',
            'pic' => 'Controller - Finance', 'tanggapan_auditee' => 'Auditee setuju.', 'target_selesai' => '2026-12-31',
            'potensi_exposure' => '120000000', 'rencana_tindak_lanjut' => 'Mengaktifkan kontrol duplikasi di ERP.',
        ]);

        $this->actingAs($this->admin)->get(route('findings.edit', $finding))
            ->assertOk()->assertSee('Edit DTS-2026-010')->assertSee('Temuan No. 1')->assertDontSee('Catat Temuan Baru')
            ->assertSee('Tanggapan Auditee (Substantif) saat Exit Meeting')->assertSee('Rencana Tindak Lanjut')->assertDontSee('Target Waktu Penyelesaian')
            ->assertSee('KKP-2026-010 · KKP 1')->assertDontSee('KOMENTAR PEJABAT');

        // Template DTS revisi: kop, I. Informasi Penugasan, II. Daftar Temuan (blok per temuan), tanda tangan
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))
            ->assertOk()
            ->assertSeeInOrder([
                'DAFTAR TEMUAN SEMENTARA (DTS)', 'Finance Department Audit', 'Ref.:', 'CITILINK/JKTDZQG/ST-004/2026',
                'I. INFORMASI PENUGASAN', 'No. Dokumen DTS', 'DTS-2026-010', 'Unit / Divisi Auditee', 'Finance',
                'No. Surat Tugas', 'CITILINK/JKTDZQG/ST-004/2026', 'Periode Audit', '16 Januari 2026 s.d. 29 Mei 2026',
                'Ketua Tim Audit', 'Agata Pamungkas', 'Anggota Tim Audit', 'Lidya Laksmi',
                'II. DAFTAR TEMUAN', 'Keterangan Risk Rating',
                'TEMUAN NO. 1', 'Kode Temuan: DTS-2026-010-01', 'Judul Temuan', 'Duplikasi Pembayaran Vendor',
                'Klasifikasi Temuan', 'Compliance', 'Risk Rating', 'High',
                'Potensi Exposure (Rp)', 'Rp 120.000.000', 'Unit / PIC Penanggung Jawab (Auditi)', 'Controller - Finance',
                'Kondisi', 'Terdapat 3 pembayaran ganda.', 'Kriteria (sebutkan referensi SOP / Kebijakan / Peraturan)', 'SOP Pembayaran Vendor.',
                'Sebab', 'Akibat', 'Rekomendasi', 'Aktifkan kontrol duplikasi pembayaran di ERP.',
                'Tanggapan Auditee (Substantif) saat Exit Meeting', 'Auditee setuju.',
                'Rencana Tindak Lanjut (Kesepakatan Exit Meeting)', 'Mengaktifkan kontrol duplikasi di ERP.',
                'Ketua Tim,', 'Agata Pamungkas — Ketua Tim', 'Penyelia,', 'Dirk Barus — Penyelia', 'Mengetahui &amp; Menyetujui,', 'Perwakilan Auditee,',
            ], false)
            ->assertDontSee('KKP atas temuan ini belum disetujui Ketua Tim');

        $this->actingAs($this->anggota)->get(route('findings.print', $finding))->assertOk()
            ->assertSee('DAFTAR TEMUAN SEMENTARA (DTS)')->assertSee('data-footer="PT. CITILINK INDONESIA — Satuan Pengawasan Intern"', false)->assertSee('data-dts-document', false);
    }

    public function test_draft_dts_follows_kkp_until_ketua_tim_approves_the_section(): void
    {
        $finding = $this->kkpFinding($this->engagement, ['title' => 'Duplikasi Pembayaran Vendor', 'kondisi' => 'Kondisi dari KKP.'], 'draft', $this->anggota->id);
        $section = $finding->section;
        $paper = $section->paper;
        $review = fn (User $user, string $action, ?string $note = null) => $this->actingAs($user)
            ->patch(route('working-papers.sections.review', [$paper, $section]), array_filter(['action' => $action, 'review_note' => $note]));

        // DRAFT DTS: belum dapat dilanjutkan sebelum KKP disetujui Ketua Tim
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertSee('DRAFT DTS — KKP atas temuan ini belum disetujui Ketua Tim')
            ->assertDontSee('data-penyelia-action', false); // tombol Penyelia hanya untuk Penyelia
        // KKP belum disetujui: tidak ada tombol peran di bar (tanpa tombol nonaktif yang membingungkan)
        $this->actingAs($this->penyelia)->get(route('findings.show', $finding))
            ->assertDontSee('data-penyelia-action', false)->assertSee('KKP belum disetujui');
        $this->act($this->ketua, $finding, 'to_dts')->assertSessionHasErrors('action');
        $this->assertSame('Draft DTS', $finding->fresh()->dts_stage);

        // Kolom DTS dapat dilengkapi, tetapi judul & uraian mengikuti KKP
        $this->actingAs($this->anggota)->get(route('findings.edit', $finding))->assertOk()->assertSee('Mengikuti KKP')
            ->assertSee('data-dts-kesimpulan', false)->assertSee('name="findings['.$finding->id.'][kesimpulan_temuan]"', false);
        $this->actingAs($this->anggota)->put(route('findings.update', $finding), $this->payload([
            'kondisi' => 'Diubah di DTS.', 'pic' => 'Treasury Head',
            // Kesimpulan (teks bebas) per temuan: sumber Matriks Tindak Lanjut di Laporan Audit
            'kesimpulan_temuan' => '• Terdapat pembayaran ganda.', 'kesimpulan_rekomendasi' => '1. Agar Finance mengaktifkan kontrol duplikasi.',
        ]))->assertRedirect(route('findings.show', $finding));
        $this->assertSame(['Kondisi dari KKP.', 'Treasury Head', '• Terdapat pembayaran ganda.', '1. Agar Finance mengaktifkan kontrol duplikasi.'],
            [$finding->fresh()->kondisi, $finding->fresh()->pic, $finding->fresh()->kesimpulan_temuan, $finding->fresh()->kesimpulan_rekomendasi]);
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))
            ->assertSeeInOrder(['Rencana Tindak Lanjut', 'Kesimpulan', 'Temuan', '• Terdapat pembayaran ganda.', 'Rekomendasi', '1. Agar Finance mengaktifkan kontrol duplikasi.']);

        // Isi KKP berubah → Draft DTS ikut berubah
        $section->update(['kondisi' => '<p>Kondisi KKP diperbarui.</p>']);
        KkpDtsSync::syncSection($section->fresh(), $paper);
        $this->assertSame('<p>Kondisi KKP diperbarui.</p>', $finding->fresh()->kondisi); // isi editor KKP ikut (HTML)

        // Penyusun mengajukan; luar penyusun tidak dapat; Ketua Tim mengembalikan (wajib catatan) lalu menyetujui
        $review($this->penyelia, 'submit')->assertForbidden();
        $review($this->anggota, 'submit')->assertSessionHasNoErrors();
        $this->assertSame('submitted', $section->fresh()->review_status);
        $this->assertSame('In Review', $paper->fresh()->status);
        $this->assertContains('KKP 1 — Duplikasi Pembayaran Vendor menunggu approval Anda', $this->ketua->notifications()->get()->pluck('data.title')->all());
        $review($this->anggota, 'approve')->assertForbidden();
        $review($this->ketua, 'return')->assertSessionHasErrors('review_note');
        $review($this->ketua, 'return', 'Lengkapi bukti.')->assertSessionHasNoErrors();
        $this->assertSame(['returned', 'In Progress'], [$section->fresh()->review_status, $paper->fresh()->status]);
        $review($this->anggota, 'submit');
        $review($this->ketua, 'approve')->assertSessionHasNoErrors();
        $this->assertSame(['approved', $this->ketua->id], [$section->fresh()->review_status, $section->fresh()->reviewed_by]);
        $this->assertSame('Reviewed', $paper->fresh()->status);
        $this->assertContains('KKP 1 — Duplikasi Pembayaran Vendor disetujui Ketua Tim', $this->anggota->notifications()->get()->pluck('data.title')->all());

        // Setelah KKP disetujui: banner hilang, DTS dapat dilanjutkan, tetapi belum "Disetujui oleh Ketua Tim"
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertDontSee('KKP atas temuan ini belum disetujui Ketua Tim')
            ->assertSee('Menunggu Ditinjau oleh Ketua Tim')->assertSee('&#10003; KKP sudah Disetujui', false)
            ->assertDontSee('&#10003; Disetujui oleh Ketua Tim', false)->assertDontSee('Ditinjau Penyelia')
            // Status per peran: progres seluruh temuan dalam DTS
            ->assertSee('1 Temuan sudah diajukan')->assertSee('Belum ada temuan disetujui');
        // Ketua Tim membuka temuan → tercatat "Ditinjau oleh Ketua Tim" (sekali) + tombol Setujui Temuan
        $this->actingAs($this->ketua)->get(route('findings.show', $finding))->assertSee('data-ketua-action="to_dts"', false)
            ->assertSee('Ditinjau oleh Ketua Tim')->assertSee('Setujui Temuan')->assertDontSee('Review (Ketua Tim)')->assertDontSee('Menunggu Ditinjau oleh Ketua Tim');
        $this->actingAs($this->ketua)->get(route('findings.show', $finding));
        $this->assertSame(1, collect($finding->fresh()->dts_history)->where('action', 'Ditinjau oleh Ketua Tim')->count());
        $this->assertNotNull($finding->fresh()->ketua_review_started_at);
        // Review Ketua Tim = review awal sekaligus validasi: langsung "Disetujui oleh Ketua Tim"
        $this->act($this->ketua, $finding, 'to_dts');
        $this->assertSame('DTS', $finding->fresh()->dts_stage);
        $this->assertNotNull($finding->fresh()->ketua_validated_at);
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertSee('&#10003; Disetujui oleh Ketua Tim', false)
            ->assertSee('1 Temuan telah Disetujui');
        $this->act($this->ketua, $finding, 'validate')->assertSessionHasErrors('action'); // langkah validasi terpisah sudah dihapus
        $this->assertFalse($section->fresh()->canEdit($this->anggota));
        // Dibuka kembali hanya selama temuan masih Draft DTS
        $review($this->ketua, 'return', 'Buka lagi.')->assertSessionHasErrors('review');
        $this->assertSame('approved', $section->fresh()->review_status);
    }

    public function test_lihat_dts_applies_workflow_to_every_eligible_temuan(): void
    {
        $first = $this->kkpFinding($this->engagement, ['title' => 'Temuan Satu', 'target_selesai' => '2026-12-31']);
        $second = $this->kkpFinding($this->engagement, ['title' => 'Temuan Dua', 'target_selesai' => '2026-12-31']);
        $pending = $this->kkpFinding($this->engagement, ['title' => 'Temuan Belum Disetujui'], 'submitted', $this->anggota->id);
        $bulk = fn (User $user, string $action, ?string $note = null) => $this->actingAs($user)
            ->patch(route('findings.workflow', $first), array_filter(['action' => $action, 'note' => $note, 'scope' => 'dts']));
        $stages = fn () => Finding::orderBy('nomor_dts')->pluck('dts_stage')->all();

        // Mode DTS: tabel seluruh temuan + tombol aksi dengan jumlah temuan yang memenuhi syarat
        $this->actingAs($this->ketua)->get(route('findings.show', [$first, 'scope' => 'dts']))->assertOk()
            ->assertSee('data-dts-scope-table', false)->assertSee('data-dts-bulk-form', false)
            // Ruang kerja review: satu item per temuan, data dokumen menunjuk letaknya di dokumen
            ->assertSee('data-rvw-chip="'.$first->id.'"', false)->assertSee('data-dts-field="kondisi"', false)->assertSee('Buka temuan ini saja')
            ->assertSeeInOrder(['Setujui Temuan', '2 temuan'])->assertDontSee('Validasi DTS')
            // Ketua Tim membuka Lihat DTS → seluruh temuan gilirannya tercatat sedang ditinjau
            ->assertSeeInOrder(['DTS-2026-010-01', 'Temuan Satu', 'Ditinjau oleh Ketua Tim', 'DTS-2026-010-02', 'Temuan Dua', 'Ditinjau oleh Ketua Tim', 'DTS-2026-010-03', 'KKP belum disetujui']);
        $this->assertSame([true, true, false], Finding::orderBy('nomor_dts')->get()->map(fn ($f) => $f->ketua_review_started_at !== null)->all());
        $statusOf = fn () => $this->actingAs($this->ketua)->get(route('findings.show', [$first, 'scope' => 'dts']))->getContent();
        // Mode satu temuan (View): tanpa aksi massal
        $this->actingAs($this->ketua)->get(route('findings.show', $first))->assertDontSee('data-dts-bulk-form', false)->assertSee('Lihat seluruh DTS');

        // Review Ketua Tim (sekaligus validasi) untuk seluruh temuan yang KKP-nya disetujui (temuan ketiga dilewati)
        $bulk($this->anggota, 'to_dts')->assertForbidden();
        $bulk($this->ketua, 'to_dts')->assertSessionHas('status', 'Temuan disetujui Ketua Tim: 2 temuan (DTS-2026-010-01, DTS-2026-010-02).');
        $this->assertSame(['DTS', 'DTS', 'Draft DTS'], $stages());
        $this->assertSame(2, Finding::whereNotNull('ketua_validated_at')->count());
        $bulk($this->ketua, 'to_dts')->assertSessionHasErrors('action'); // tidak ada lagi yang memenuhi syarat
        $this->actingAs($this->ketua)->get(route('findings.show', [$first, 'scope' => 'dts']))
            ->assertSee('2 Temuan telah Disetujui')->assertSee('Menunggu Ditinjau oleh Penyelia');

        // Penyelia membuka Lihat DTS → "Ditinjau Penyelia"; satu klik Setujui (review lanjutan sekaligus setujui)
        $this->actingAs($this->penyelia)->get(route('findings.show', [$first, 'scope' => 'dts']))->assertSee('Ditinjau Penyelia')
            ->assertSeeInOrder(['Setujui (Penyelia)', '2 temuan'])->assertDontSee('Review Lanjutan');
        $bulk($this->penyelia, 'approve_penyelia', 'Sesuai.');
        $this->assertStringContainsString('Sudah Disetujui oleh Penyelia', $statusOf());
        // Persetujuan Penyelia = DTS final (tanpa persetujuan Penanggungjawab)
        $this->assertSame(['Persetujuan', 'Persetujuan', 'Draft DTS'], $stages());
        $this->assertSame(2, Finding::whereNotNull('penyelia_approved_at')->count());
        // Rekomendasi tidak lagi dibuat dari DTS (diisi dari Matriks Tindak Lanjut Laporan)
        $this->assertSame(0, Recommendation::count());
        $this->assertSame('Sesuai.', last($first->fresh()->dts_history)['note']);
        // Satu notifikasi untuk seluruh temuan yang diproses
        $this->assertContains('DTS disetujui Penyelia — siap dituangkan ke Laporan & Matriks Tindak Lanjut (2 temuan)', $this->pj->notifications()->get()->pluck('data.title')->all());
        $this->assertNull($pending->fresh()->penyelia_approved_at);

        // Cetak dari Lihat DTS: hanya temuan yang sudah disetujui Penyelia
        $this->actingAs($this->ketua)->get(route('findings.show', [$first, 'scope' => 'dts']))
            ->assertSee(route('findings.print', [$first, 'scope' => 'dts']), false);
        $this->actingAs($this->ketua)->get(route('findings.print', [$first, 'scope' => 'dts']))->assertOk()
            ->assertSeeInOrder(['TEMUAN NO. 1', 'Temuan Satu', 'TEMUAN NO. 2', 'Temuan Dua'])->assertDontSee('Temuan Belum Disetujui');
        // Cetak dari View: hanya temuan itu, dengan nomor aslinya
        $this->actingAs($this->ketua)->get(route('findings.show', $second))->assertSee('Cetak Temuan');
        $this->actingAs($this->ketua)->get(route('findings.print', $second))->assertOk()
            ->assertSee('TEMUAN NO. 2')->assertSee('Temuan Dua')->assertDontSee('Temuan Satu')->assertDontSee('TEMUAN NO. 1');
        $this->actingAs($this->ketua)->get(route('findings.print', $pending))->assertOk()
            ->assertSee('TEMUAN NO. 3')->assertSee('Temuan Belum Disetujui')->assertDontSee('Temuan Dua');

        // Penanggungjawab hanya melihat DTS: tanpa tombol aksi, tidak dapat mengembalikan
        $this->actingAs($this->pj)->get(route('findings.show', [$first, 'scope' => 'dts']))->assertOk()
            ->assertSee('Hanya melihat DTS')->assertDontSee('data-bulk-form', false)->assertDontSee('Persetujuan Akhir');
        $bulk($this->pj, 'approve_final')->assertSessionHasErrors('action');
    }

    public function test_edit_dts_shows_every_temuan_and_saves_them_together(): void
    {
        Storage::fake(AuditDocument::FILE_DISK);
        $draft = $this->kkpFinding($this->engagement, ['title' => 'Temuan Draft', 'kondisi' => 'Kondisi KKP.'], 'draft', $this->anggota->id);
        $approved = $this->kkpFinding($this->engagement, ['title' => 'Temuan Disetujui']);
        $third = $this->kkpFinding($this->engagement, ['title' => 'Temuan Ketiga']);
        $field = fn (Finding $f, array $overrides = []) => $overrides + [
            'department_id' => $this->department->id, 'classification' => 'Process', 'severity' => 'LOW', 'pic' => 'Finance Head',
            'title' => $f->title, 'kondisi' => $f->kondisi, 'kriteria' => $f->kriteria, 'sebab' => $f->sebab, 'akibat' => $f->akibat, 'rekomendasi' => $f->rekomendasi,
        ];

        // Edit DTS dari temuan mana pun memuat seluruh temuan dalam DTS (Temuan No. 1 s.d. 3)
        $this->actingAs($this->anggota)->get(route('findings.edit', $approved))->assertOk()
            ->assertSeeInOrder(['Edit DTS-2026-010', 'Temuan No. 1', 'Temuan Draft', 'DTS-2026-010-01', 'Temuan No. 2', 'Temuan Disetujui', 'DTS-2026-010-02', 'Temuan No. 3', 'DTS-2026-010-03'])
            ->assertSee('name="findings['.$draft->id.'][pic]"', false)->assertSee('name="findings['.$third->id.'][attachments][kondisi][]"', false)
            ->assertSee('Simpan Semua');

        // Satu temuan tidak valid: tidak ada yang tersimpan, galat menyebut kode temuannya
        $this->actingAs($this->anggota)->put(route('findings.update', $approved), ['findings' => [
            $draft->id => $field($draft, ['pic' => 'PIC Draft']),
            $approved->id => $field($approved, ['pic' => '']),
        ]])->assertSessionHasErrors(["findings.{$approved->id}.pic"]);
        $this->assertNull($draft->fresh()->pic);

        // Disimpan sekaligus; judul & uraian temuan Draft (KKP belum disetujui) tetap mengikuti KKP
        $this->actingAs($this->anggota)->put(route('findings.update', $approved), ['findings' => [
            $draft->id => $field($draft, ['pic' => 'PIC Draft', 'kondisi' => 'Diubah di DTS.']),
            $approved->id => $field($approved, ['pic' => 'PIC Disetujui', 'akibat' => 'Akibat baru.', 'target_selesai' => '2026-12-31']),
            $third->id => $field($third, ['severity' => 'HIGH', 'attachments' => ['kondisi' => [UploadedFile::fake()->create('bukti.pdf', 10)]]]),
        ]])->assertRedirect(route('findings.show', $approved))->assertSessionHas('status', 'DTS DTS-2026-010 diperbarui (3 temuan).');

        $this->assertSame(['PIC Draft', 'Kondisi KKP.', 'LOW'], [$draft->fresh()->pic, $draft->fresh()->kondisi, $draft->fresh()->severity]);
        $this->assertSame(['PIC Disetujui', 'Akibat baru.'], [$approved->fresh()->pic, $approved->fresh()->akibat]);
        $this->assertNull($approved->fresh()->target_selesai); // Target Waktu tidak diisi di DTS (ditetapkan di LHP)
        $this->assertSame(['HIGH', ['bukti.pdf']], [$third->fresh()->severity, $third->fresh()->attachments->pluck('file_name')->all()]);

        // Temuan yang sudah lewat tahap DTS tidak diubah lewat form ini
        $approved->forceFill(['dts_stage' => 'Persetujuan'])->saveQuietly();
        $this->actingAs($this->anggota)->get(route('findings.edit', $draft))->assertOk()->assertSee('tidak dapat diubah dari form ini');
        $this->actingAs($this->anggota)->put(route('findings.update', $draft), ['findings' => [
            $approved->id => $field($approved, ['pic' => 'Tidak boleh']),
        ]])->assertRedirect();
        $this->assertSame('PIC Disetujui', $approved->fresh()->pic);
    }

    /** Form DTS memakai editor rich text seperti KKP: penggaris, tabel, jenis/ukuran huruf, tempel chart/gambar. */
    public function test_dts_form_uses_rich_editor_with_tables_and_pasted_charts(): void
    {
        Storage::fake(Lhp::IMAGE_DISK);
        $finding = $this->kkpFinding($this->engagement, ['title' => 'Kegagalan Pembayaran']);

        $this->actingAs($this->anggota)->get(route('findings.edit', $finding))->assertOk()
            ->assertSee('vendor/tinymce/tinymce.min.js', false)->assertSee('class="dts-form', false)
            ->assertSee('name="findings['.$finding->id.'][kondisi]"', false)->assertSee('data-dts-editor', false)
            ->assertSee('data-upload-url="'.route('findings.images.store', $finding).'"', false);

        // Chart / gambar yang ditempel diunggah oleh penyusun DTS; pihak lain tidak dapat mengunggah
        $this->actingAs($this->penyelia)->post(route('findings.images.store', $finding), ['file' => UploadedFile::fake()->image('chart.png')])->assertForbidden();
        $location = $this->actingAs($this->anggota)->post(route('findings.images.store', $finding), ['file' => UploadedFile::fake()->image('chart.png')])
            ->assertOk()->json('location');
        $this->assertStringStartsWith('/lhp-images/', $location);

        // Editor kosong = belum diisi
        $this->actingAs($this->anggota)->put(route('findings.update', $finding), $this->payload(['akibat' => '<p>&nbsp;</p>']))->assertSessionHasErrors('akibat');

        // Tabel tempelan (ukuran Word 8pt mengikuti template), chart terunggah, huruf pilihan penyusun tetap; base64 & skrip dibuang
        $this->actingAs($this->anggota)->put(route('findings.update', $finding), $this->payload([
            'kondisi' => '<p>Rekap:</p><table><tbody><tr><td><p><span style="font-size:8pt;">7.317.175.352</span></p></td></tr></tbody></table>'
                .'<p><img src="'.$location.'" alt="Chart"></p><p><img src="data:image/png;base64,AAAA"></p><script>alert(1)</script>',
            'tanggapan_auditee' => '<p><span class="ams-fs" style="font-size: 11pt; font-family: Tahoma, Geneva, sans-serif;">Setuju.</span></p>',
        ]))->assertSessionHasNoErrors();

        $finding->refresh();
        $this->assertStringContainsString('<td><p>7.317.175.352</p></td>', $finding->kondisi);
        $this->assertStringContainsString('<img src="'.$location.'" alt="Chart"', $finding->kondisi);
        $this->assertStringNotContainsString('data:image', $finding->kondisi);
        $this->assertStringNotContainsString('alert(1)', $finding->kondisi);
        $this->assertStringContainsString('class="ams-fs" style="font-size:11pt;font-family:Tahoma, Geneva, sans-serif;"', $finding->tanggapan_auditee);
        $this->assertSame("Rekap:\n7.317.175.352", $finding->plainText('kondisi')); // ringkasan / MTL / rekomendasi tanpa tag

        // Dokumen DTS menampilkan tabel & chart apa adanya
        $this->actingAs($this->ketua)->get(route('findings.show', $finding))->assertOk()
            ->assertSee('<div class="dtsr-rich">', false)->assertSee('<td><p>7.317.175.352</p></td>', false)->assertSee('src="'.$location.'"', false)
            ->assertSee('[Gambar / chart]'); // panel ringkasan tinjauan menandai chart, bukan "Belum diisi"

        // Gambar hanya untuk yang boleh membuka DTS-nya
        $this->actingAs($this->ketua)->get($location)->assertOk();
        $this->actingAs(User::factory()->create())->get($location)->assertForbidden();
    }

    public function test_sections_without_finding_elements_do_not_form_dts(): void
    {
        $paper = WorkingPaper::where('audit_engagement_id', $this->engagement->id)->sole()->load('engagement');
        $section = WorkingPaperSection::create(['working_paper_id' => $paper->id, 'position' => 1, 'title' => 'Pengujian Sesuai', 'kondisi' => 'Sesuai SOP.']);

        $this->assertNull(KkpDtsSync::syncSection($section, $paper));
        $this->assertSame(0, Finding::count());

        $section->update(['kriteria' => 'SOP.', 'rekomendasi' => 'Pertahankan.']);
        $finding = KkpDtsSync::syncSection($section->fresh(), $paper);
        $this->assertSame(['DTS-2026-010-01', 'Pengujian Sesuai'], [$finding->nomor_dts, $finding->title]);

        // Unsur temuan dihapus dari KKP → Draft DTS ikut terhapus
        $section->update(['rekomendasi' => null]);
        KkpDtsSync::syncSection($section->fresh()->load('finding'), $paper);
        $this->assertSame(0, Finding::count());
    }

    public function test_anggota_and_ketua_tim_edit_dts_and_supervisors_are_notified(): void
    {
        $titles = fn (User $user) => $user->notifications()->get()->sortBy('created_at')->pluck('data.title')->values()->all();
        $outsider = User::factory()->create();
        $first = $this->kkpFinding($this->engagement, ['title' => 'Duplikasi Pembayaran Vendor'], 'approved', $this->anggota->id);

        // Tidak ada tombol / link pencatatan manual di mana pun
        foreach ([$this->penyelia, $this->pj, $outsider, $this->anggota, $this->ketua] as $user) {
            $this->actingAs($user)->get(route('findings.index'))->assertOk()->assertDontSee('Catat Temuan');
            $this->actingAs($user)->get(route('audit-engagements.show', $this->engagement))->assertDontSee('+ Catat Temuan');
        }

        // Penyelia dapat membuka DTS tanpa mengubahnya
        $this->actingAs($this->penyelia)->get(route('findings.show', $first))->assertOk()->assertDontSee('Edit DTS');

        // Setiap langkah berikutnya: ubah isi, naik ke DTS, validasi, pengajuan, persetujuan
        $this->actingAs($this->ketua)->put(route('findings.update', $first), $this->payload(['target_selesai' => '2026-12-31']))->assertRedirect();
        $this->act($this->ketua, $first, 'to_dts');
        $this->act($this->penyelia, $first, 'approve_penyelia');
        // Persetujuan Penyelia = DTS final; Penanggungjawab hanya menerima kabar (pelaku tidak menerima notifikasinya sendiri)
        $this->assertSame('Persetujuan', $first->fresh()->dts_stage);
        $this->assertContains('DTS disetujui Penyelia — siap dituangkan ke Laporan & Matriks Tindak Lanjut', $titles($this->pj));
        $this->assertNotContains('DTS disetujui Penyelia — siap dituangkan ke Laporan & Matriks Tindak Lanjut', $titles($this->penyelia));
        $this->assertContains('DTS diperbarui', $titles($this->penyelia));
        $this->assertContains('Temuan DTS disetujui Ketua Tim — menunggu ditinjau Penyelia', $titles($this->pj));
        $this->assertContains('DTS disetujui Penyelia — siap dituangkan ke Laporan & Matriks Tindak Lanjut', $titles($this->ketua));
    }

    public function test_workflow_follows_dts_stages_and_roles(): void
    {
        $finding = $this->kkpFinding($this->engagement, collect($this->payload())->except(['audit_engagement_id', 'department_id', 'assigned_to'])->all());

        // Belum giliran Penyelia: hanya status "Menunggu Ditinjau oleh Ketua Tim", tanpa tombol / tulisan Penyelia
        $this->actingAs($this->penyelia)->get(route('findings.show', $finding))
            ->assertDontSee('data-penyelia-action', false)->assertSee('Menunggu Ditinjau oleh Ketua Tim')->assertDontSee('Ditinjau Penyelia');
        $this->assertNull($finding->fresh()->penyelia_review_started_at);

        // Draft DTS → DTS: review awal Ketua Tim
        $this->act($this->anggota, $finding, 'to_dts')->assertForbidden();
        $this->act($this->ketua, $finding, 'to_dts');
        $this->assertSame('DTS', $finding->fresh()->dts_stage);

        // DTS: review Ketua Tim sekaligus validasi; persetujuan Penyelia tidak lagi mensyaratkan target waktu (ditetapkan di LHP)
        $this->assertNotNull($finding->fresh()->ketua_validated_at);
        $this->act($this->penyelia, $finding, 'submit_approval')->assertSessionHasErrors('action'); // langkah terpisah sudah dihapus
        // DTS diubah oleh Anggota Tim & Ketua Tim; ACC tetap pada alurnya (Penyelia / luar tim tidak mengubah isi)
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertSee('Edit DTS')->assertDontSee('Hapus temuan ini');
        $this->actingAs($this->anggota)->get(route('findings.edit', $finding))->assertOk();
        $this->actingAs($this->anggota)->put(route('findings.update', $finding), $this->payload(['target_selesai' => '2026-12-31', 'tanggapan_auditee' => 'Setuju.']))
            ->assertRedirect(route('findings.show', $finding));
        $this->actingAs($this->ketua)->put(route('findings.update', $finding), $this->payload(['target_selesai' => '2026-12-31', 'tanggapan_auditee' => 'Setuju.', 'akibat' => 'Kerugian Rp150 juta.']))
            ->assertRedirect(route('findings.show', $finding));
        $this->assertSame('Kerugian Rp150 juta.', $finding->fresh()->akibat);
        $this->assertSame('Setuju.', $finding->fresh()->tanggapan_auditee);
        $this->assertNotNull($finding->fresh()->ketua_validated_at);
        foreach ([$this->penyelia, $this->pj, User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('findings.show', $finding))->assertDontSee('Edit DTS');
            $this->actingAs($user)->get(route('findings.edit', $finding))->assertForbidden();
            $this->actingAs($user)->put(route('findings.update', $finding), $this->payload(['akibat' => 'Diubah.']))->assertForbidden();
        }
        $this->actingAs($this->anggota)->delete(route('findings.destroy', $finding))->assertForbidden();
        // Penyelia membuka temuan → "Ditinjau Penyelia" tercatat; tombol "Setujui (Penyelia)" di bar
        // Satu tulisan kuning saja: "Ditinjau Penyelia" sekaligus tombol persetujuan (tanpa status kuning terpisah)
        $this->actingAs($this->penyelia)->get(route('findings.show', $finding))->assertSee('data-penyelia-action="approve_penyelia"', false)
            ->assertSee('Ditinjau Penyelia')->assertDontSee('data-approval="penyelia-review"', false);
        // Pengguna lain melihatnya sebagai status biasa (tanpa tombol)
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertSee('data-approval="penyelia-review"', false)->assertDontSee('data-penyelia-action', false);
        $this->assertSame('Sedang ditinjau Penyelia', last($finding->fresh()->dts_history)['action']);

        // Penanggungjawab hanya melihat DTS; Penyelia menyetujui = DTS final
        $this->actingAs($this->admin)->get(route('findings.edit', $finding))->assertOk();
        $this->act($this->pj, $finding, 'approve_penyelia')->assertForbidden();
        $this->act($this->pj, $finding, 'return', 'Kembalikan.')->assertForbidden();
        $this->act($this->pj, $finding, 'note', 'Catatan.')->assertForbidden();
        $this->actingAs($this->pj)->get(route('findings.show', $finding))->assertOk()->assertDontSee('name="action" value="return"', false);
        $this->act($this->penyelia, $finding, 'approve_penyelia');
        // DTS final: terkunci dari edit Anggota Tim / Ketua Tim
        $this->actingAs($this->anggota)->get(route('findings.edit', $finding))->assertForbidden();
        $this->actingAs($this->ketua)->put(route('findings.update', $finding), $this->payload(['akibat' => 'Diubah.']))->assertForbidden();
        // Label persetujuan pada dokumen DTS naik dari Ketua Tim ke Penyelia
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertSee('Disetujui oleh Penyelia')->assertDontSee('Disetujui oleh Ketua Tim');
        $item = $this->actingAs($this->anggota)->get(route('findings.index'))->viewData('rows')->sole()['items'][0];
        $this->assertSame(['approved', 'KKP Disetujui', 'done', 'Disetujui Penyelia'], [$item['kkp']['key'], $item['kkp']['label'], $item['review']['key'], $item['review']['label']]);

        $finding->refresh();
        $this->assertSame('Persetujuan', $finding->dts_stage);
        $this->assertSame('DTS_ISSUED', $finding->status);
        $this->assertSame($this->penyelia->id, $finding->final_approved_by);

        // Rekomendasi tidak dibuat dari DTS: menu Recommendations diisi dari Matriks Tindak Lanjut Laporan
        $this->assertSame(0, Recommendation::count());
        // Cadangan (mis. BATL): bila tetap perlu dibuat dari temuan, isinya memakai PIC / priority / target sementara +30 hari
        $recommendation = Recommendation::createFromFinding($finding->load('department'));
        $this->assertSame('Controller - Finance', $recommendation->pic);
        $this->assertSame('High', $recommendation->priority);
        $this->assertSame(now()->addDays(30)->toDateString(), $recommendation->target_date->toDateString());
        $this->assertGreaterThanOrEqual(6, count($finding->dts_history));
    }

    public function test_tolak_temuan_by_ketua_then_penyelia_excludes_it_from_laporan(): void
    {
        $finding = $this->kkpFinding($this->engagement);
        $titles = fn (User $user) => $user->notifications()->get()->pluck('data.title')->all();

        // Ketua Tim menolak: wajib alasan; bukan kewenangan Anggota Tim
        $this->actingAs($this->ketua)->get(route('findings.show', $finding))->assertSee('value="reject_ketua"', false)->assertSee('Tolak Temuan');
        $this->act($this->ketua, $finding, 'reject_ketua')->assertSessionHasErrors('note');
        $this->act($this->anggota, $finding, 'reject_ketua', 'x')->assertForbidden();
        $this->act($this->ketua, $finding, 'reject_ketua', 'Bukti tidak memadai.')->assertSessionHasNoErrors();
        $finding->refresh();
        // Diteruskan ke Penyelia (tahap DTS) dengan tanda Ditolak Ketua Tim
        $this->assertSame(['DTS', true, null], [$finding->dts_stage, $finding->isKetuaRejected(), $finding->ketua_validated_at]);
        $this->assertContains('Temuan DTS ditolak Ketua Tim — menunggu ditinjau Penyelia', $titles($this->penyelia));
        $this->actingAs($this->penyelia)->get(route('findings.show', $finding))->assertOk()
            ->assertSee('Ditolak oleh Ketua Tim')->assertSee('data-ketua-rejected', false)
            ->assertSee('value="reject_penyelia"', false)->assertSee('value="approve_penyelia"', false);

        // Penyelia ikut menolak (wajib alasan) → Ditolak: final, tidak dapat diedit, tidak masuk Laporan
        $this->act($this->penyelia, $finding, 'reject_penyelia')->assertSessionHasErrors('note');
        $this->act($this->penyelia, $finding, 'reject_penyelia', 'Sependapat, temuan tidak dilanjutkan.')->assertSessionHasNoErrors();
        $finding->refresh();
        $this->assertSame(['Ditolak', true, null], [$finding->dts_stage, $finding->isRejected(), $finding->penyelia_approved_at]);
        $this->assertFalse($finding->canEdit($this->anggota));
        $this->assertContains('Temuan DTS ditolak Penyelia', $titles($this->ketua));
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertOk()
            ->assertSee('data-dts-rejected', false)->assertSee('Ditolak oleh Penyelia')->assertDontSee('value="return"', false);
        $item = $this->actingAs($this->anggota)->get(route('findings.index'))->viewData('rows')->sole()['items'][0];
        $this->assertSame(['rejected', 'Ditolak Penyelia'], [$item['review']['key'], $item['review']['label']]);
        $lhp = new \App\Models\Lhp(['spt_id' => $finding->spt_id]);
        $this->assertSame([], $lhp->uraianFindings()->pluck('id')->all());
        $this->assertSame([], $lhp->pendingFindings()->pluck('id')->all());

        // Ketua Tim / Penyelia dapat mengembalikan ke Draft DTS (penolakan direset)
        $this->actingAs($this->ketua)->get(route('findings.show', $finding))->assertSee('value="return"', false);
        $this->act($this->ketua, $finding, 'return', 'Diperbaiki dan diajukan ulang.')->assertSessionHasNoErrors();
        $finding->refresh();
        $this->assertSame(['Draft DTS', null, null], [$finding->dts_stage, $finding->ketua_rejected_at, $finding->penyelia_rejected_at]);

        // Penyelia tidak sependapat dengan penolakan Ketua Tim: tetap menyetujui
        $this->act($this->ketua, $finding, 'reject_ketua', 'Ditolak lagi.');
        $this->act($this->penyelia, $finding, 'approve_penyelia')->assertSessionHasNoErrors();
        $this->assertSame('Persetujuan', $finding->fresh()->dts_stage);
        $this->assertNotNull($finding->fresh()->penyelia_approved_at);
    }

    public function test_return_requires_note_and_resets_signoffs(): void
    {
        $finding = $this->kkpFinding($this->engagement);
        $this->act($this->ketua, $finding, 'to_dts');

        $this->act($this->penyelia, $finding, 'return')->assertSessionHasErrors('note');
        $this->act($this->anggota, $finding, 'return', 'Perbaiki')->assertForbidden();
        $this->act($this->penyelia, $finding, 'return', 'Lengkapi bukti kriteria.');

        $finding->refresh();
        $this->assertSame('Draft DTS', $finding->dts_stage);
        $this->assertNull($finding->ketua_validated_at);
        $this->assertSame('Lengkapi bukti kriteria.', last($finding->dts_history)['note']);
    }

    public function test_follow_up_status_reflects_recommendations(): void
    {
        $finding = Finding::create($this->payload() + ['status' => 'DTS_ISSUED', 'target_selesai' => '2026-12-31']);
        $this->assertSame('Open', $finding->follow_up_status);

        $recommendation = Recommendation::createFromFinding($finding);
        $recommendation->update(['status' => 'In Progress']);
        $this->assertSame('In Progress', $finding->fresh()->follow_up_status);

        $recommendation->update(['status' => 'Closed']);
        $this->assertSame('Closed', $finding->fresh()->follow_up_status);
    }
}
