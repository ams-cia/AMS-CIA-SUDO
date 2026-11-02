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
        $this->admin = $this->admin(); // hapus KKP hanya oleh Administrator
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-006/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'penanggungjawab_id' => $this->lead->id, 'ketua_tim_id' => $this->lead->id,
            'penyelia_id' => $this->penyelia->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->auditor->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $this->department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'Audit Program',
        ]);
        $this->approveAuditProgram($this->engagement); // KKP dibuat setelah Audit Program disetujui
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
        $procedure->update(['status' => 'Reviewed']); // Audit Program disetujui → KKP dapat dibuat
        $this->engagement->unsetRelation('procedures');

        return $procedure->fresh();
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
            ['role' => 'Anggota Tim', 'names' => ['Nikiyatul Adawiyah']],
        ], $sync['spt']['team']);
        $this->assertSame([['code' => $procedure->procedure_code, 'area' => 'Account Payable', 'scope' => 'Pembayaran vendor Januari–Desember 2025.']], $sync['programs']);
        $this->assertSame(['role' => 'Anggota Tim', 'leader' => 'Sofyan Irawan', 'self' => false], $response->viewData('leaders')[$this->engagement->id]);

        // Engagement tanpa SPT (tanpa Anggota Tim & Audit Program) tidak dapat dipilih; Ketua Tim tidak membuat KKP
        $bare = AuditEngagement::create([
            'title' => 'Audit Tanpa SPT', 'department_id' => $this->department->id, 'lead_auditor_id' => $this->lead->id,
            'start_date' => '2026-02-01', 'end_date' => '2026-06-30', 'current_stage' => 'SPT',
        ]);
        $this->actingAs($this->lead)->get(route('working-papers.create'))->assertForbidden();
        $bareSync = WorkingPaperController::syncInfo($bare->load('spt.anggotaTim', 'procedures'));
        $this->assertSame([null, []], [$bareSync['spt'], $bareSync['programs']]);
        $this->assertFalse($bare->auditProgramApproved()); // belum ada Audit Program

        // Hanya engagement tempat user menjadi Anggota Tim yang dapat dipilih
        $this->assertFalse($this->actingAs($this->auditor)->get(route('working-papers.create'))->viewData('engagements')->contains('id', $bare->id));
    }

    public function test_one_kkp_number_holds_several_judul_kkp_each_on_its_own_page(): void
    {
        // Nikiyatul (Anggota Tim) membuat KKP dengan Judul KKP 1, Dirk (Penyelia) menambah Judul KKP 2
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['title' => 'Pengujian Pembayaran', 'kondisi' => 'Pembayaran ganda.', 'kriteria' => 'SOP Pembayaran.', 'rekomendasi' => 'Aktifkan kontrol.']),
        ]))->assertRedirect();
        $paper = WorkingPaper::sole(); // satu Nomor KKP
        $this->actingAs($this->penyelia)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]),
            $this->section(['title' => 'Pengujian Persediaan', 'kondisi' => 'Selisih stok.']),
        ]))->assertRedirect();

        $paper = WorkingPaper::sole();
        $this->assertSame('KKP-2026-001', $paper->wp_code);
        $this->assertSame($this->auditor->id, $paper->created_by);
        $this->assertSame($this->lead->id, $paper->ketua_tim_id);
        $this->assertSame(['Pengujian Pembayaran', 'Pengujian Persediaan'], $paper->sections->pluck('title')->all());
        $this->assertSame([$this->auditor->id, $this->penyelia->id], $paper->sections->pluck('prepared_by')->all());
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
                'data-kkp-page="2"', 'Judul KKP', 'Pengujian Persediaan', 'Disiapkan oleh', 'Dirk Barus', 'Direview oleh', 'Sofyan Irawan',
                'HASIL ANALISIS', 'Uraian KONDISI', 'Selisih stok.',
            ], false);

        $this->actingAs($this->lead)->get(route('working-papers.print', $paper))->assertOk()->assertSee('Pengujian Persediaan')->assertDontSee('Pengolahan DATA');
        // "Pengolahan DATA" sudah dihapus dari KKP: tidak tampil di dokumen maupun cetak
        $this->actingAs($this->lead)->get(route('working-papers.show', $paper))->assertDontSee('Pengolahan DATA');
        $this->actingAs($this->lead)->get(route('working-papers.index'))->assertSee('Nikiyatul Adawiyah, Dirk Barus');
    }

    public function test_another_team_member_adds_judul_kkp_when_editing(): void
    {
        // Nikiyatul (Anggota Tim) menulis Judul KKP 1
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [
            $this->section(['title' => 'Judul KKP 1', 'prepared_by' => $this->auditor->id]),
        ]));
        $paper = WorkingPaper::sole();
        $first = $paper->sections->first();

        // Dirk (Penyelia, bukan pembuat) membuka edit dan menambah Judul KKP 2
        $this->actingAs($this->penyelia)->get(route('working-papers.edit', $paper))
            ->assertOk()->assertSee('Judul KKP 1')->assertSee('Tambah KKP');
        // KKP 1 milik Nikiyatul: perubahan dari Dirk diabaikan, KKP 2 miliknya tersimpan
        $this->actingAs($this->penyelia)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $first->id, 'title' => 'Diganti orang lain', 'prepared_by' => $this->penyelia->id, 'kondisi' => 'Diubah.']),
            $this->section(['title' => 'Judul KKP 2', 'prepared_by' => $this->auditor->id, 'kondisi' => 'Selisih stok.']),
        ]))->assertRedirect(route('working-papers.show', $paper));

        $sections = $paper->fresh()->sections;
        $this->assertCount(2, $sections);
        $this->assertSame($first->id, $sections[0]->id);
        $this->assertSame('Judul KKP 1', $sections[0]->title);
        $this->assertNull($sections[0]->kondisi);
        $this->assertSame($this->auditor->id, $sections[0]->prepared_by);
        $this->assertSame($this->penyelia->id, $sections[1]->prepared_by); // penyusun = yang mengisi & menyimpan
        $this->assertSame($this->auditor->id, $paper->fresh()->created_by); // pembuat KKP tetap

        // Form Dirk: KKP 1 terkunci (isi tersimpan), KKP 2 miliknya dapat diubah
        $form = $this->actingAs($this->penyelia)->get(route('working-papers.edit', $paper))->assertOk()->assertSee('Nikiyatul Adawiyah');
        $this->assertSame([true, false], collect($form->viewData('paper')->sections)->map(fn ($s) => ! $s->canEdit($this->penyelia))->all());

        // Dirk tidak dapat menghapus KKP 1 (dibuang dari form → tetap ada); Ketua Tim pun tidak dapat mengubahnya
        $this->actingAs($this->penyelia)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $sections[1]->id, 'title' => 'Judul KKP 2 revisi']),
        ]));
        $this->actingAs($this->lead)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $first->id, 'title' => 'Diganti Ketua Tim']),
            $this->section(['id' => $sections[1]->id, 'title' => 'Diganti Ketua Tim']),
            $this->section(['title' => 'Judul KKP 3']),
        ]));
        $paper->refresh();
        $this->assertSame(['Judul KKP 1', 'Judul KKP 2 revisi', 'Judul KKP 3'], $paper->sections->pluck('title')->all());
        $this->assertSame([$this->auditor->id, $this->penyelia->id, $this->lead->id], $paper->sections->pluck('prepared_by')->all());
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

        $this->actingAs($this->auditor)->get(route('working-papers.index'))
            ->assertOk()->assertSee('Buat KKP Baru')->assertSee('Cari judul, area, penyusun...')->assertSee('Pengujian Pembayaran Vendor');

        // Bukan Anggota Tim (Ketua Tim, Penyelia, luar tim): tombol Buat KKP Baru tidak tampil
        foreach ([$this->lead, $this->penyelia, User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('working-papers.index'))->assertOk()->assertDontSee('Buat KKP Baru');
        }
    }

    public function test_only_anggota_tim_creates_kkp_after_audit_program_is_approved(): void
    {
        // Penyelia, Ketua Tim / Penanggungjawab, dan Administrator tidak membuat KKP walau tergabung di SPT
        foreach ([$this->penyelia, $this->lead, $this->admin] as $user) {
            $this->actingAs($user)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertForbidden();
            $this->actingAs($user)->post(route('working-papers.store'), $this->payload())->assertForbidden();
        }
        $this->assertSame(0, WorkingPaper::count());

        // Audit Program belum seluruhnya Reviewed: Anggota Tim pun belum dapat membuat KKP
        AuditProcedure::query()->update(['status' => 'In Review']);
        $this->actingAs($this->auditor)->get(route('working-papers.index'))->assertOk()
            ->assertDontSee('Buat KKP Baru')->assertSee('KKP dapat dibuat setelah Audit Program');
        $this->actingAs($this->auditor)->get(route('working-papers.create'))->assertForbidden();
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload())->assertSessionHasErrors('audit_engagement_id');
        // Bukan Anggota Tim: tidak ada keterangan menunggu
        $this->actingAs($this->penyelia)->get(route('working-papers.index'))->assertOk()->assertDontSee('KKP dapat dibuat setelah Audit Program');
        $this->assertSame(0, WorkingPaper::count());

        // Engagement tanpa Audit Program sama sekali juga belum
        AuditProcedure::query()->delete();
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload())->assertSessionHasErrors('audit_engagement_id');

        // Audit Program disetujui: Anggota Tim membuat KKP, Ketua Tim menjadi reviewer
        $this->approveAuditProgram($this->engagement);
        $this->actingAs($this->auditor)->get(route('working-papers.index'))->assertSee('Buat KKP Baru')->assertDontSee('KKP dapat dibuat setelah Audit Program');
        $this->actingAs($this->auditor)->get(route('working-papers.create', ['engagement' => $this->engagement->id]))->assertOk();
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload(['prepared_by' => $this->lead->id], [
            $this->section(['kondisi' => 'Diuji 50 sampel.']),
        ]))->assertRedirect();

        $paper = WorkingPaper::sole();
        $this->assertSame($this->auditor->id, $paper->created_by);
        $this->assertSame($this->auditor->id, $paper->prepared_by); // pembuat tidak dapat diisi manual
        $this->assertSame('Anggota Tim', $paper->creator_role);
        $this->assertSame($this->lead->id, $paper->ketua_tim_id);
        $this->assertSame($this->lead->id, $paper->reviewed_by);
        $this->assertSame('In Progress', $paper->status);

        // Tim yang bukan pembuat tetap dapat menambah bagian KKP-nya sendiri, lalu Ketua Tim mereviu
        $this->actingAs($this->penyelia)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]),
            $this->section(['title' => 'Judul KKP 2', 'kondisi' => 'Selisih stok.']),
        ]))->assertRedirect();
        $this->assertSame([$this->auditor->id, $this->penyelia->id], $paper->fresh()->sections->pluck('prepared_by')->all());
        $this->actingAs($this->auditor)->patch(route('working-papers.status', $paper), ['status' => 'In Review']);
        $this->actingAs($this->lead)->patch(route('working-papers.status', $paper), ['status' => 'Reviewed']);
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

        // Setiap Judul KKP wajib memiliki hasil analisis
        $this->actingAs($this->auditor)->patch(route('working-papers.status', $paper), ['status' => 'In Review'])
            ->assertSessionHasErrors(['status' => 'Lengkapi HASIL ANALISIS KKP 2 (minimal Uraian KONDISI) sebelum diajukan untuk reviu.']);

        $paper->sections[1]->update(['kondisi' => 'Selisih stok.']);
        $this->actingAs($this->auditor)->patch(route('working-papers.status', $paper), ['status' => 'In Review']);
        $this->assertSame('In Review', $paper->fresh()->status);

        // Hanya Ketua Tim yang mereviu: bukan Anggota, Penyelia, maupun Admin
        $this->actingAs($this->auditor)->patch(route('working-papers.status', $paper), ['status' => 'Reviewed'])->assertForbidden();
        $this->actingAs($this->penyelia)->patch(route('working-papers.status', $paper), ['status' => 'Reviewed'])->assertForbidden();
        $this->actingAs($this->admin)->patch(route('working-papers.status', $paper), ['status' => 'Reviewed'])->assertForbidden();

        $this->actingAs($this->lead)->patch(route('working-papers.status', $paper), ['status' => 'In Progress'])
            ->assertSessionHasErrors('review_note');

        $this->actingAs($this->lead)->patch(route('working-papers.status', $paper), ['status' => 'Reviewed']);
        $paper->refresh();
        $this->assertSame('Reviewed', $paper->status);
        $this->assertSame($this->lead->id, $paper->reviewed_by);
        $this->assertFalse($paper->canEdit($this->auditor));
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
        // tetapi KKP 1 hanya berubah bila disimpan penyusunnya (Nikiyatul)
        foreach ([$this->auditor, $this->penyelia, $this->lead] as $user) {
            $this->actingAs($user)->get(route('working-papers.show', $paper))->assertSee('Isi / Edit KKP');
            $this->actingAs($user)->put(route('working-papers.update', $paper), $this->payload([], [$this->section(['id' => $sectionId, 'title' => "Revisi {$user->id}"])]))
                ->assertRedirect(route('working-papers.show', $paper));
            $this->assertSame("Revisi {$this->auditor->id}", $paper->fresh()->title);
            $this->assertSame($this->auditor->id, $paper->fresh()->prepared_by);
        }
        $this->actingAs($outsider)->get(route('working-papers.edit', $paper))->assertForbidden();
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertOk()->assertSee('kkp.xlsx');

        $paper->update(['status' => 'Reviewed']);
        $this->actingAs($this->auditor)->get(route('working-papers.edit', $paper))->assertForbidden();
        $this->actingAs($this->auditor)->delete(route('working-papers.destroy', $paper))->assertForbidden();
        $this->actingAs($this->auditor)->get(route('working-papers.show', $paper))->assertDontSee('Edit KKP');

        // Admin tetap dapat mengubah KKP yang sudah direviu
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

    public function test_working_paper_becomes_finding_and_recommendation(): void
    {
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [$this->section([
            'kondisi' => 'Terdapat 3 pembayaran ganda.', 'kriteria' => 'SOP Pembayaran Vendor.', 'sebab' => 'Tidak ada kontrol.',
            'akibat' => 'Kerugian.', 'rekomendasi' => 'Aktifkan kontrol duplikasi pembayaran di ERP.',
        ])]));
        $paper = WorkingPaper::sole();

        $this->actingAs($this->admin)->get(route('findings.create', ['working_paper' => $paper->id]))
            ->assertOk()->assertSee('Terdapat 3 pembayaran ganda.')->assertSee('Aktifkan kontrol duplikasi pembayaran di ERP.');

        $this->actingAs($this->admin)->post(route('findings.store'), [
            'working_paper_id' => $paper->id, 'audit_engagement_id' => $this->engagement->id, 'classification' => 'Kerugian Perusahaan', 'pic' => 'Controller - Finance',
            'department_id' => $this->department->id, 'severity' => 'HIGH',
            'title' => $paper->title, 'kondisi' => $paper->kondisi, 'kriteria' => $paper->kriteria, 'sebab' => $paper->sebab,
            'akibat' => $paper->akibat, 'rekomendasi' => $paper->rekomendasi, 'target_selesai' => '2026-06-30',
        ]);

        $finding = Finding::sole();
        $this->assertSame($finding->id, $paper->fresh()->finding_id);
        $this->assertSame('Draft DTS', $finding->dts_stage);
        $this->assertSame('Kerugian Perusahaan', $finding->classification);
        $this->assertSame(0, Recommendation::count()); // rekomendasi dibuat setelah Persetujuan DTS
    }

    public function test_edit_dts_form_offers_every_kkp_section_as_autofill_source(): void
    {
        // KKP 1 oleh Nikiyatul, KKP 2 oleh Dirk; DTS dicatat tanpa KKP
        $this->actingAs($this->auditor)->post(route('working-papers.store'), $this->payload([], [$this->section(['kondisi' => 'Pembayaran ganda.', 'kriteria' => 'SOP Pembayaran.'])]));
        $paper = WorkingPaper::sole();
        $this->actingAs($this->penyelia)->put(route('working-papers.update', $paper), $this->payload([], [
            $this->section(['id' => $paper->sections->first()->id]),
            $this->section(['title' => 'Pengujian Persediaan', 'kondisi' => 'Selisih stok.', 'rekomendasi' => 'Stock opname berkala.']),
        ]));
        $dts = [
            'audit_engagement_id' => $this->engagement->id, 'classification' => 'Kerugian Perusahaan', 'pic' => 'Controller - Finance',
            'department_id' => $this->department->id, 'severity' => 'HIGH', 'title' => 'Temuan', 'kondisi' => 'a', 'kriteria' => 'b',
            'sebab' => 'c', 'akibat' => 'd', 'rekomendasi' => 'e',
        ];
        $this->actingAs($this->admin)->post(route('findings.store'), $dts);
        $finding = Finding::sole();

        // Form edit (Anggota Tim): tiap bagian KKP engagement menjadi pilihan sumber isi otomatis
        $response = $this->actingAs($this->auditor)->get(route('findings.edit', $finding))
            ->assertOk()->assertSee('Isi Otomatis dari KKP')->assertSee('Selisih stok.')->assertSee('Stock opname berkala.');
        $sources = $response->viewData('workingPapers')->sole()->sections;
        $this->assertSame(['Pengujian Pembayaran Vendor', 'Pengujian Persediaan'], $sources->pluck('title')->all());

        // Menyimpan dengan KKP sumber menautkan KKP ke temuan
        $this->actingAs($this->auditor)->put(route('findings.update', $finding), ['working_paper_id' => $paper->id, 'kondisi' => 'Selisih stok.'] + $dts)
            ->assertRedirect(route('findings.show', $finding));
        $this->assertSame($finding->id, $paper->fresh()->finding_id);
        $this->assertSame('Selisih stok.', $finding->fresh()->kondisi);
        $this->actingAs($this->auditor)->get(route('findings.edit', $finding))->assertOk()->assertSee('Pengujian Persediaan');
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

        // Teks bagian untuk komentar reviu = teks yang terbaca di dokumen (tanpa tag)
        $paper->load('sections', 'attachments');
        $this->assertSame('Lihat @bukti-transfer.pdf dan @tidak-ada.pdf.', $paper->sectionText("s{$section->id}.kondisi"));
        $this->assertSame("Baris satu\nBaris dua", $paper->sectionText("s{$section->id}.rekomendasi"));

        // Lampiran dihapus: mention pada isian yang disimpan ulang menjadi teks biasa
        $this->actingAs($this->auditor)->put(route('working-papers.update', $paper), $this->payload(['remove_attachments' => [$attachment->id]], [
            $this->section(['id' => $section->id, 'kondisi' => $section->kondisi]),
        ]))->assertRedirect();
        $this->assertSame('<p>Lihat @bukti-transfer.pdf dan @tidak-ada.pdf.</p><p></p>', $section->fresh()->kondisi);

        // DTS diisi dari KKP sebagai teks polos (tanpa tag HTML)
        $this->actingAs($this->admin)->get(route('findings.create', ['working_paper' => $paper->id]))->assertOk()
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
}
