<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Support\PendingApprovals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Executive Summary (EXSUM, DA-010): hanya PKPT, dibuat Penanggungjawab dari menu Laporan Audit setelah Laporan disetujui;
 * rating High / Moderate / Low per temuan (dicetak), lesson learned (tidak dicetak, rekap Reports).
 */
class ExsumTest extends TestCase
{
    use RefreshDatabase;

    private User $pj;

    private User $penyelia;

    private User $ketua;

    private User $outsider;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $this->penyelia = User::factory()->create();
        $this->ketua = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
    }

    /** @return array{0: Spt, 1: Lhp, 2: AuditEngagement, 3: Finding} */
    private function audit(string $type = 'DA-001SPT', string $lhpStatus = 'APPROVED', string $number = '001'): array
    {
        $spt = Spt::create([
            'nomor_surat' => "CITILINK/JKTDZQG/ST-{$number}/2026", 'perihal' => 'Evaluasi Kas', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'tipe_spt' => $type, 'department_id' => $this->department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $engagement = AuditEngagement::create([
            'title' => 'Evaluasi Kas', 'department_id' => $this->department->id, 'spt_id' => $spt->id, 'lead_auditor_id' => $this->ketua->id,
            'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'LHA',
        ]);
        $finding = Finding::create([
            'audit_engagement_id' => $engagement->id, 'spt_id' => $spt->id, 'department_id' => $this->department->id, 'title' => 'Pembayaran Ganda',
            'severity' => 'MEDIUM', 'pic' => 'Controller', 'kondisi' => 'a', 'kriteria' => 'b', 'sebab' => 'c', 'akibat' => 'd',
            'kesimpulan_temuan' => 'Terdapat pembayaran ganda kepada vendor.', 'kesimpulan_rekomendasi' => 'agar mengaktifkan kontrol duplikasi.',
            'rekomendasi' => 'Aktifkan kontrol duplikasi.', 'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan', 'penyelia_approved_at' => now(),
            'created_by' => $this->ketua->id,
        ]);
        $lhp = Lhp::create([
            'nomor_lhp' => "CITILINK/JKTDAQG/LHP-{$number}/2026", 'tanggal_lhp' => '2026-06-01', 'spt_id' => $spt->id,
            'judul_lhp' => 'Evaluasi Pengelolaan Kas', 'status' => $lhpStatus, 'created_by' => $this->penyelia->id,
        ]);

        return [$spt, $lhp, $engagement, $finding];
    }

    private function payload(Lhp $lhp, Finding $finding, array $item = [], array $overrides = []): array
    {
        return $overrides + [
            'lhp_id' => $lhp->id, 'nomor' => 'CITILINK/JKTDA/SUM-001/2026', 'tanggal' => '2026-06-10', 'kepada' => 'Direktur Utama',
            'tembusan' => 'Komite Audit', 'dari' => 'Internal Audit Group Head', 'perihal' => 'Evaluasi Pengelolaan Kas',
            'pembuka' => 'Bersama ini kami sampaikan Executive Summary.', 'penutup' => 'Demikian kami sampaikan.',
            'signer_title' => 'Internal Audit Group Head', 'signer_name' => 'Rudi Djusin',
            'lesson_learned' => "Data pendukung diminta sejak awal.\nKlarifikasi melalui satu PIC.",
            'items' => [$item + ['finding_id' => $finding->id, 'poin' => 'Terdapat pembayaran ganda.', 'rating' => 'High', 'uic' => 'FIN', 'rekomendasi' => 'agar mengaktifkan kontrol duplikasi.']],
        ];
    }

    public function test_lhp_index_opens_exsum_panel_only_for_pkpt(): void
    {
        [, $pkpt] = $this->audit('DA-001SPT', 'APPROVED', '001');
        [, $desk] = $this->audit('DA-002SPT', 'APPROVED', '002');

        $html = $this->actingAs($this->pj)->get(route('lhps.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-lhp-toggle'));
        $this->assertSame(1, substr_count($html, 'data-exsum-panel'));
        $this->assertStringContainsString(route('exsums.create', ['lhp' => $pkpt->id]), $html);
        $this->assertStringNotContainsString(route('exsums.create', ['lhp' => $desk->id]), $html);
        $this->assertStringContainsString('Desk Audit', $html);
    }

    public function test_exsum_only_after_report_approved_and_only_by_penanggungjawab(): void
    {
        [, $draft, , $finding] = $this->audit('DA-001SPT', 'PENDING_APPROVAL', '001');
        $this->actingAs($this->pj)->get(route('lhps.index'))->assertOk()->assertSee('data-exsum-create-disabled', false)->assertSee('EXSUM belum dapat dibuat');
        $this->actingAs($this->pj)->get(route('exsums.create', ['lhp' => $draft->id]))->assertForbidden();
        $this->actingAs($this->pj)->post(route('exsums.store'), $this->payload($draft, $finding))->assertForbidden();

        [, $lhp, , $finding2] = $this->audit('DA-001SPT', 'APPROVED', '002');
        $this->actingAs($this->penyelia)->get(route('exsums.create', ['lhp' => $lhp->id]))->assertForbidden();
        $this->assertFalse(Exsum::canCreateFor($lhp, $this->admin()));

        // Isian awal dari Laporan: nomor mengikuti LHP, poin dari Kesimpulan DTS, rating disarankan dari Risk (Medium → Moderate)
        $this->actingAs($this->pj)->get(route('exsums.create', ['lhp' => $lhp->id]))->assertOk()
            ->assertSee('CITILINK/JKTDA/SUM-002/2026')->assertSee('Terdapat pembayaran ganda kepada vendor.')
            ->assertSee('Program Kerja Pengawasan Tahunan (PKPT) Tahun 2026')
            ->assertSee('value="Moderate" checked', false);
    }

    public function test_desk_audit_has_no_exsum(): void
    {
        [, $lhp, , $finding] = $this->audit('DA-002SPT', 'APPROVED', '001');

        $this->actingAs($this->pj)->get(route('exsums.create', ['lhp' => $lhp->id]))->assertForbidden();
        $this->actingAs($this->pj)->post(route('exsums.store'), $this->payload($lhp, $finding))->assertForbidden();
        $this->assertSame(0, Exsum::count());
    }

    public function test_finalize_requires_ratings_and_lesson_learned_and_document_prints_rating_only(): void
    {
        [$spt, $lhp, $engagement, $finding] = $this->audit();
        $engagement->syncStage();
        $this->assertSame('Executive Summary', $engagement->fresh()->current_stage);

        $this->actingAs($this->pj)->post(route('exsums.store'), $this->payload($lhp, $finding, ['rating' => null], ['lesson_learned' => '']))
            ->assertSessionHasNoErrors();
        $exsum = Exsum::sole();
        $this->assertSame('DRAFT', $exsum->status);
        $this->assertSame($spt->id, $exsum->spt_id);

        $this->actingAs($this->pj)->patch(route('exsums.finalize', $exsum))->assertSessionHas('error');
        $this->assertSame('DRAFT', $exsum->fresh()->status);

        // Penyelia tidak boleh mengubah EXSUM
        $this->actingAs($this->penyelia)->put(route('exsums.update', $exsum), $this->payload($lhp, $finding))->assertForbidden();

        $this->actingAs($this->pj)->put(route('exsums.update', $exsum), $this->payload($lhp, $finding) + ['after' => 'finalize'])
            ->assertRedirect(route('exsums.show', $exsum));
        $exsum->refresh();
        $this->assertSame('FINAL', $exsum->status);
        $this->assertSame(['High' => 1, 'Moderate' => 0, 'Low' => 0], $exsum->ratingCounts());
        // EXSUM Final menyelesaikan tahap EXSUM; tanpa rekomendasi terbuka engagement langsung Closed
        $this->assertSame(AuditEngagement::CLOSED, $engagement->fresh()->current_stage);

        // Dokumen: rating dicetak, lesson learned tidak
        $print = $this->actingAs($this->ketua)->get(route('exsums.print', $exsum))->assertOk()
            ->assertSee('EXECUTIVE SUMMARY')->assertSee('Nomor: CITILINK/JKTDA/SUM-001/2026')
            ->assertSee('data-exsum-rating', false)->assertSee('FIN</strong> agar mengaktifkan kontrol duplikasi.', false)
            ->getContent();
        $this->assertStringNotContainsString('Data pendukung diminta sejak awal.', $print);
        $this->assertStringNotContainsString('agar agar', $print);

        // Final: tidak dapat diubah lagi; unggah bertanda tangan → Completed
        $this->actingAs($this->pj)->get(route('exsums.edit', $exsum))->assertForbidden();
        Storage::fake('local');
        $this->actingAs($this->pj)->post(route('exsums.signed.store', $exsum), ['signed_file' => UploadedFile::fake()->create('exsum.pdf', 100, 'application/pdf')])
            ->assertSessionHas('status');
        $this->assertTrue($exsum->fresh()->isCompleted());
    }

    public function test_desk_audit_engagement_skips_executive_summary_stage(): void
    {
        [, , $engagement] = $this->audit('DA-002SPT');
        $engagement->syncStage();

        $this->assertSame(AuditEngagement::CLOSED, $engagement->fresh()->current_stage);
    }

    public function test_exsum_restricted_to_spt_names_and_blocked_in_riksus(): void
    {
        [, $lhp, , $finding] = $this->audit();
        $this->actingAs($this->pj)->post(route('exsums.store'), $this->payload($lhp, $finding));
        $exsum = Exsum::sole();

        $this->actingAs($this->outsider)->get(route('exsums.show', $exsum))->assertForbidden();
        $this->actingAs($this->ketua)->get(route('exsums.show', $exsum))->assertOk()->assertSee('Lesson Learned');

        $this->actingAs($this->pj)->withSession(['portal' => 'riksus'])->get(route('exsums.show', $exsum))->assertRedirect();
    }

    public function test_pending_badge_and_report_recap(): void
    {
        [, $lhp, , $finding] = $this->audit();
        $this->assertSame(1, PendingApprovals::compute($this->pj)['lhp']);

        $this->actingAs($this->pj)->post(route('exsums.store'), $this->payload($lhp, $finding) + ['after' => 'finalize']);
        $this->assertSame('FINAL', Exsum::sole()->status);
        $this->assertSame(0, PendingApprovals::compute($this->pj)['lhp']);

        $this->actingAs($this->pj)->get(route('reports.show', ['report' => 'exsum', 'year' => 2026]))->assertOk()
            ->assertSee('Rating Temuan per Group Divisi')->assertSee('Finance')
            ->assertSee('Data pendukung diminta sejak awal.')->assertSee('CITILINK/JKTDA/SUM-001/2026');
        $this->actingAs($this->pj)->get(route('reports.visual', ['report' => 'exsum', 'year' => 2026]))->assertOk();
    }
}
