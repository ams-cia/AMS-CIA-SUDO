<?php

namespace Tests\Feature;

use App\Http\Controllers\WorkingPaperController;
use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkingPaperTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $auditor;

    private User $penyelia;

    /** Anggota Tim kedua: penyusun Judul KKP lain (Penyelia hanya melihat KKP). */
    private User $member;

    private User $admin;

    private Department $department;

    private AuditEngagement $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->lead = User::factory()->create(['first_name' => 'Sofyan', 'last_name' => 'Irawan']); // Ketua Tim
        $this->auditor = User::factory()->create(['first_name' => 'Nikiyatul', 'last_name' => 'Adawiyah', 'employee_code' => '30111']); // Anggota Tim
        $this->penyelia = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Barus']);
        $this->admin = $this->superAdmin(); // hapus KKP hanya oleh Administrator
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-006/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'penanggungjawab_id' => $this->lead->id, 'ketua_tim_id' => $this->lead->id,
            'penyelia_id' => $this->penyelia->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->auditor->id);
        $this->member = User::factory()->create(['first_name' => 'Rina', 'last_name' => 'Wulandari']);
        $spt->anggotaTim()->attach($this->member->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $this->department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'Audit Program',
        ]);
        $this->approveAuditProgram($this->engagement); // KKP dibuat setelah Audit Program disetujui
    }

    public function test_follow_up_banner_stays_compact_when_many_audit_programs_wait_for_kkp(): void
    {
        // 5 engagement dengan Audit Program Completed tanpa KKP; makin besar $i makin lama menunggu
        $this->engagement->procedures()->update(['signed_uploaded_at' => now()->subDays(1)]);
        foreach ([2 => 3, 3 => 10, 4 => 0, 5 => 20] as $i => $days) {
            $engagement = AuditEngagement::create([
                'title' => "Audit Menunggu {$i}", 'department_id' => $this->department->id, 'spt_id' => $this->engagement->spt_id,
                'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29',
            ]);
            $this->approveAuditProgram($engagement);
            $engagement->procedures()->update(['signed_uploaded_at' => now()->subDays($days)]);
        }

        $response = $this->actingAs($this->lead)->get(route('working-papers.index'))->assertOk()
            ->assertSee('Follow up Anggota Tim untuk membuat KKP')
            ->assertSee('Lihat semua (5)')->assertSee('+ 2 Audit Program lainnya')
            ->assertSee('Menunggu 20 hari')->assertSee('Menunggu 10 hari')->assertSee('Completed hari ini')
            // Paling lama menunggu di atas
            ->assertSeeInOrder(['Audit Menunggu 5', 'Audit Menunggu 3', 'Audit Menunggu 2', 'Finance Department Audit', 'Audit Menunggu 4']);
        $this->assertSame(5, substr_count($response->getContent(), 'data-follow-up-row'));
        // Baris ke-4 dan seterusnya tersembunyi sampai "Lihat semua" diklik
        $this->assertSame(2, substr_count($response->getContent(), 'x-show="open" x-cloak'));
    }

    private function procedure(): AuditProcedure
    {
        $procedure = new AuditProcedure([
            'audit_engagement_id' => $this->engagement->id, 'area' => 'Account Payable', 'objective' => 'Memastikan pembayaran sah.',
            'method' => 'Substantive Testing', 'sample_type' => 'Sample', 'sample_size' => 50, 'auditor_id' => $this->auditor->id,
        ]);
        $procedure->setRelation('engagement', $this->engagement);
        AuditProcedure::where('procedure_code', 'like', 'APR-UJI-%')->delete(); // ganti prosedur uji dari setUp
        $procedure->save();
        $procedure->update(['status' => 'Reviewed', 'signed_file_path' => 'audit-programs/signed/uji.pdf', 'signed_file_name' => 'uji.pdf']); // Audit Program Completed → KKP dapat dibuat
        $this->engagement->unsetRelation('procedures');

        return $procedure->fresh();
    }

    /** Ajukan / setujui / kembalikan satu Judul KKP. */
    private function reviewSection(User $user, WorkingPaper $paper, WorkingPaperSection $section, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->patch(route('working-papers.sections.review', [$paper, $section]), array_filter(['action' => $action, 'review_note' => $note]));
    }

    /** Satu bagian KKP: Judul KKP, Disiapkan oleh, Hasil Analisis. */
    private function section(array $overrides = []): array
    {
        return $overrides + ['title' => 'Pengujian Pembayaran Vendor', 'prepared_by' => $this->auditor->id];
    }

    private function payload(array $overrides = [], ?array $sections = null): array
    {
        return $overrides + [
            'audit_engagement_id' => $this->engagement->id,
            'area' => 'Account Payable',
            'prepared_date' => '2026-02-01',
            'periode_pemeriksaan' => 'Januari s.d. Desember 2025',
            'sections' => $sections ?? [$this->section()],
        ];
    }

    public function test_create_form_follows_da005kkp_order(): void
    {
        $spt = $this->engagement->spt;
        $spt->update([
            'menimbang' => 'Bahwa perlu dilakukan pemeriksaan pembayaran vendor.',
            'tanggal_mulai' => '2026-01-16', 'tanggal_selesai' => '2026-05-29',
        ]);
        $procedure = $this->procedure();
        $procedure->update(['scope' => 'Pembayaran vendor Januari–Desember 2025.']);

        $response = $this->actingAs($this->auditor)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))
            ->assertOk()
            ->assertDontSee('name="audit_procedure_id"', false)
            ->assertDontSee('Rencana Pengujian')
            ->assertSeeInOrder([
                'Informasi Surat Perintah Tugas', 'Informasi Audit Program',
                'Obyek Pemeriksaan', 'Periode Pemeriksaan',
                'Nomor KKP', 'Tanggal', 'Judul KKP', 'Disiapkan oleh', 'Direview oleh', 'Hasil Analisis', 'Tambah KKP',
            ])
            // Urutan isian Hasil Analisis pada form
            ->assertSeeInOrder([
                'Uraian KRITERIA', 'Uraian KONDISI', 'Uraian SEBAB', 'Uraian AKIBAT', 'Proses KONFIRMASI', 'Usulan REKOMENDASI',
            ])
            ->assertDontSee('Pengolahan DATA');

        $sync = $response->viewData('sync')[$this->engagement->id];
        $this->assertSame('CITILINK/JKTDZQG/ST-006/2026', $sync['spt']['number']);
        $this->assertSame('16 Jan 2026 s.d. 29 Mei 2026', $sync['spt']['period']);
        $this->assertSame([
            ['role' => 'Penanggungjawab', 'names' => ['Sofyan Irawan']],
            ['role' => 'Penyelia', 'names' => ['Dirk Barus']],
            ['role' => 'Ketua Tim', 'names' => ['Sofyan Irawan']],
            ['role' => 'Anggota Tim', 'names' => ['Nikiyatul Adawiyah', 'Rina Wulandari']],
        ], $sync['spt']['team']);
        $this->assertSame([['code' => $procedure->procedure_code, 'area' => 'Account Payable', 'scope' => 'Pembayaran vendor Januari–Desember 2025.']], $sync['programs']);
        $this->assertSame(['role' => 'Anggota Tim', 'leader' => 'Sofyan Irawan', 'self' => false], $response->viewData('leaders')[$this->engagement->id]);

        // Engagement tanpa SPT (tanpa Anggota Tim & Audit Program) tidak dapat dipilih; Ketua Tim juga dapat membuat KKP
        $bare = AuditEngagement::create([
            'title' => 'Audit Tanpa SPT', 'department_id' => $this->department->id, 'lead_auditor_id' => $this->lead->id,
            'start_date' => '2026-02-01', 'end_date' => '2026-06-30', 'current_stage' => 'SPT',
        ]);
        $this->assertSame([$this->engagement->id], $this->actingAs($this->lead)->get(route('working-papers.create'))->assertOk()->viewData('engagements')->pluck('id')->all());
        $bareSync = WorkingPaperController::syncInfo($bare->load('spt.anggotaTim', 'procedures'));
        $this->assertSame([null, []], [$bareSync['spt'], $bareSync['programs']]);
        $this->assertFalse($bare->auditProgramCompleted()); // belum ada Audit Program

        // Hanya engagement tempat user menjadi Anggota Tim yang dapat dipilih
        $this->assertFalse($this->actingAs($this->auditor)->get(route('working-papers.create'))->viewData('engagements')->contains('id', $bare->id));
    }

    public function test_one_kkp_number_holds_several_judul_kkp_each_on_its_own_page(): void
    {
        // Nikiyatul (Anggota Tim) membuat KKP dengan Judul KKP 1, Rina (Anggota Tim) menambah Judul KKP 2
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['title' => 'Pengujian Pembayaran', 'kondisi' => 'Pembayaran ganda.', 'kriteria' => 'SOP Pembayaran.', 'rekomendasi' => 'Aktifkan kontrol.']),
        ]))->assertRedirect();
        $paper = WorkingPaper::sole(); // satu Nomor KKP
        $this->actingAs($this->member)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]),
            $this->section(['title' => 'Pengujian Persediaan', 'kondisi' => 'Selisih stok.']),
        ]))->assertRedirect();

        $paper = WorkingPaper::sole();
        $this->assertSame('KKP-2026-001', $paper->wp_code);
        $this->assertSame($this->auditor->id, $paper->created_by);
        $this->assertSame($this->lead->id, $paper->ketua_tim_id);
        $this->assertSame(['Pengujian Pembayaran', 'Pengujian Persediaan'], $paper->sections->pluck('title')->all());
        $this->assertSame([$this->auditor->id, $this->member->id], $paper->sections->pluck('prepared_by')->all());
        $this->assertSame([1, 2], $paper->sections->pluck('position')->all());
        // Bagian 1 dicerminkan ke KKP (daftar, pencarian, DTS)
        $this->assertSame('Pengujian Pembayaran', $paper->title);
        $this->assertSame('Pembayaran ganda.', $paper->kondisi);

        // Dokumen: halaman 1 (identitas + Nomor KKP + Judul KKP 1), halaman 2 (Judul KKP 2)
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))
            ->assertOk()
            ->assertSee('data-kkp-page="2"', false)
            ->assertDontSee('data-kkp-page="3"', false)
            ->assertSeeInOrder([
                'KERTAS KERJA PEMERIKSAAN', 'Finance Department Audit', 'Ref. :', 'CITILINK/JKTDZQG/ST-006/2026',
                'Obyek Pemeriksaan', 'Finance', 'Periode Pemeriksaan', 'Januari s.d. Desember 2025', 'Sasaran Pemeriksaan',
                'Tujuan Pemeriksaan', 'Ruang Lingkup Pemeriksaan', 'Identifikasi Resiko', 'Teknik Pengumpulan dan Pengujian Data',
                'Nomor KKP', 'KKP-2026-001', 'Tanggal', '01 Februari 2026',
                'Judul KKP', 'Pengujian Pembayaran', 'Disiapkan oleh', 'Nikiyatul Adawiyah (30111)', 'Direview oleh', 'Sofyan Irawan',
                'HASIL ANALISIS', 'Proses KONFIRMASI', 'Uraian KONDISI', 'Pembayaran ganda.', 'Uraian KRITERIA', 'Uraian SEBAB', 'Uraian AKIBAT', 'Usulan REKOMENDASI',
                'data-kkp-page="2"', 'Judul KKP', 'Pengujian Persediaan', 'Disiapkan oleh', 'Rina Wulandari', 'Direview oleh', 'Sofyan Irawan',
                'HASIL ANALISIS', 'Uraian KONDISI', 'Selisih stok.',
            ], false);

        $this->actingAs($this->lead)->get(route('working-papers.print', $paper))->assertOk()->assertSee('Pengujian Persediaan')->assertDontSee('Pengolahan DATA');
        // "Pengolahan DATA" sudah dihapus dari KKP: tidak tampil di dokumen maupun cetak
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertDontSee('Pengolahan DATA');
        $this->actingAs($this->lead)->get(route('working-papers.index'))->assertSee('Nikiyatul Adawiyah, Rina Wulandari');
    }

    public function test_removed_judul_kkp_is_named_after_saving_and_flow_follows_each_judul_kkp(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['title' => 'Pengujian Pembayaran', 'kondisi' => 'Pembayaran ganda.']),
            $this->section(['title' => 'Test hapus KKP']),
            $this->section(['title' => 'Pengujian Persediaan']),
        ]))->assertRedirect();
        $paper = WorkingPaper::sole();
        [$first, $removed, $third] = $paper->sections->all();

        // Form: Judul KKP yang dihapus menunggu Simpan; daftar "Belum tersimpan" + Batalkan tersedia
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertOk()
            ->assertSee('data-kkp-pending-removal', false)->assertSee('restoreSection(i)', false);

        // Judul KKP 2 dibuang dari form lalu disimpan: terhapus dan disebut pada pesan
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $first->id, 'title' => 'Pengujian Pembayaran', 'kondisi' => 'Pembayaran ganda.']),
            $this->section(['id' => $third->id, 'title' => 'Pengujian Persediaan']),
        ]))->assertRedirect(route('working-papers.show', $paper))
            ->assertSessionHas('status', "Kertas kerja {$paper->wp_code} diperbarui. Judul KKP dihapus: \u{201C}Test hapus KKP\u{201D}.");
        $this->assertModelMissing($removed);
        $this->assertSame([1, 2], $paper->sections()->orderBy('position')->pluck('position')->all());

        // Alur KKP per Judul KKP: Judul KKP 1 disetujui → semua tahap tercentang; Judul KKP 2 masih disusun
        $this->reviewSection($this->auditor, $paper, $first->fresh(), 'submit')->assertSessionHasNoErrors();
        $this->reviewSection($this->lead, $paper, $first->fresh(), 'approve')->assertSessionHasNoErrors();
        $html = $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertOk()
            ->assertSee('data-rvw-follow-page', false)->getContent();
        $flow = str($html)->after('data-kkp-flow="1"')->before('</ol>');
        $this->assertStringContainsString('Disetujui Ketua Tim', (string) $flow);
        preg_match_all('/data-step="(\w+)"/', (string) $flow, $steps);
        $this->assertSame(['done', 'done', 'done', 'done'], $steps[1]);
        preg_match_all('/data-step="(\w+)"/', (string) str($html)->after('data-kkp-flow="2"')->before('</ol>'), $steps);
        $this->assertSame(['current', 'todo', 'todo', 'todo'], $steps[1]);
    }

    public function test_another_team_member_adds_judul_kkp_when_editing(): void
    {
        // Nikiyatul (Anggota Tim) menulis Judul KKP 1
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['title' => 'Judul KKP 1', 'prepared_by' => $this->auditor->id]),
        ]));
        $paper = WorkingPaper::sole();
        $first = $paper->sections->first();

        // Penyelia hanya melihat KKP: form terbuka, tetapi tanpa Tambah KKP, Simpan & Batal nonaktif, simpan ditolak
        $this->actingAs($this->penyelia)->get(route('working-papers.edit', $paper))
            ->assertOk()->assertSee('Judul KKP 1')->assertDontSee('Tambah KKP')->assertSee('Penyelia hanya dapat melihat KKP')
            ->assertSee('data-kkp-view-only', false);
        $this->actingAs($this->penyelia)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['title' => 'Judul Penyelia', 'kondisi' => 'x']),
        ]))->assertForbidden();

        // Rina (Anggota Tim, bukan pembuat) membuka edit dan menambah Judul KKP 2
        $this->actingAs($this->member)->get(route('working-papers.edit', $paper))
            ->assertOk()->assertSee('Judul KKP 1')->assertSee('Tambah KKP')->assertDontSee('data-kkp-view-only', false);
        // KKP 1 milik Nikiyatul: perubahan dari Rina diabaikan, KKP 2 miliknya tersimpan
        $this->actingAs($this->member)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $first->id, 'title' => 'Diganti orang lain', 'prepared_by' => $this->member->id, 'kondisi' => 'Diubah.']),
            $this->section(['title' => 'Judul KKP 2', 'prepared_by' => $this->auditor->id, 'kondisi' => 'Selisih stok.']),
        ]))->assertRedirect(route('working-papers.show', $paper));

        $sections = $paper->fresh()->sections;
        $this->assertCount(2, $sections);
        $this->assertSame($first->id, $sections[0]->id);
        $this->assertSame('Judul KKP 1', $sections[0]->title);
        $this->assertNull($sections[0]->kondisi);
        $this->assertSame($this->auditor->id, $sections[0]->prepared_by);
        $this->assertSame($this->member->id, $sections[1]->prepared_by); // penyusun = yang mengisi & menyimpan
        $this->assertSame($this->auditor->id, $paper->fresh()->created_by); // pembuat KKP tetap

        // Form Rina: KKP 1 terkunci (isi tersimpan), KKP 2 miliknya dapat diubah
        $form = $this->actingAs($this->member)->get(route('working-papers.edit', $paper))->assertOk()->assertSee('Nikiyatul Adawiyah');
        $this->assertSame([true, false], collect($form->viewData('paper')->sections)->map(fn ($s) => ! $s->canEdit($this->member))->all());

        // Rina tidak dapat menghapus KKP 1 (dibuang dari form → tetap ada); Ketua Tim pun tidak dapat mengubahnya
        $this->actingAs($this->member)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $sections[1]->id, 'title' => 'Judul KKP 2 revisi']),
        ]));
        $this->actingAs($this->lead)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $first->id, 'title' => 'Diganti Ketua Tim']),
            $this->section(['id' => $sections[1]->id, 'title' => 'Diganti Ketua Tim']),
            $this->section(['title' => 'Judul KKP 3']),
        ]));
        $paper->refresh();
        $this->assertSame(['Judul KKP 1', 'Judul KKP 2 revisi', 'Judul KKP 3'], $paper->sections->pluck('title')->all());
        $this->assertSame([$this->auditor->id, $this->member->id, $this->lead->id], $paper->sections->pluck('prepared_by')->all());
        $this->assertSame([1, 2, 3], $paper->sections->pluck('position')->all());

        // Penyusun menghapus bagiannya sendiri: Nikiyatul membuang KKP 1 → Judul KKP 2 menjadi bagian 1
        $paper->sections[2]->delete();
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $sections[1]->id]),
        ]));
        $paper->refresh();
        $this->assertSame(['Judul KKP 2 revisi'], $paper->sections->pluck('title')->all());
        $this->assertSame(1, $paper->sections->first()->position);
        $this->assertSame('Judul KKP 2 revisi', $paper->title);
    }

    public function test_disiapkan_oleh_must_come_from_team_and_sections_are_validated(): void
    {
        $outsider = User::factory()->create();

        // "Disiapkan oleh" selalu user yang mengisi dan menyimpan, apa pun yang dikirim form
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['prepared_by' => $outsider->id]),
        ]))->assertRedirect();
        $paper = WorkingPaper::sole();
        $this->assertSame($this->auditor->id, $paper->sections->first()->prepared_by);

        // Administrator memilih penyusun, tetapi harus dari tim SPT
        $this->actingAs($this->admin)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]), $this->section(['prepared_by' => $outsider->id]),
        ]))->assertSessionHasErrors('sections.1.prepared_by');
        $paper->delete();

        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(), $this->section(['title' => '']),
        ]))->assertSessionHasErrors(['sections.1.title' => 'Judul KKP 2 wajib diisi.']);

        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], []))->assertSessionHasErrors('sections');
        $this->assertSame(0, WorkingPaper::count());
    }

    public function test_store_uses_procedure_wp_code_and_keeps_attachment(): void
    {
        $procedure = $this->procedure();

        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['attachments' => [UploadedFile::fake()->create('ap.exe', 10)]]))
            ->assertSessionHasErrors('attachments.0');

        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([
            'audit_procedure_id' => $procedure->id,
            'attachments' => [UploadedFile::fake()->create('pengujian-ap.xlsx', 20)],
        ]))->assertRedirect();

        $paper = WorkingPaper::sole();
        $this->assertSame($procedure->working_paper_code, $paper->wp_code);
        $this->assertSame('In Progress', $paper->status);
        $this->assertSame('XLSX', $paper->file_extension);
        Storage::disk('local')->assertExists($paper->attachments->sole()->file_path);

        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['audit_procedure_id' => $procedure->id]))
            ->assertSessionHasErrors('audit_procedure_id');

        // Satu KKP per engagement: Anggota Tim & Ketua Tim melihat tombol Buat KKP Baru terkunci
        foreach ([$this->auditor, $this->lead] as $user) {
            $this->actingAs($user)->get(route('working-papers.index'))
                ->assertOk()->assertSee('data-create-locked', false)->assertSee('Cari judul, area, penyusun...')
                // Judul Kertas Kerja = judul (Sasaran) Audit Program, bukan Judul KKP
                ->assertViewHas('rows', fn ($rows) => $rows->first()['title'] === 'Account Payable' && $rows->first()['kkp_titles'] === 1);
        }

        // Bukan Anggota Tim / Ketua Tim (Penyelia, luar tim): tombol Buat KKP Baru tidak tampil
        foreach ([$this->penyelia, User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('working-papers.index'))->assertOk()->assertDontSee('Buat KKP Baru');
        }
    }

    public function test_ketua_tim_also_creates_kkp_and_only_one_kkp_per_engagement(): void
    {
        // Ketua Tim membuat KKP: dirinya pembuat sekaligus Ketua Tim / reviewer
        $form = $this->actingAs($this->lead)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertOk();
        $this->assertSame(['role' => 'Ketua Tim', 'leader' => 'Sofyan Irawan', 'self' => true], $form->viewData('leaders')[$this->engagement->id]);
        $this->actingAs($this->lead)->get(route('working-papers.index'))->assertSee('Buat KKP Baru')->assertDontSee('data-create-locked', false);

        $this->actingAs($this->lead)->post(route('working-papers.store'), $this->payload([], [$this->section(['title' => 'KKP Ketua Tim'])]))->assertRedirect();
        $paper = WorkingPaper::sole();
        $this->assertSame([$this->lead->id, $this->lead->id, 'Ketua Tim', $this->lead->id, $this->lead->id],
            [$paper->created_by, $paper->prepared_by, $paper->creator_role, $paper->ketua_tim_id, $paper->reviewed_by]);
        $rows = $this->actingAs($this->lead)->get(route('working-papers.index'))->assertDontSee('Dibuat Ketua Tim')->viewData('rows');
        $this->assertSame(['Sofyan Irawan', 'Ketua Tim', 'Sofyan Irawan'], [$rows[0]['preparer'], $rows[0]['creator_role'], $rows[0]['reviewer']]);

        // KKP engagement sudah dibuat: Anggota Tim maupun Ketua Tim tidak dapat membuat KKP baru lagi
        foreach ([$this->auditor, $this->lead] as $user) {
            $this->actingAs($user)->get(route('working-papers.index'))->assertSee('data-create-locked', false);
            $this->actingAs($user)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertForbidden();
            $this->actingAs($user)->post(route('working-papers.store'), $this->payload())
                ->assertSessionHasErrors(['audit_engagement_id' => "KKP untuk engagement {$this->engagement->engagement_code} sudah dibuat ({$paper->wp_code}). Tambahkan Judul KKP baru melalui Isi / Edit KKP tersebut."]);
        }
        $this->assertSame(1, WorkingPaper::count());

        // Engagement lain tim yang sama masih dapat dibuat KKP; yang sudah ada KKP tampil nonaktif di dropdown
        $other = AuditEngagement::create([
            'title' => 'Audit Kedua', 'department_id' => $this->department->id, 'spt_id' => $this->engagement->spt_id,
            'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-03-01', 'end_date' => '2026-06-30',
        ]);
        $this->approveAuditProgram($other);
        $form = $this->actingAs($this->auditor)->get(route('working-papers.create'))->assertOk()
            ->assertSee('(KKP sudah dibuat: '.$paper->wp_code.')')->assertSee('data-kkp-locked', false);
        $this->assertSame([$other->id], $form->viewData('engagements')->pluck('id')->all());
    }

    public function test_only_anggota_tim_and_ketua_tim_create_kkp_after_audit_program_is_approved(): void
    {
        // Penyelia dan Administrator tidak membuat KKP walau tergabung di SPT
        foreach ([$this->penyelia, $this->admin] as $user) {
            $this->actingAs($user)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertForbidden();
            $this->actingAs($user)->post(route('working-papers.store'), $this->payload())->assertForbidden();
        }
        $this->assertSame(0, WorkingPaper::count());

        // Audit Program belum seluruhnya Reviewed: Anggota Tim pun belum dapat membuat KKP
        AuditProcedure::query()->update(['status' => 'In Review']);
        // Banner kuning "KKP dapat dibuat setelah ..." sudah dihapus; follow up juga belum muncul
        foreach ([$this->auditor, $this->lead, $this->penyelia] as $user) {
            $this->actingAs($user)->get(route('working-papers.index'))->assertOk()
                ->assertDontSee('Buat KKP Baru')->assertDontSee('KKP dapat dibuat setelah Audit Program')->assertDontSee('Follow up Anggota Tim');
        }
        $this->actingAs($this->auditor)->get(route('working-papers.create'))->assertForbidden();
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload())->assertSessionHasErrors('audit_engagement_id');
        $this->assertSame(0, WorkingPaper::count());

        // Engagement tanpa Audit Program sama sekali juga belum
        AuditProcedure::query()->delete();
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload())->assertSessionHasErrors('audit_engagement_id');

        // Audit Program disetujui: Anggota Tim membuat KKP, Ketua Tim menjadi reviewer
        $this->approveAuditProgram($this->engagement);
        $this->actingAs($this->auditor)->get(route('working-papers.index'))->assertSee('Buat KKP Baru')->assertDontSee('Follow up Anggota Tim');
        // Ketua Tim / Penanggungjawab dan Penyelia diminta mem-follow up Anggota Tim selama KKP belum dibuat
        foreach ([$this->lead, $this->penyelia] as $user) {
            $this->actingAs($user)->get(route('working-papers.index'))->assertOk()
                ->assertSee('Follow up Anggota Tim untuk membuat KKP')->assertSee($this->engagement->engagement_code)->assertSee('Nikiyatul Adawiyah');
        }
        $this->actingAs(User::factory()->create())->get(route('working-papers.index'))->assertDontSee('Follow up Anggota Tim');
        $this->actingAs($this->auditor)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertOk();
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['prepared_by' => $this->lead->id], [
            $this->section(['kondisi' => 'Diuji 50 sampel.']),
        ]))->assertRedirect();

        $paper = WorkingPaper::sole();
        // KKP sudah dibuat: follow up hilang
        $this->actingAs($this->lead)->get(route('working-papers.index'))->assertDontSee('Follow up Anggota Tim');
        $this->assertSame($this->auditor->id, $paper->created_by);
        $this->assertSame($this->auditor->id, $paper->prepared_by); // pembuat tidak dapat diisi manual
        $this->assertSame('Anggota Tim', $paper->creator_role);
        $this->assertSame($this->lead->id, $paper->ketua_tim_id);
        $this->assertSame($this->lead->id, $paper->reviewed_by);
        $this->assertSame('In Progress', $paper->status);

        // Tim yang bukan pembuat tetap dapat menambah bagian KKP-nya sendiri, lalu Ketua Tim meninjau
        $this->actingAs($this->member)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]),
            $this->section(['title' => 'Judul KKP 2', 'kondisi' => 'Selisih stok.']),
        ]))->assertRedirect();
        $this->assertSame([$this->auditor->id, $this->member->id], $paper->fresh()->sections->pluck('prepared_by')->all());
        // Tiap penyusun mengajukan Judul KKP-nya, Ketua Tim menyetujui per Judul KKP
        [$first, $second] = $paper->fresh()->sections->all();
        $first->update(['kondisi' => 'Diuji 50 sampel pembayaran.']);
        $this->reviewSection($this->member, $paper, $first, 'submit')->assertForbidden(); // bukan penyusunnya
        $this->reviewSection($this->auditor, $paper, $first, 'submit');
        $this->reviewSection($this->member, $paper, $second, 'submit');
        $this->reviewSection($this->lead, $paper, $first, 'approve');
        $this->assertSame('In Review', $paper->fresh()->status);
        $this->reviewSection($this->lead, $paper, $second, 'approve');
        $this->assertSame('Reviewed', $paper->fresh()->status);
    }

    public function test_anggota_kkp_uses_ketua_tim_from_team(): void
    {
        foreach ([[$this->auditor, 'Anggota Tim']] as [$creator, $role]) {
            $this->actingAs($creator)->post(route('working-papers.store'), $this->payload([], [$this->section(['title' => "KKP {$role}"])]))->assertRedirect();

            $paper = WorkingPaper::where('title', "KKP {$role}")->sole();
            $this->assertSame($creator->id, $paper->created_by);
            $this->assertSame($creator->id, $paper->prepared_by);
            $this->assertSame($role, $paper->creator_role);
            $this->assertSame($this->lead->id, $paper->ketua_tim_id);
            $this->assertSame($this->lead->id, $paper->reviewed_by);
        }

        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))
            ->assertOk()->assertSeeInOrder(['Dibuat oleh', 'Nikiyatul Adawiyah', 'Role Pembuat', 'Anggota Tim', 'Ketua Tim', 'Sofyan Irawan', 'Direview oleh', 'Sofyan Irawan']);

        // Tanpa Ketua Tim / Lead Auditor, reviewer tidak dapat ditentukan
        $this->engagement->spt->update(['ketua_tim_id' => null]);
        $this->engagement->update(['lead_auditor_id' => null]);
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload())->assertSessionHasErrors('audit_engagement_id');
    }

    public function test_review_workflow(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['kondisi' => 'Diuji 50 sampel pembayaran.']),
            $this->section(['title' => 'Judul KKP 2']),
        ]));
        $paper = WorkingPaper::sole();
        [$first, $second] = $paper->sections->all();
        $this->assertKkpSteps($paper, ['current', 'todo', 'todo', 'todo']);
        $this->assertSame(['draft', 'draft'], $paper->sections->pluck('review_status')->all());

        // Judul KKP diajukan per bagian dan wajib memiliki hasil analisis
        $this->reviewSection($this->auditor, $paper, $second, 'submit')
            ->assertSessionHasErrors(['review' => 'Lengkapi HASIL ANALISIS KKP 2 — Judul KKP 2 (minimal Uraian KONDISI) terlebih dahulu.']);
        $this->reviewSection($this->auditor, $paper, $first, 'submit')->assertSessionHasNoErrors();
        $this->assertSame(['submitted', 'In Progress'], [$first->fresh()->review_status, $paper->fresh()->status]);
        $this->assertFalse($first->fresh()->canEdit($this->auditor)); // sudah diajukan: terkunci sampai dikembalikan

        $second->update(['kondisi' => 'Selisih stok.']);
        $this->reviewSection($this->auditor, $paper, $second, 'submit');
        $this->assertSame('In Review', $paper->fresh()->status);
        // Seluruh Judul KKP diajukan: In Progress & Already Submitted tercentang, In Review aktif
        $this->assertKkpSteps($paper, ['done', 'done', 'current', 'todo']);
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertSee('data-kkp-approvals', false)->assertSee('0/2 disetujui');
        // Daftar KKP: Ketua Tim melihat KKP-nya di atas dengan penanda tindakan & progres per Judul KKP
        $row = collect($this->actingAs($this->lead)->get(route('working-papers.index'))->assertOk()->assertSee('KKP Saya')->viewData('rows'))->first();
        $this->assertSame([true, ['Penanggungjawab', 'Ketua Tim'], '2 Judul KKP menunggu review Anda', ['approved' => 0, 'submitted' => 2, 'returned' => 0]],
            [$row['mine'], $row['roles'], $row['action'], $row['sections']]);
        // Nama yang tidak ada di SPT tidak melihat KKP-nya; Super Admin melihat tanpa penanda miliknya
        $this->assertCount(0, $this->actingAs(User::factory()->create())->get(route('working-papers.index'))->viewData('rows'));
        $this->assertSame([false, null], (fn ($r) => [$r['mine'], $r['action']])(collect($this->actingAs($this->admin)->get(route('working-papers.index'))->viewData('rows'))->first()));

        // Hanya Ketua Tim yang menyetujui: bukan Anggota, Penyelia, maupun Admin
        $this->reviewSection($this->auditor, $paper, $first, 'approve')->assertForbidden();
        $this->reviewSection($this->penyelia, $paper, $first, 'approve')->assertForbidden();
        $this->reviewSection($this->admin, $paper, $first, 'approve')->assertForbidden();

        // Dikembalikan wajib dengan catatan; penyusun memperbaiki lalu mengajukan kembali
        $this->reviewSection($this->lead, $paper, $first, 'return')->assertSessionHasErrors('review_note');
        $this->reviewSection($this->lead, $paper, $first, 'return', 'Tambahkan jumlah sampel.');
        $this->assertSame(['returned', 'Tambahkan jumlah sampel.', 'In Progress'], [$first->fresh()->review_status, $first->fresh()->review_note, $paper->fresh()->status]);
        $this->assertTrue($first->fresh()->canEdit($this->auditor));
        $this->reviewSection($this->auditor, $paper, $first, 'submit');

        $this->reviewSection($this->lead, $paper, $first, 'approve');
        $this->reviewSection($this->lead, $paper, $second, 'approve');
        $paper->refresh();
        $this->assertSame('Reviewed', $paper->status);
        $this->assertSame($this->lead->id, $paper->reviewed_by);
        $this->assertFalse($paper->canEdit($this->auditor));
        $this->assertKkpSteps($paper, ['done', 'done', 'done', 'done']);
    }

    /** Stepper detail KKP: In Progress → Already Submitted → In Review → Reviewed by Ketua Tim. */
    private function assertKkpSteps(WorkingPaper $paper, array $states): void
    {
        $html = $this->actingAs($this->auditor)->get(route('working-papers.show', $paper))->assertOk()
            ->assertSeeInOrder(['In Progress', 'Already Submitted', 'In Review', 'Reviewed by Ketua Tim'])
            ->getContent();

        $stepper = str($html)->after('data-kkp-stepper')->before('</ol>');
        preg_match_all('/data-step="(\w+)"/', $stepper, $matches);
        $this->assertSame($states, $matches[1]);
    }

    public function test_team_fills_and_edits_kkp_but_only_admin_deletes(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['attachments' => [UploadedFile::fake()->create('kkp.xlsx', 10)]]));
        $paper = WorkingPaper::sole();
        $sectionId = $paper->sections->first()->id;
        $outsider = User::factory()->create();

        // Di luar tim (termasuk Administrator) tidak membuat KKP
        $this->actingAs($outsider)->get(route('working-papers.create'))->assertForbidden();
        $this->actingAs($outsider)->post(route('working-papers.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->post(route('working-papers.store'), $this->payload())->assertForbidden();

        // Seluruh tim (Anggota, Penyelia, Ketua Tim) dapat membuka form selama belum Reviewed,
        // tetapi KKP 1 hanya berubah bila disimpan penyusunnya (Nikiyatul); Penyelia hanya melihat
        foreach ([$this->auditor, $this->penyelia, $this->lead] as $user) {
            $isPenyelia = $user->is($this->penyelia);
            // Penyelia membuka form untuk melihat: tombolnya berlabel "Lihat", menyimpan ditolak
            $this->actingAs($user)->get(route('working-papers.show', $paper))
                ->assertSee($isPenyelia ? '</i> Lihat' : 'Isi / Edit KKP', false);
            $response = $this->actingAs($user)->put(route('working-papers.update', $paper), $this->payload([], [$this->section(['id' => $sectionId, 'title' => "Revisi {$user->id}"])]));
            $isPenyelia ? $response->assertForbidden() : $response->assertRedirect(route('working-papers.show', $paper));
            $this->assertSame("Revisi {$this->auditor->id}", $paper->fresh()->title);
            $this->assertSame($this->auditor->id, $paper->fresh()->prepared_by);
        }
        $this->actingAs($outsider)->get(route('working-papers.edit', $paper))->assertForbidden();
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertOk()->assertSee('kkp.xlsx');

        $paper->update(['status' => 'Reviewed']);
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertForbidden();
        $this->actingAs($this->auditor)->delete(route('working-papers.destroy', $paper))->assertForbidden();
        $this->actingAs($this->auditor)->get(route('working-papers.show', $paper))->assertDontSee('Edit KKP');

        // Admin tetap dapat mengubah KKP yang sudah ditinjau
        $this->actingAs($this->admin)->get(route('working-papers.show', $paper))->assertSee('Edit KKP');
        $this->actingAs($this->admin)->put(route('working-papers.update', $paper), $this->payload([], [$this->section(['id' => $sectionId, 'title' => 'Judul Revisi'])]))
            ->assertRedirect(route('working-papers.show', $paper));
        $this->assertSame('Judul Revisi', $paper->fresh()->title);

        $file = $paper->attachments()->sole()->file_path;
        $this->actingAs($this->admin)->delete(route('working-papers.destroy', $paper))->assertRedirect(route('working-papers.index'));
        $this->assertModelMissing($paper);
        $this->assertDatabaseCount('working_paper_sections', 0);
        Storage::disk('local')->assertMissing($file);
    }

    public function test_kkp_section_with_finding_elements_forms_draft_dts(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [$this->section([
            'kondisi' => '<p>Terdapat 3 pembayaran ganda.</p>', 'kriteria' => 'SOP Pembayaran Vendor.', 'sebab' => 'Tidak ada kontrol.',
            'akibat' => 'Kerugian.', 'rekomendasi' => 'Aktifkan kontrol duplikasi pembayaran di ERP.',
        ])]));
        $paper = WorkingPaper::sole();
        $section = $paper->sections->sole();

        // DTS otomatis (Draft DTS), isi teks polos dari KKP, Kode Temuan = nomor DTS (dari nomor KKP) + urutan Judul KKP
        $finding = Finding::sole();
        $this->assertSame(Finding::numberFromKkp($paper->wp_code).'-01', $finding->nomor_dts);
        $this->assertSame([$section->id, 'Draft DTS', 'Pengujian Pembayaran Vendor', '<p>Terdapat 3 pembayaran ganda.</p>', $this->auditor->id],
            [$finding->working_paper_section_id, $finding->dts_stage, $finding->title, $finding->kondisi, $finding->assigned_to]);
        $this->assertFalse($finding->isKkpApproved());
        $this->assertSame(0, Recommendation::count()); // rekomendasi dibuat setelah Persetujuan DTS
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertSee($finding->nomor_dts)->assertSee('menunggu approval KKP');

        // Isi KKP diperbarui → Draft DTS ikut; unsur temuan dihapus → Draft DTS ikut terhapus
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([], [$this->section([
            'id' => $section->id, 'kondisi' => 'Terdapat 4 pembayaran ganda.', 'kriteria' => 'SOP Pembayaran Vendor.', 'rekomendasi' => 'Aktifkan kontrol.',
        ])]))->assertRedirect();
        $this->assertSame(['Terdapat 4 pembayaran ganda.', 'Aktifkan kontrol.'], [$finding->fresh()->kondisi, $finding->fresh()->rekomendasi]);
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([], [$this->section([
            'id' => $section->id, 'kondisi' => 'Sesuai SOP.', 'kriteria' => '', 'rekomendasi' => '',
        ])]))->assertRedirect();
        $this->assertSame(0, Finding::count());
    }

    public function test_each_kkp_section_becomes_its_own_temuan_in_one_dts(): void
    {
        // KKP 1 oleh Nikiyatul, KKP 2 oleh Rina (Anggota Tim)
        $full = ['kriteria' => 'SOP.', 'rekomendasi' => 'Perbaiki.'];
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [$this->section(['kondisi' => 'Pembayaran ganda.'] + $full)]));
        $paper = WorkingPaper::sole();
        $this->actingAs($this->member)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]),
            $this->section(['title' => 'Pengujian Persediaan', 'kondisi' => 'Selisih stok.', 'rekomendasi' => 'Stock opname berkala.', 'kriteria' => 'SOP Persediaan.']),
        ]));

        [$first, $second] = Finding::orderBy('nomor_dts')->get()->all();
        $base = Finding::numberFromKkp($paper->wp_code);
        $this->assertSame([$base.'-01', $base.'-02'], [$first->nomor_dts, $second->nomor_dts]);
        $this->assertSame([$this->auditor->id, $this->member->id], [$first->assigned_to, $second->assigned_to]);
        $this->assertSame($base, Finding::documentNumber($this->engagement));

        // Form Edit DTS: sumber Judul KKP tampil; judul & uraian terkunci (mengikuti KKP) selama belum disetujui
        $this->actingAs($this->auditor)->get(route('findings.edit', $second))->assertOk()
            ->assertSee($paper->wp_code.' · KKP 2')->assertSee('Mengikuti KKP')->assertSee('DRAFT DTS — KKP atas temuan ini belum disetujui Ketua Tim')
            ->assertDontSee('Isi Otomatis dari KKP');

        // Daftar DTS: satu baris DTS dengan dua temuan, keduanya menunggu approval KKP
        $row = $this->actingAs($this->lead)->get(route('findings.index'))->viewData('rows')->sole();
        $this->assertSame([$base, 2, 0], [$row['code'], $row['total'], $row['approved']]);
        $this->assertSame(['draft', 'draft'], array_column(array_column($row['items'], 'kkp'), 'key'));
    }

    public function test_kkp_holds_many_attachments_with_preview_download_and_delete(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([
            'attachments' => [
                UploadedFile::fake()->image('foto-gudang.png'),
                UploadedFile::fake()->create('laporan.pdf', 30, 'application/pdf'),
                UploadedFile::fake()->create('rekap.xlsx', 20),
            ],
        ]))->assertRedirect();

        $paper = WorkingPaper::sole();
        $this->assertSame(['foto-gudang.png', 'laporan.pdf', 'rekap.xlsx'], $paper->attachments->pluck('file_name')->all());
        $this->assertSame(['image', 'pdf', 'sheet'], $paper->attachments->pluck('kind')->all());
        [$image, $pdf, $sheet] = $paper->attachments->all();

        // Pratinjau: gambar & PDF dibuka langsung (inline); unduh lewat ?download=1; Excel dibaca popup dari isi filenya
        $view = $this->actingAs($this->lead)->get(route('working-papers.attachments.show', [$paper, $pdf]))->assertOk();
        $this->assertSame('application/pdf', $view->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', $view->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline', $this->get(route('working-papers.attachments.show', [$paper, $image]))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('working-papers.attachments.show', [$paper, $pdf, 'download' => 1]))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('working-papers.attachments.show', [$paper, $sheet]))->headers->get('Content-Disposition'));

        // Lampiran KKP lain tidak dapat dibuka lewat KKP ini
        $other = WorkingPaper::create(['wp_code' => 'KKP-2026-099', 'audit_engagement_id' => $this->engagement->id, 'title' => 'Lain', 'area' => 'x', 'prepared_date' => '2026-02-01', 'status' => 'In Progress']);
        $this->get(route('working-papers.attachments.show', [$other, $pdf]))->assertNotFound();

        // Halaman detail & form: nama file membuka popup pratinjau (data lampiran), bukan tautan unduh
        $this->get(route('working-papers.show', $paper))->assertOk()->assertSee('data-kkp-file', false)->assertSee('laporan.pdf')->assertSee('data-kkp-file-viewer', false);
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertOk()
            ->assertSee('name="attachments[]" multiple', false)->assertSee('laporan.pdf')->assertSee('vendor/tinymce/tinymce.min.js', false);
        $row = $this->actingAs($this->lead)->get(route('working-papers.index'))->viewData('rows')->firstWhere('id', $paper->id);
        $this->assertSame(['PNG', 2], [$row['file'], $row['more_files']]);

        // Hapus satu lampiran + tambah satu lagi dalam sekali simpan
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([
            'remove_attachments' => [$pdf->id],
            'attachments' => [UploadedFile::fake()->create('memo.docx', 15)],
        ], [$this->section(['id' => $paper->sections->first()->id])]))->assertRedirect();
        $this->assertSame(['foto-gudang.png', 'rekap.xlsx', 'memo.docx'], $paper->attachments()->pluck('file_name')->all());
        Storage::disk('local')->assertMissing($pdf->file_path);
        Storage::disk('local')->assertExists($image->file_path);

        // Menghapus KKP menghapus seluruh file lampirannya
        $paths = $paper->attachments()->pluck('file_path');
        $this->actingAs($this->admin)->delete(route('working-papers.destroy', $paper));
        $paths->each(fn ($path) => Storage::disk('local')->assertMissing($path));
        $this->assertDatabaseCount('working_paper_attachments', 0);
    }

    /** Jenis & ukuran huruf mengikuti template KKP kecuali diubah penyusun lewat editor (kelas ams-fs), di teks maupun tabel. */
    public function test_pasted_fonts_follow_template_but_editor_font_changes_stay(): void
    {
        $pasted = '<table><tbody><tr><td><p style="text-align:right;"><span style="font-size:8pt;">7.317.175.352</span></p></td></tr></tbody></table>'
            .'<p><span style="font-size:10pt;color:#ff0000;">Tempelan</span> <span class="ams-fs" style="font-size: 16pt;">Pilihan editor</span></p>'
            // Jenis & ukuran huruf yang diubah penyusun di dalam tabel juga tetap tersimpan
            .'<table><tbody><tr><td><p><span class="ams-fs" style="font-size: 9pt; font-family: Arial, Helvetica, sans-serif;">13.404.986.100</span></p></td></tr></tbody></table>';
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [$this->section(['kondisi' => $pasted])]))->assertRedirect();

        $section = WorkingPaper::sole()->sections->sole();
        $this->assertSame('<table><tbody><tr><td><p style="text-align:right;">7.317.175.352</p></td></tr></tbody></table>'
            .'<p><span style="color:#ff0000;">Tempelan</span> <span class="ams-fs" style="font-size:16pt;">Pilihan editor</span></p>'
            .'<table><tbody><tr><td><p><span class="ams-fs" style="font-size:9pt;font-family:Arial, Helvetica, sans-serif;">13.404.986.100</span></p></td></tr></tbody></table>', $section->kondisi);
        $this->actingAs($this->lead)->get(route('working-papers.show', $section->working_paper_id))->assertOk()
            ->assertSee('style="font-size:9pt;font-family:Arial, Helvetica, sans-serif;"', false);

        // Isi lama yang sudah tersimpan dengan ukuran tempelan: tampil seukuran template tanpa mengubah data
        $section->forceFill(['kondisi' => '<p><span style="font-size:8pt;">Lama</span></p>'])->saveQuietly();
        $this->actingAs($this->lead)->get(route('working-papers.show', $section->working_paper_id))->assertOk()
            ->assertSee('<p>Lama</p>', false)->assertDontSee('font-size:8pt', false);
        $this->assertSame('<p><span style="font-size:8pt;">Lama</span></p>', $section->fresh()->kondisi);

        // Sel tabel: angka tidak dipotong di tengah
        $this->assertStringContainsString('.kkp-rich td, .kkp-rich th { overflow-wrap: break-word; word-break: normal; }',
            file_get_contents(resource_path('views/working-papers/partials/document-styles.blade.php')));
    }

    public function test_rich_text_is_sanitised_and_file_mentions_follow_attachments(): void
    {
        // Isian editor: HTML dibersihkan; mention file baru (token) menunjuk ke lampiran yang baru diunggah
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([
            'attachments' => [UploadedFile::fake()->create('bukti-transfer.pdf', 10, 'application/pdf')],
            'attachment_tokens' => ['new-1'],
        ], [$this->section([
            'kondisi' => '<p>Lihat <a class="kkp-mention" href="#lampiran-new-1">@nama-lama.pdf</a> dan <a class="kkp-mention" href="#lampiran-new-9">@tidak-ada.pdf</a>.</p><p><img src="x" onerror="alert(1)"></p>',
            'kriteria' => '<table><tbody><tr><td>SOP</td><td>Pasal 3</td></tr></tbody></table>',
            'sebab' => '<p>&nbsp;</p>',
            'rekomendasi' => "Baris satu\nBaris dua",
        ])]))->assertRedirect();

        $paper = WorkingPaper::sole();
        $section = $paper->sections->sole();
        $attachment = $paper->attachments->sole();

        $this->assertSame('<p>Lihat <a class="kkp-mention" href="#lampiran-'.$attachment->id.'">@bukti-transfer.pdf</a> dan @tidak-ada.pdf.</p><p></p>', $section->kondisi);
        $this->assertNull($section->sebab); // editor kosong
        $this->assertSame("Baris satu\nBaris dua", $section->rekomendasi); // teks polos tetap didukung
        $this->assertSame($section->kondisi, $paper->kondisi); // bagian 1 dicerminkan ke KKP

        // Dokumen: format tampil, mention membuka popup pratinjau lampirannya
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertOk()
            ->assertSee('<td>SOP</td>', false)
            ->assertSee('class="kkp-mention" href="'.e(route('working-papers.attachments.show', [$paper, $attachment])).'"', false)
            ->assertSee('Baris satu<br>', false)
            ->assertDontSee('onerror', false)->assertDontSee('alert(1)', false);

        // Teks bagian untuk komentar tinjauan = teks yang terbaca di dokumen (tanpa tag)
        $paper->load('sections', 'attachments');
        $this->assertSame('Lihat @bukti-transfer.pdf dan @tidak-ada.pdf.', $paper->sectionText("s{$section->id}.kondisi"));
        $this->assertSame("Baris satu\nBaris dua", $paper->sectionText("s{$section->id}.rekomendasi"));

        // Lampiran dihapus: mention pada isian yang disimpan ulang menjadi teks biasa
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload(['remove_attachments' => [$attachment->id]], [
            $this->section(['id' => $section->id, 'kondisi' => $section->kondisi]),
        ]))->assertRedirect();
        $this->assertSame('<p>Lihat @bukti-transfer.pdf dan @tidak-ada.pdf.</p><p></p>', $section->fresh()->kondisi);

        // DTS terbentuk dari KKP sebagai isi editor (HTML, form DTS juga memakai editor); mention lampiran KKP jadi teks biasa
        $finding = Finding::sole();
        $this->assertSame('<p>Lihat @bukti-transfer.pdf dan @tidak-ada.pdf.</p><p></p>', $finding->kondisi);
        $this->actingAs($this->admin)->get(route('findings.edit', $finding))->assertOk()
            ->assertSee('Lihat @bukti-transfer.pdf dan @tidak-ada.pdf.')->assertDontSee('kkp-mention');
    }

    public function test_page_one_fields_come_from_audit_program_and_are_not_editable_in_kkp(): void
    {
        // Audit Program (Ketua Tim SPT) menyimpan Identifikasi Resiko; KKP mengambil isian halaman 1 dari sini
        AuditProcedure::query()->delete(); // prosedur uji dari setUp
        $this->actingAs($this->lead)->post(route('audit-programs.store'), [
            'audit_engagement_id' => $this->engagement->id, 'area' => 'Account Payable', 'objective' => 'Memastikan pembayaran vendor sah.',
            'scope' => 'Pembayaran vendor Januari–Desember 2025.', 'risk_identification' => 'Pembayaran ganda kepada vendor.',
            'methods' => ['Substantive Testing', 'Analytical Review'], 'sample_type' => 'Sample', 'sample_size' => 50, 'auditor_ids' => [$this->auditor->id],
        ])->assertRedirect();
        $procedure = AuditProcedure::sole();
        $this->assertSame('Pembayaran ganda kepada vendor.', $procedure->risk_identification);
        $this->approveAuditProgram($this->engagement); // KKP baru dapat dibuat setelah Audit Program disetujui
        $this->actingAs($this->auditor)->get(route('audit-programs.show', $procedure))->assertSee('Pembayaran ganda kepada vendor.');

        // Form KKP: tanpa Tanggal Pelaksanaan & tanpa editor untuk isian tersebut; nilainya tampil hanya-baca dari Audit Program
        $form = $this->actingAs($this->auditor)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertOk()
            ->assertSee('data-program-panel', false)
            ->assertDontSee('Tanggal Pelaksanaan')->assertDontSee('name="execution_start"', false)
            ->assertDontSee('name="tujuan"', false)->assertDontSee('name="sasaran_pemeriksaan"', false)->assertDontSee('name="risk_assessment_id"', false);
        $this->assertSame([
            'Sasaran Pemeriksaan' => 'Account Payable',
            'Tujuan Pemeriksaan' => 'Memastikan pembayaran vendor sah.',
            'Ruang Lingkup Pemeriksaan' => 'Pembayaran vendor Januari–Desember 2025.',
            'Identifikasi Resiko' => 'Pembayaran ganda kepada vendor.',
            'Teknik Pengumpulan dan Pengujian Data' => 'Substantive Testing, Analytical Review (sampel: n=50)',
        ], collect($form->viewData('sync')[$this->engagement->id]['program'])->pluck('text', 'label')->all());

        // Simpan: isian disalin dari Audit Program, apa pun yang dikirim form
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['tujuan' => 'Diketik manual', 'execution_start' => '2026-01-16']))->assertRedirect();
        $paper = WorkingPaper::sole();
        $this->assertSame(
            ['Account Payable', 'Memastikan pembayaran vendor sah.', 'Pembayaran vendor Januari–Desember 2025.', 'Pembayaran ganda kepada vendor.', 'Substantive Testing, Analytical Review (sampel: n=50)', null],
            [$paper->sasaran_pemeriksaan, $paper->tujuan, $paper->ruang_lingkup, $paper->identifikasi_risiko, $paper->teknik, $paper->execution_start]
        );
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertOk()
            ->assertSeeInOrder(['Sasaran Pemeriksaan', 'Account Payable', 'Tujuan Pemeriksaan', 'Memastikan pembayaran vendor sah.', 'Identifikasi Resiko', 'Pembayaran ganda kepada vendor.', 'Teknik Pengumpulan dan Pengujian Data', 'Substantive Testing, Analytical Review (sampel: n=50)'])
            ->assertDontSee('Tanggal Pelaksanaan');

        // Audit Program berubah / bertambah: KKP mengikuti saat disimpan ulang; beberapa prosedur diberi ID Prosedur
        $procedure->update(['objective' => 'Memastikan pembayaran vendor sah dan tepat waktu.']);
        $second = new AuditProcedure(['audit_engagement_id' => $this->engagement->id, 'area' => 'Persediaan', 'objective' => 'Memastikan stok akurat.', 'method' => 'Observation', 'sample_type' => 'Population', 'auditor_id' => $this->auditor->id]);
        $second->setRelation('engagement', $this->engagement);
        $second->save();

        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([], [$this->section(['id' => $paper->sections->first()->id])]))->assertRedirect();
        $paper->refresh();
        $this->assertSame("{$procedure->procedure_code} — Memastikan pembayaran vendor sah dan tepat waktu.\n{$second->procedure_code} — Memastikan stok akurat.", $paper->tujuan);
        $this->assertSame("{$procedure->procedure_code} — Account Payable\n{$second->procedure_code} — Persediaan", $paper->sasaran_pemeriksaan);
        $this->assertSame('Pembayaran ganda kepada vendor.', preg_replace('/^.* — /', '', $paper->identifikasi_risiko)); // hanya prosedur yang mengisinya

        // Audit Program dihapus: isi KKP yang sudah tersimpan tidak dikosongkan dan tetap tampil di form
        AuditProcedure::query()->delete();
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload([], [$this->section(['id' => $paper->sections->first()->id])]))->assertRedirect();
        $this->assertStringContainsString('Memastikan stok akurat.', $paper->fresh()->tujuan);
        $sync = $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertOk()->viewData('sync')[$this->engagement->id];
        $this->assertStringContainsString('Memastikan stok akurat.', collect($sync['program'])->firstWhere('label', 'Tujuan Pemeriksaan')['text']);
    }

    public function test_ketua_tim_edits_unapproved_kkp_content_in_review_mode(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['kondisi' => '<p>Kondisi awal.</p>', 'kriteria' => '<p>SOP.</p>', 'rekomendasi' => '<p>Perbaiki.</p>']),
            $this->section(['title' => 'Judul KKP 2', 'kondisi' => '<p>Kondisi dua.</p>']),
        ]));
        $paper = WorkingPaper::sole();
        [$first, $second] = $paper->sections->all();
        // Judul KKP 2 sudah disetujui Ketua Tim: terkunci di mode review
        $second->update(['review_status' => 'approved']);
        $keyFirst = "s{$first->id}.kondisi";
        $keySecond = "s{$second->id}.kondisi";

        // Tombol & penanda isi hanya untuk Ketua Tim; Judul KKP yang disetujui tidak ditandai
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertOk()
            ->assertSee('data-inline-start', false)->assertSee(route('working-papers.inline', $paper), false)
            ->assertSee('data-inline-key="'.$keyFirst.'"', false)->assertDontSee('data-inline-key="'.$keySecond.'"', false)
            ->assertSee('data-kkp-document', false);
        foreach ([$this->auditor, $this->penyelia, $this->admin] as $user) {
            $this->actingAs($user)->get(route('working-papers.show', $paper))->assertOk()->assertDontSee('data-inline-start', false);
            $this->actingAs($user)->patchJson(route('working-papers.inline', $paper), ['values' => [$keyFirst => '<p>x</p>']])->assertForbidden();
        }

        // Ketua Tim menyimpan dari review: isi dibersihkan, Judul KKP disetujui diabaikan, mention lampiran tetap
        $this->actingAs($this->lead)->patchJson(route('working-papers.inline', $paper), ['values' => [
            $keyFirst => '<p>Kondisi <b>diperbaiki</b>.</p><p><br></p><p onclick="x()">Baris baru.</p>',
            $keySecond => '<p>Tidak boleh berubah.</p>',
            'paper.tujuan' => '<p>Tidak boleh.</p>',
        ]])->assertOk()->assertJson(['ok' => true]);

        $this->assertStringContainsString('Kondisi <b>diperbaiki</b>.', $first->fresh()->kondisi);
        $this->assertStringContainsString('Baris baru.', $first->fresh()->kondisi);
        $this->assertStringNotContainsString('onclick', $first->fresh()->kondisi);
        $this->assertSame('<p>Kondisi dua.</p>', $second->fresh()->kondisi);
        // Draft DTS ikut tersinkron dari KKP yang belum disetujui
        $this->assertStringContainsString('diperbaiki', (string) $first->fresh()->finding?->kondisi);

        // Dicatat di panel tinjauan (bukan komentar terbuka) & penyusun diberi tahu
        $log = $paper->comments()->where('kind', 'edit')->sole();
        $this->assertStringContainsString('Uraian KONDISI', $log->body);
        $thread = collect($this->actingAs($this->lead)->getJson(route('working-papers.comments.index', $paper))->json('threads'))->firstWhere('id', $log->id);
        $this->assertSame(['edit', false, false], [$thread['kind'], $thread['can_resolve'], $thread['can_delete']]);
        $this->assertContains('Ketua Tim mengubah isi KKP Anda', $this->auditor->notifications()->pluck('data')->pluck('title')->all());

        // Tanpa perubahan: tidak ada log baru
        $this->actingAs($this->lead)->patchJson(route('working-papers.inline', $paper), ['values' => [$keyFirst => $first->fresh()->kondisi]])->assertOk();
        $this->assertSame(1, $paper->comments()->where('kind', 'edit')->count());
    }
}
