<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tinjauan KKP oleh Ketua Tim ala Google Docs (highlight + komentar), sama seperti review draft SPT. */
class WorkingPaperReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $auditor;

    private User $penyelia;

    private AuditEngagement $engagement;

    private WorkingPaper $paper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lead = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Barus']); // Ketua Tim
        $this->auditor = User::factory()->create(['first_name' => 'Sofyan', 'last_name' => 'Irawan']); // Anggota Tim
        $this->penyelia = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $spt = Spt::create([
            'nomor_surat' => 'ST-001/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->lead->id, 'penyelia_id' => $this->penyelia->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->auditor->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Audit', 'department_id' => $department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'Audit Program',
        ]);

        // Tujuan Pemeriksaan KKP diambil dari Audit Program engagement
        $procedure = new AuditProcedure([
            'audit_engagement_id' => $this->engagement->id, 'area' => 'Account Payable', 'objective' => "Memastikan pembayaran vendor sah.\r\nBaris kedua.",
            'method' => 'Substantive Testing', 'sample_type' => 'Population', 'auditor_id' => $this->auditor->id,
        ]);
        $procedure->setRelation('engagement', $this->engagement);
        $procedure->save();
        $this->approveAuditProgram($this->engagement); // KKP dibuat setelah Audit Program disetujui

        $this->actingAs($this->auditor)->post(route('working-papers.store'), [
            'audit_engagement_id' => $this->engagement->id, 'area' => 'Account Payable', 'prepared_date' => '2026-02-01',
            'sections' => [
                ['title' => 'Pengujian Pembayaran', 'prepared_by' => $this->auditor->id, 'kondisi' => 'Terdapat 3 pembayaran ganda kepada vendor A.'],
                ['title' => 'Pengujian Persediaan', 'prepared_by' => $this->auditor->id, 'kondisi' => 'Stock opname 20 item.'],
            ],
        ])->assertRedirect();

        $this->paper = WorkingPaper::sole();
        // Seluruh Judul KKP sudah diajukan → KKP In Review
        $this->paper->sections()->update(['review_status' => 'submitted', 'submitted_at' => now()]);
        $this->paper->refreshStatus();
    }

    /** Ketua Tim mengembalikan / menyetujui satu Judul KKP. */
    private function reviewSection(int $index, string $action, ?string $note = null)
    {
        return $this->actingAs($this->lead)->patch(route('working-papers.sections.review', [$this->paper, $this->paper->sections[$index]]), array_filter(['action' => $action, 'review_note' => $note]));
    }

    private function section(int $index): int
    {
        return $this->paper->sections[$index]->id;
    }

    private function comment(User $user, array $data)
    {
        return $this->actingAs($user)->postJson(route('working-papers.comments.store', $this->paper), $data);
    }

    public function test_ketua_tim_highlights_text_and_team_replies_like_google_docs(): void
    {
        $key = 's'.$this->section(0).'.kondisi';

        // Ketua Tim memblok "3 pembayaran ganda" pada Uraian KONDISI KKP 1
        $this->comment($this->lead, ['section' => $key, 'quote' => '3 pembayaran ganda', 'start_offset' => 9, 'end_offset' => 27, 'body' => 'Sebutkan nomor dokumen pembayarannya.'])
            ->assertCreated()
            ->assertJsonPath('threads.0.section_label', 'KKP 1 · Uraian KONDISI')
            ->assertJsonPath('threads.0.author.role', 'Ketua Tim');

        $thread = WorkingPaperComment::sole();

        // Penyusun membalas; Ketua Tim menandai selesai
        $this->comment($this->auditor, ['parent_id' => $thread->id, 'body' => 'Sudah ditambahkan nomor dokumennya.'])
            ->assertCreated()->assertJsonPath('threads.0.replies.0.author.role', 'Anggota Tim');
        $this->actingAs($this->lead)->patchJson(route('working-papers.comments.resolve', [$this->paper, $thread]))
            ->assertOk()->assertJsonPath('threads.0.resolved', true);

        // Komentar umum & urutan sesuai dokumen (halaman 1 sebelum KKP 1)
        $this->comment($this->lead, ['section' => 'paper.tujuan', 'quote' => 'pembayaran vendor', 'start_offset' => 11, 'end_offset' => 28, 'body' => 'Perjelas periode.'])->assertCreated();
        $this->comment($this->lead, ['body' => 'Lampirkan kertas kerja Excel.'])->assertCreated();
        $threads = $this->actingAs($this->lead)->getJson(route('working-papers.comments.index', $this->paper))->json('threads');
        $this->assertSame(['paper.tujuan', $key, null], array_column($threads, 'section'));

        // Bagian yang tidak dapat dikomentari & pihak di luar tim ditolak
        $this->comment($this->lead, ['section' => 'paper.wp_code', 'quote' => 'x', 'start_offset' => 0, 'end_offset' => 1, 'body' => 'x'])
            ->assertJsonValidationErrors('section');
        $this->comment(User::factory()->create(), ['body' => 'Halo'])->assertForbidden();

        // Hanya penulis / Admin yang menghapus komentar
        $this->actingAs($this->auditor)->deleteJson(route('working-papers.comments.destroy', [$this->paper, $thread]))->assertForbidden();
        $this->actingAs($this->lead)->deleteJson(route('working-papers.comments.destroy', [$this->paper, $thread]))->assertOk();
        $this->assertSame(0, WorkingPaperComment::where('parent_id', $thread->id)->count());
    }

    public function test_show_page_renders_review_panel_with_commentable_sections(): void
    {
        $this->comment($this->lead, ['body' => 'Komentar umum.']);

        $this->actingAs($this->lead)->get(route('working-papers.show', $this->paper))
            ->assertOk()
            ->assertSee('Komentar Review')
            ->assertSee('Mode Tinjauan KKP')
            ->assertSee('Tambah komentar')
            ->assertSee('data-section="paper.tujuan"', false)
            ->assertSee('data-section="s'.$this->section(0).'.kondisi"', false)
            ->assertSee('data-section="s'.$this->section(1).'.title"', false)
            ->assertSee('Komentar umum.')
            // Ruang kerja review: satu item per Judul KKP, aksi per Judul KKP, dan data dokumen yang menunjuk letaknya
            ->assertSee('data-rvw-chip="'.$this->section(0).'"', false)->assertSee('data-section-review="2"', false)
            ->assertSee('data-target="[data-section=&quot;s'.$this->section(1).'.kondisi&quot;]"', false);

        // Tidak ada Judul KKP yang menunggu approval dan tanpa komentar: panel tinjauan tidak ditampilkan
        WorkingPaperComment::query()->delete();
        $this->paper->sections()->update(['review_status' => 'draft']);
        $this->paper->refreshStatus();
        $this->actingAs($this->auditor)->get(route('working-papers.show', $this->paper))->assertOk()->assertDontSee('Mode Tinjauan KKP');
    }

    public function test_return_for_revision_with_comments_and_fix_through_edit_form(): void
    {
        // Tanpa komentar terbuka pada Judul KKP itu, catatan tinjauan wajib
        $this->reviewSection(0, 'return')->assertSessionHasErrors('review_note');

        $key = 's'.$this->section(0).'.kondisi';
        $this->comment($this->lead, ['section' => $key, 'quote' => 'vendor A', 'start_offset' => 35, 'end_offset' => 43, 'body' => 'Sebutkan nama vendor lengkap.']);
        $this->comment($this->lead, ['section' => 'paper.tujuan', 'quote' => 'Baris kedua.', 'start_offset' => 34, 'end_offset' => 46, 'body' => 'Hapus baris ini.']);

        // Dengan komentar terbuka pada Judul KKP itu, dapat dikembalikan tanpa catatan
        $this->reviewSection(0, 'return')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['returned', 'In Progress'], [$this->paper->sections[0]->fresh()->review_status, $this->paper->fresh()->status]);

        // Form edit menampilkan daftar revisi
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $this->paper))
            ->assertOk()->assertSee('2 komentar tinjauan perlu ditindaklanjuti')->assertSee('Sebutkan nama vendor lengkap.');

        // Penyusun memperbaiki: teks di depan bertambah (highlight bergeser), baris yang dikomentari dihapus (terlepas)
        AuditProcedure::sole()->update(['objective' => 'Memastikan pembayaran vendor sah.']);
        $this->actingAs($this->auditor)->put(route('working-papers.update', $this->paper), [
            'area' => 'Account Payable', 'prepared_date' => '2026-02-01',
            'sections' => [
                ['id' => $this->section(0), 'title' => 'Pengujian Pembayaran', 'prepared_by' => $this->auditor->id, 'kondisi' => 'Per Juni 2026: Terdapat 3 pembayaran ganda kepada vendor A (PT Maju).'],
                ['id' => $this->section(1), 'title' => 'Pengujian Persediaan', 'prepared_by' => $this->auditor->id, 'kondisi' => 'Stock opname 20 item.'],
            ],
        ])->assertRedirect();

        $vendor = WorkingPaperComment::where('section', $key)->sole();
        $this->assertSame(50, $vendor->start_offset); // "Per Juni 2026: " (15 karakter) ditambahkan di depan
        $this->assertSame(58, $vendor->end_offset);
        $removed = WorkingPaperComment::where('section', 'paper.tujuan')->sole();
        $this->assertNull($removed->start_offset);

        $threads = collect($this->actingAs($this->lead)->getJson(route('working-papers.comments.index', $this->paper))->json('threads'))->keyBy('section');
        $this->assertTrue($threads['paper.tujuan']['detached']);
        $this->assertFalse($threads[$key]['detached']);
    }

    public function test_line_breaks_are_normalised_so_offsets_match_document_text(): void
    {
        $this->assertSame("Memastikan pembayaran vendor sah.\nBaris kedua.", $this->paper->tujuan);
        $this->assertSame('Baris kedua.', mb_substr($this->paper->sectionText('paper.tujuan'), 34, 12));
    }

    public function test_comments_are_read_only_after_reviewed(): void
    {
        $this->comment($this->lead, ['body' => 'Cek ulang angka.']);
        $this->reviewSection(0, 'approve');
        $this->reviewSection(1, 'approve');
        $this->assertSame('Reviewed', $this->paper->fresh()->status);

        $this->comment($this->lead, ['body' => 'Satu lagi.'])->assertForbidden();
        $this->actingAs($this->lead)->get(route('working-papers.show', $this->paper))
            ->assertOk()->assertSee('Komentar Review')->assertSee('Cek ulang angka.')->assertDontSee('Mode Tinjauan KKP');
    }
}
