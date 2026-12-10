<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\AuditProcedureComment;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditProgramTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $auditor;

    private AuditEngagement $engagement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lead = User::factory()->create(['first_name' => 'Sofyan', 'last_name' => 'Irawan']);
        $this->auditor = User::factory()->create(['first_name' => 'Nikiyatul', 'last_name' => 'Adawiyah']);
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        // Tim SPT: Ketua Tim = lead, Anggota Tim = auditor pelaksana
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-010/2026', 'perihal' => 'Finance Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => User::factory()->create()->id, 'ketua_tim_id' => $this->lead->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->auditor->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->lead->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'Audit Program',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'audit_engagement_id' => $this->engagement->id,
            'area' => 'Account Payable & Disbursement',
            'objective' => 'Memastikan pembayaran kepada vendor dilakukan sesuai prosedur.',
            'scope' => 'Pembayaran vendor periode Januari–Desember 2025.',
            'steps' => '1. Pilih sampel pembayaran.',
            'methods' => ['Substantive Testing', 'Analytical Review'],
            'sample_type' => 'Sample',
            'sample_size' => 100,
            'auditor_id' => $this->auditor->id,
            'auditor_ids' => [$this->auditor->id],
            'status' => 'Not Started',
        ];
    }

    public function test_form_syncs_spt_information_and_spt_page_links_to_audit_program(): void
    {
        $admin = $this->admin();
        $spt = $this->engagement->spt;
        $spt->update(['menimbang' => 'Bahwa perlu dilakukan pemeriksaan keuangan.', 'tanggal_mulai' => '2026-01-16', 'tanggal_selesai' => '2026-05-29']);

        // Halaman SPT: tombol ke Audit Program engagement-nya; "Buat Audit Program" hanya Ketua Tim SPT itu
        $this->actingAs($this->lead)->get(route('spt.show', $spt))->assertOk()
            ->assertSee('Audit Program (0)')->assertSee('Buat Audit Program')
            ->assertSee(route('audit-programs.create', ['spt' => $spt->id]), false);
        $this->actingAs($this->auditor)->get(route('spt.show', $spt))->assertOk()->assertSee('Audit Program (0)')->assertDontSee('Buat Audit Program');
        // Nama yang tidak ada di SPT (termasuk Administrator) tidak melihat Audit Program-nya
        $this->actingAs($admin)->get(route('spt.show', $spt))->assertOk()->assertDontSee('Audit Program (0)')->assertDontSee('Buat Audit Program');

        // Dibuka dari SPT: engagement SPT terpilih dan informasi SPT disinkronkan ke form
        $response = $this->actingAs($this->lead)->get(route('audit-programs.create', ['spt' => $spt->id]))
            ->assertOk()->assertSee('Informasi Surat Perintah Tugas');
        $this->assertSame($this->engagement->id, $response->viewData('selectedEngagement')->id);
        $sync = $response->viewData('sync')[$this->engagement->id];
        $this->assertSame(['CITILINK/JKTDZQG/ST-010/2026', 'Finance Audit', '16 Jan 2026 s.d. 29 Mei 2026', 'Bahwa perlu dilakukan pemeriksaan keuangan.'],
            [$sync['spt']['number'], $sync['spt']['subject'], $sync['spt']['period'], $sync['spt']['menimbang']]);
        $this->assertSame(['Ketua Tim' => ['Sofyan Irawan'], 'Anggota Tim' => ['Nikiyatul Adawiyah']],
            collect($sync['spt']['team'])->whereIn('role', ['Ketua Tim', 'Anggota Tim'])->pluck('names', 'role')->all());

        // Ketua Tim hanya dapat memilih engagement yang SPT-nya menetapkan dirinya (dan belum memiliki Audit Program)
        $other = AuditEngagement::create([
            'title' => 'Audit Lain', 'department_id' => $this->engagement->department_id, 'lead_auditor_id' => $this->lead->id,
            'start_date' => '2026-03-01', 'end_date' => '2026-06-30', 'current_stage' => 'SPT',
        ]);
        $this->actingAs($this->lead)->get(route('audit-programs.index'))->assertSee('Tambah Prosedur');
        $form = $this->actingAs($this->lead)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))
            ->assertOk()->assertSee('Tambah Prosedur Audit')->assertSee('AE-2026-001');
        $this->assertSame([$this->engagement->id], $form->viewData('engagements')->pluck('id')->all());

        // SPT sudah memiliki Audit Program: tombol "Buat Audit Program" hilang dan tidak dapat dibuat untuk kedua kalinya
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload())->assertRedirect();
        $existing = AuditProcedure::sole();
        $this->actingAs($this->lead)->get(route('spt.show', $spt))->assertOk()->assertSee('Audit Program (1)')->assertDontSee('Buat Audit Program');
        $this->actingAs($this->lead)->get(route('audit-programs.index'))->assertOk()->assertDontSee('Tambah Prosedur');
        $this->actingAs($this->lead)->get(route('audit-engagements.show', $this->engagement))->assertOk()->assertDontSee('+ Tambah Prosedur');
        $this->actingAs($this->lead)->get(route('audit-programs.create', ['spt' => $spt->id]))->assertForbidden();
        $this->actingAs($this->lead)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertForbidden();
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload(['area' => 'Kedua']))->assertForbidden();
        $this->assertSame(1, AuditProcedure::count());

        // Form ubah (Ketua Tim tetap dapat mengubah Audit Program-nya) memakai sinkronisasi yang sama
        $this->actingAs($this->lead)->get(route('audit-programs.edit', $existing))->assertOk()->assertSee('Informasi Surat Perintah Tugas');
        $this->actingAs($this->superAdmin())->get(route('audit-programs.edit', $existing))->assertOk()->assertSee('Informasi Surat Perintah Tugas');
    }

    private function procedure(array $overrides = []): AuditProcedure
    {
        $procedure = new AuditProcedure(collect($this->payload($overrides))->except('auditor_ids')->all() + ['method' => 'Substantive Testing, Analytical Review']);
        $procedure->setRelation('engagement', $this->engagement);
        $procedure->save();

        return $procedure->fresh();
    }

    public function test_codes_follow_engagement_year_and_sample_label(): void
    {
        $first = $this->procedure();
        $second = $this->procedure(['sample_type' => 'Population', 'sample_size' => null]);

        $this->assertSame('APR-2026-001', $first->procedure_code);
        $this->assertSame('KKP-2026-001', $first->working_paper_code);
        $this->assertSame('APR-2026-002', $second->procedure_code);
        $this->assertSame('n=100', $first->sample_label);
        $this->assertSame('Populasi', $second->sample_label);
    }

    public function test_store_validates_and_notifies_auditor(): void
    {
        // Tambah prosedur hanya oleh Ketua Tim SPT engagement (bukan Anggota Tim, bukan Administrator)
        $admin = $this->superAdmin();
        $this->actingAs($this->auditor)->post(route('audit-programs.store'), $this->payload())->assertForbidden();
        $this->actingAs($admin)->post(route('audit-programs.store'), $this->payload())->assertForbidden();
        $this->assertSame(0, AuditProcedure::count());

        // Metode & Sampel tidak lagi wajib (dihapus dari form); nilai tak dikenal tetap ditolak
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload(['methods' => ['Random']]))
            ->assertSessionHasErrors('methods.0');
        $this->actingAs($this->lead)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertOk()
            ->assertSee('Judul Audit')->assertDontSee('Area Audit')->assertDontSee('name="methods[]"', false)->assertDontSee('name="sample_type"', false);

        // Auditor Pelaksana tidak dipilih di Audit Program (anggota tim ditetapkan di menu SPT)
        $this->actingAs($this->lead)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertOk()
            ->assertDontSee('Auditor Pelaksana')->assertDontSee('name="auditor_ids[]"', false);

        Storage::fake('local');
        $response = $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload([
            // Nilai kiriman lama diabaikan: auditor mengikuti tim SPT
            'auditor_ids' => [User::factory()->create()->id],
            'result' => 'Dari 100 sampel ditemukan 3 pembayaran ganda.',
            'files' => [UploadedFile::fake()->create('ap-vendor.xlsx', 30), UploadedFile::fake()->create('invoice.pdf', 20)],
        ]));

        $procedure = AuditProcedure::first();
        $response->assertRedirect(route('audit-programs.show', $procedure));
        $this->assertSame('Not Started', $procedure->status);   // Status Awal dihapus dari form
        $this->assertSame($this->lead->id, $procedure->auditor_id); // auditor utama = Ketua Tim SPT
        $this->assertEqualsCanonicalizing([$this->auditor->id, $this->lead->id], $procedure->auditors()->pluck('users.id')->all());
        $this->assertSame(['Substantive Testing', 'Analytical Review'], $procedure->methods);
        $this->assertSame('Substantive Testing, Analytical Review', $procedure->method);
        $this->assertSame('Pembayaran vendor periode Januari–Desember 2025.', $procedure->scope);
        $this->assertSame('Dari 100 sampel ditemukan 3 pembayaran ganda.', $procedure->result);

        // Dokumen pendukung AP tersimpan di Audit Documents
        $this->assertSame(2, $procedure->documents()->count());
        $this->assertSame(['Audit Evidence'], AuditDocument::pluck('category')->unique()->values()->all());
        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))
            ->assertOk()->assertSee('RUANG LINGKUP PEMERIKSAAN')->assertSee('ap-vendor.xlsx')->assertSee('Pilih atau seret banyak file sekaligus')
            ->assertSeeInOrder(['data-ap-document', 'data-ap-side', 'Audit Engagement', 'data-ap-files', 'Dokumen / File Pendukung'], false)
            ->assertDontSee('Prosedur Pengujian')->assertDontSee('Hasil / Penyelesaian Pemeriksaan &amp; Tinjauan', false)->assertDontSee('Kriteria / Referensi');
        $this->actingAs($this->auditor)->post(route('audit-programs.documents', $procedure), ['files' => [UploadedFile::fake()->create('bukti.pdf', 10)]])
            ->assertForbidden();
        $this->actingAs($admin)->post(route('audit-programs.documents', $procedure), ['files' => [UploadedFile::fake()->create('bukti.pdf', 10)]])
            ->assertRedirect();
        $this->assertSame(3, $procedure->documents()->count());
        $this->assertNull($procedure->started_at);
        $this->assertSame(1, $this->auditor->notifications()->count());

        // Auditor kedua ikut tercatat sebagai pelaksana: boleh memulai, tidak boleh meninjau
        $this->actingAs($this->auditor)->get(route('audit-programs.index'))->assertOk();
        $this->assertStringContainsString('Sofyan Irawan', $procedure->fresh()->auditor_names);
    }

    public function test_full_workflow_with_review(): void
    {
        $pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $penyelia = User::factory()->create(['first_name' => 'Triksy', 'last_name' => 'Rishen']);
        $this->engagement->spt->update(['penanggungjawab_id' => $pj->id, 'penyelia_id' => $penyelia->id]);
        $procedure = $this->procedure();
        $status = fn (User $user, string $to, array $extra = []) => $this->actingAs($user)->patch(route('audit-programs.status', $procedure), ['status' => $to] + $extra);

        // Mulai pengerjaan: hanya Ketua Tim SPT
        $status($this->auditor, 'In Progress')->assertForbidden();
        $status($this->lead, 'In Progress');
        $this->assertSame('In Progress', $procedure->fresh()->status);

        // Diajukan ke Penyelia hanya oleh Ketua Tim (bukan auditor pelaksana / Penyelia); tidak boleh tanpa hasil pengujian
        $status($this->auditor, 'Completed', ['result' => 'x'])->assertForbidden();
        $status($penyelia, 'Completed', ['result' => 'x'])->assertForbidden();
        $status($this->lead, 'Completed')->assertSessionHasErrors('result');
        $status($this->lead, 'Completed', ['result' => 'Tidak ada pengecualian.']);
        $this->assertSame('Completed', $procedure->fresh()->status);
        $this->assertTrue($penyelia->notifications()->exists()); // diajukan ke Penyelia

        // Tahap 1 hanya oleh Penyelia: Penanggungjawab belum dapat menyetujui sebelum Penyelia memeriksa
        $status($pj, 'Reviewed')->assertSessionHasErrors('status');
        foreach ([$this->auditor, $this->lead, $pj, $this->superAdmin()] as $user) {
            $status($user, 'Penyelia Reviewed')->assertForbidden();
        }
        $html = $this->actingAs($pj)->get(route('audit-programs.show', $procedure))->assertOk()
            ->assertSee('Menunggu diperiksa (direview) oleh Penyelia Triksy Rishen')->assertDontSee('Setujui — Approved')
            // Penanggungjawab belum punya tombol submit, tetapi tetap dapat mereview lewat komentar
            ->assertSee('Persetujuan Penanggungjawab tersedia setelah Penyelia Triksy Rishen')->assertSee('tetap dapat mereview')->getContent();
        // Submitted sudah dilakukan: bolanya dicentang, giliran Penyelia
        preg_match_all('~data-step="(\w+)"~', $html, $states);
        $this->assertSame(['done', 'done', 'done', 'current', 'todo', 'todo'], $states[1]);
        // Belum di-approve: tahap tinjauan tetap "Direview oleh ..."
        $this->assertStringContainsString('Direview oleh Penyelia', $html);
        $this->assertStringContainsString('Direview oleh Penanggungjawab', $html);
        $this->assertStringNotContainsString('Approved Penyelia', $html);

        // Dikembalikan (oleh Penyelia) wajib dengan catatan
        $status($this->lead, 'In Progress', ['review_note' => 'x'])->assertForbidden();
        $status($penyelia, 'In Progress')->assertSessionHasErrors('review_note');
        $status($penyelia, 'In Progress', ['review_note' => 'Lengkapi bukti sampel 12.']);
        $this->assertSame(['In Progress', 'Lengkapi bukti sampel 12.'], [$procedure->fresh()->status, $procedure->fresh()->review_note]);

        // Diperbaiki → Direview oleh Penyelia
        $status($this->lead, 'Completed', ['result' => 'Bukti dilengkapi.']);
        $this->actingAs($penyelia)->get(route('audit-programs.show', $procedure))->assertSee('Setujui — Approved Penyelia');
        $status($penyelia, 'Penyelia Reviewed', ['review_note' => 'OK']);
        $fresh = $procedure->fresh();
        $this->assertSame(['Penyelia Reviewed', $penyelia->id, null], [$fresh->status, $fresh->penyelia_reviewed_by, $fresh->reviewed_by]);
        $this->assertFalse($this->engagement->fresh()->auditProgramCompleted()); // KKP belum dapat dibuat
        // Daftar: status langsung berganti menjadi "Approved Penyelia" setelah Penyelia submit
        $row = collect($this->actingAs($pj)->get(route('audit-programs.index'))->assertOk()->assertSee('Approved Penyelia')->viewData('rows'))->firstWhere('id', $procedure->id);
        $this->assertSame(['Penyelia Reviewed', 'Approved Penyelia'], [$row['status_key'], $row['status_label']]);

        // Tahap 2 hanya oleh Penanggungjawab
        foreach ([$penyelia, $this->lead, $this->auditor, $this->superAdmin()] as $user) {
            $status($user, 'Reviewed')->assertForbidden();
        }
        $this->actingAs($penyelia)->get(route('audit-programs.show', $procedure))->assertSee('Menunggu persetujuan Penanggungjawab Rudi Djusin');
        $html = $this->actingAs($pj)->get(route('audit-programs.show', $procedure))->assertOk()
            ->assertSee('Setujui — Approved Penanggung Jawab')
            ->assertSeeInOrder(['Not Started', 'In Progress', 'Submitted', 'Approved Penyelia', 'Disetujui Penyelia', 'Direview oleh Penanggungjawab', 'Menunggu persetujuan', 'Completed', 'AP bertanda tangan diunggah'])->getContent();
        // Penyelia sudah approve: bola "Approved Penyelia" dicentang, giliran "Direview oleh Penanggungjawab"
        preg_match_all('~data-step="(\w+)"~', $html, $states);
        $this->assertSame(['done', 'done', 'done', 'done', 'current', 'todo'], $states[1]);
        $this->assertStringNotContainsString('data-pj-waiting', $html);
        // Belum disetujui Penanggungjawab: Audit Program bertanda tangan belum dapat diunggah
        Storage::fake('local');
        $signed = fn (string $name = 'ap-ttd.pdf') => ['signed_file' => UploadedFile::fake()->create($name, 200)];
        $this->actingAs($this->lead)->post(route('audit-programs.signed.store', $procedure), $signed())->assertForbidden();

        $status($pj, 'Reviewed');
        $fresh = $procedure->fresh();
        $this->assertSame(['Reviewed', $pj->id, $penyelia->id], [$fresh->status, $fresh->reviewed_by, $fresh->penyelia_reviewed_by]);
        // Approved Penanggung Jawab: Ketua Tim tidak dapat mengedit lagi (tombol terkunci), dokumen pendukung tetap dapat diunggah
        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))->assertOk()
            ->assertDontSee(route('audit-programs.edit', $procedure))->assertSee('data-edit-locked', false)->assertSee('Pilih atau seret banyak file sekaligus');
        $this->actingAs($this->lead)->get(route('audit-programs.edit', $procedure))->assertForbidden();
        $this->actingAs($this->lead)->put(route('audit-programs.update', $procedure), $this->payload())->assertForbidden();
        $this->actingAs($this->superAdmin())->get(route('audit-programs.edit', $procedure))->assertOk();
        // Approved Penanggung Jawab belum Completed: AP bertanda tangan belum diunggah, KKP belum terbuka
        $this->assertFalse($this->engagement->fresh()->auditProgramCompleted());
        $this->assertNotSame('KKP', $this->engagement->fresh()->current_stage);
        $this->actingAs($this->auditor)->get(route('audit-programs.show', $procedure))
            ->assertSee('Approved Penyelia Triksy Rishen')->assertSee('Approved Penanggung Jawab Rudi Djusin');

        // Tahap akhir Completed: hanya Ketua Tim yang mengunggah Audit Program bertanda tangan basah
        $steps = function (User $user) use ($procedure) {
            preg_match_all('~data-step="(\w+)"~', $this->actingAs($user)->get(route('audit-programs.show', $procedure))->assertOk()->getContent(), $m);

            return $m[1];
        };
        $this->assertSame(['done', 'done', 'done', 'done', 'done', 'current'], $steps($pj));
        $this->actingAs($pj)->get(route('audit-programs.show', $procedure))->assertSee('Menunggu Ketua Tim Sofyan Irawan mengunggah')->assertDontSee('Upload Audit Program Bertanda Tangan');
        foreach ([$pj, $penyelia, $this->auditor, $this->superAdmin()] as $user) {
            $this->actingAs($user)->post(route('audit-programs.signed.store', $procedure), $signed())->assertForbidden();
        }
        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))->assertSee('Upload Audit Program Bertanda Tangan');
        $this->actingAs($this->lead)->from(route('audit-programs.show', $procedure))->post(route('audit-programs.signed.store', $procedure), $signed('ap.exe'))->assertSessionHas('error');
        $this->assertFalse($procedure->fresh()->isSigned());
        $this->actingAs($this->lead)->post(route('audit-programs.signed.store', $procedure), $signed())->assertSessionHas('status');
        $fresh = $procedure->fresh();
        $this->assertSame(['Reviewed', 'Completed', 'ap-ttd.pdf', $this->lead->id], [$fresh->status, $fresh->status_label, $fresh->signed_file_name, $fresh->signed_uploaded_by]);
        Storage::disk('local')->assertExists($fresh->signed_file_path);
        $this->assertSame(['done', 'done', 'done', 'done', 'done', 'done'], $steps($pj));
        // Audit Program Completed: engagement otomatis masuk tahap KKP dan KKP terbuka untuk Anggota Tim
        $engagement = $this->engagement->fresh();
        $this->assertTrue($engagement->auditProgramCompleted());
        $this->assertSame('KKP', $engagement->current_stage);
        $this->assertSame(['KKP', 'Otomatis', true], [last($engagement->stage_history)['stage'], last($engagement->stage_history)['by'], last($engagement->stage_history)['auto']]);
        $this->actingAs($pj)->get(route('audit-programs.show', $procedure))->assertSee('Completed — Audit Program bertanda tangan diunggah oleh Sofyan Irawan')->assertSee('Lihat File');
        $this->actingAs($pj)->get(route('audit-programs.signed', $procedure))->assertOk();
        $this->assertContains("Audit Program {$procedure->procedure_code} selesai (Completed)", $pj->notifications()->pluck('data')->pluck('title')->all());
        // Daftar: KKP di kanan Engagement, Judul Audit, Ruang Lingkup; tanpa Metode / Sampel / Tujuan
        $list = $this->actingAs($pj)->get(route('audit-programs.index'))->assertOk()
            ->assertSeeInOrder(['ID Audit Program', 'Judul Audit', 'Ruang Lingkup', 'Auditor', 'Status', 'AP Bertanda Tangan', 'Upload AP TTD'])
            ->assertDontSee('>Metode<', false)->assertDontSee('>Sampel<', false)->assertDontSee('>Tujuan<', false)->assertDontSee('Area Audit');
        $row = collect($list->viewData('rows'))->firstWhere('id', $procedure->id);
        $this->assertSame(['Completed', 'Signed', 'Pembayaran vendor periode Januari–Desember 2025.'], [$row['status_label'], $row['status_key'], $row['scope']]);
        // Kolom AP Bertanda Tangan: hanya Ketua Tim yang mendapat tombol unggah / ganti
        $this->assertSame([false, route('audit-programs.signed', $procedure), true], [$row['can_upload'], $row['signed_url'], $row['approved']]);
        $leadRow = collect($this->actingAs($this->lead)->get(route('audit-programs.index'))->viewData('rows'))->firstWhere('id', $procedure->id);
        $this->assertSame([true, route('audit-programs.signed.store', $procedure)], [$leadRow['can_upload'], $leadRow['upload_url']]);

        // Transisi tidak valid; buka kembali hanya oleh Penanggungjawab (file bertanda tangan lama ikut dihapus)
        $status($pj, 'Completed')->assertSessionHasErrors('status');
        $status($penyelia, 'In Progress', ['review_note' => 'x'])->assertForbidden();
        $status($pj, 'In Progress', ['review_note' => 'Perlu pengujian tambahan.']);
        $fresh = $procedure->fresh();
        $this->assertSame(['In Progress', null, null, null], [$fresh->status, $fresh->reviewed_by, $fresh->penyelia_reviewed_by, $fresh->signed_file_path]);
        // Dibuka kembali oleh Penanggungjawab: Ketua Tim dapat mengedit lagi
        $this->actingAs($this->lead)->get(route('audit-programs.edit', $procedure))->assertOk();
        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))->assertSee(route('audit-programs.edit', $procedure))->assertDontSee('data-edit-locked', false);

        // Hanya Ketua Tim yang mengajukan: Penanggungjawab, Penyelia (meski juga auditor pelaksana), dan auditor tidak; tombolnya juga tidak tampil
        $procedure->auditors()->syncWithoutDetaching([$penyelia->id]);
        $status($pj, 'Completed', ['result' => 'Diselesaikan PJ.'])->assertForbidden();
        $status($penyelia, 'Completed', ['result' => 'Diselesaikan Penyelia.'])->assertForbidden();
        foreach ([$pj, $penyelia, $this->auditor] as $user) {
            $this->actingAs($user)->get(route('audit-programs.show', $procedure))->assertOk()
                ->assertDontSee('Selesaikan & Ajukan untuk Ditinjau', false)->assertSee('sedang disusun oleh tim pemeriksa');
        }
        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))->assertSee('Selesaikan & Ajukan untuk Ditinjau', false);
        $status($this->lead, 'Completed', ['result' => 'Diselesaikan Ketua Tim.']);
        $this->assertSame('Completed', $procedure->fresh()->status);
    }

    public function test_document_follows_da004ap_and_supervisors_comment_on_it(): void
    {
        $pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $penyelia = User::factory()->create(['first_name' => 'Triksy', 'last_name' => 'Rishen']);
        $this->engagement->spt->update(['penanggungjawab_id' => $pj->id, 'penyelia_id' => $penyelia->id, 'tanggal_mulai' => '2026-01-16', 'tanggal_selesai' => '2026-05-29']);

        // Tiap butir III–V: checklist Pelaksana, Waktu (teks bebas), Keterangan; I & II hanya Keterangan
        // (Pelaksana & Waktu yang tetap terkirim untuk I & II dibuang)
        $rows = [
            'tujuan' => ['pelaksana' => ['Ketua Tim'], 'waktu' => '2 hari', 'keterangan' => 'Minggu pertama'],
            'pendahuluan' => ['items' => [
                ['text' => 'Pelajari SOP pembayaran vendor.', 'pelaksana' => ['Penyelia', 'Ketua Tim'], 'waktu' => 'Feb week 2'],
            ]],
            'lanjutan' => ['items' => [
                ['text' => 'Pemeriksaan informasi dan data', 'pelaksana' => ['Anggota Tim', 'Ketua Tim'], 'waktu' => 'Feb week 3 - Mar week 4', 'keterangan' => 'Data PNR'],
                ['text' => '   ', 'pelaksana' => ['Penyelia']], // butir kosong dibuang
                ['text' => 'Wawancara dengan pengguna', 'pelaksana' => ['Bukan Peran?'], 'waktu' => 'Mar week 1'],
            ]],
            'penyelesaian' => ['items' => [
                0 => ['pelaksana' => ['Ketua Tim'], 'waktu' => 'Apr week 1'],
                6 => ['pelaksana' => ['Penanggung Jawab'], 'waktu' => 'Apr week 2'],
            ]],
        ];
        $this->actingAs($this->lead)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertOk()
            ->assertSee('data-ap-rows', false)->assertSee('Tambah Butir')->assertSee('Contoh: Feb week 3 atau Feb week 3 - Mar week 4')
            ->assertDontSee('name="program_rows[tujuan][pelaksana][]"', false)->assertDontSee('name="program_rows[tujuan][waktu]"', false)
            ->assertDontSee('name="program_rows[ruang_lingkup][pelaksana][]"', false)->assertSee('name="program_rows[tujuan][keterangan]"', false)
            ->assertSee('name="program_rows[penyelesaian][items][6][pelaksana][]" value="Anggota Tim"', false);

        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload(['audit_period' => 'Januari s.d. Desember 2025', 'program_rows' => $rows]))->assertRedirect();
        $procedure = AuditProcedure::sole();
        $this->assertSame(['Januari s.d. Desember 2025', null, [], 'Minggu pertama'],
            [$procedure->audit_period, $procedure->row('tujuan', 'waktu'), $procedure->rowExecutors('tujuan'), $procedure->row('tujuan', 'keterangan')]);
        // Kolom teks lama mengikuti butir
        $this->assertSame(['1. Pelajari SOP pembayaran vendor.', "1. Pemeriksaan informasi dan data\n2. Wawancara dengan pengguna"], [$procedure->preliminary_steps, $procedure->steps]);
        $this->assertSame(
            [['Pemeriksaan informasi dan data', ['Anggota Tim', 'Ketua Tim'], 'Feb week 3 - Mar week 4'], ['Wawancara dengan pengguna', ['Bukan Peran?'], 'Mar week 1']],
            array_map(fn ($item) => [$item['text'], $item['pelaksana'], $item['waktu']], $procedure->stepItems('lanjutan'))
        );
        $this->assertSame([['Ketua Tim'], [], ['Penanggung Jawab']], [$procedure->completionItems()[0]['pelaksana'], $procedure->completionItems()[1]['pelaksana'], $procedure->completionItems()[6]['pelaksana']]);
        // Form ubah memuat butir tersimpan
        $form = $this->actingAs($this->lead)->get(route('audit-programs.edit', $procedure))->assertOk()->assertSee('Wawancara dengan pengguna')->assertSee('value="Apr week 2"', false);

        // Dokumen DA-004AP pada pratinjau & halaman cetak: Pelaksana & Waktu per butir
        foreach (['audit-programs.show', 'audit-programs.print'] as $route) {
            $this->actingAs($penyelia)->get(route($route, $procedure))->assertOk()->assertDontSee('2 hari')->assertSeeInOrder([
                'data-ap-document', 'Satuan Pengawasan Intern', 'AUDIT PROGRAM', 'FINANCE DEPARTMENT AUDIT', 'Ref. :', 'CITILINK/JKTDZQG/ST-010/2026',
                'No. KKP', $procedure->working_paper_code, 'Obyek Pemeriksaan', 'Finance', 'Sasaran Pemeriksaan', 'Periode Pemeriksaan', 'Januari s.d. Desember 2025',
                'Tanggal Pelaksanaan', '16 Januari 2026 s.d. 29 Mei 2026',
                'NO', 'URAIAN', 'PELAKSANA', 'WAKTU', 'KETERANGAN',
                // I & II: kolom Pelaksana & Waktu kosong, hanya Keterangan
                'TUJUAN PEMERIKSAAN', 'Memastikan pembayaran kepada vendor', '<td class="c"></td>', '<td class="c"></td>', 'Minggu pertama',
                'RUANG LINGKUP PEMERIKSAAN', '<td class="c"></td>', '<td class="c"></td>',
                'LANGKAH KERJA PENDAHULUAN', 'data-ap-item="pendahuluan.0"', 'Pelajari SOP pembayaran vendor.', 'Penyelia,', 'Ketua Tim', 'Feb week 2',
                'LANGKAH KERJA LANJUTAN', 'data-ap-item="lanjutan.0"', 'Pemeriksaan informasi dan data', 'Anggota Tim,', 'Ketua Tim', 'Feb week 3 - Mar week 4', 'Data PNR',
                'data-ap-item="lanjutan.1"', 'Wawancara dengan pengguna', 'Bukan Peran?', 'Mar week 1',
                'PENYELESAIAN PEMERIKSAAN', 'Daftar Temuan Sementara', 'Ketua Tim', 'Apr week 1', 'Exit Meeting', 'Executive Summary', 'Penanggung Jawab', 'Apr week 2',
                'Disiapkan Oleh:', 'Sofyan Irawan', 'Ketua Tim', 'Diperiksa Oleh:', 'Triksy Rishen', 'Penyelia', 'Disetujui Oleh:', 'Rudi Djusin', 'Penanggung Jawab',
            ], false);
        }

        // Ruang kerja review 3 panel (sama seperti KKP, DTS, Laporan): bagian I-V, tab Informasi & Dokumen, dokumen per halaman A4
        $html = $this->actingAs($penyelia)->get(route('audit-programs.show', $procedure))->assertOk()
            ->assertSee('data-rvw-chip="lanjutan"', false)->assertSee('data-rvw-pane="info"', false)->assertDontSee('data-rvw-pane="signed"', false)->getContent();
        $this->assertSame(5, substr_count($html, 'data-rvw-chip='));
        foreach (['tujuan', 'ruang_lingkup', 'pendahuluan', 'lanjutan', 'penyelesaian'] as $row) {
            $this->assertStringContainsString('data-ap-row="'.$row.'"', $html);
        }

        // Komentar pada teks dokumen: Penyelia, Penanggungjawab, Ketua Tim — bukan auditor pelaksana / luar tim
        $comment = fn (User $user, array $data = []) => $this->actingAs($user)->postJson(route('audit-programs.comments.store', $procedure), $data + [
            'body' => 'Perjelas kata "vendor".', 'section' => 'pendahuluan.0', 'quote' => 'vendor', 'start_offset' => 24, 'end_offset' => 30,
        ]);
        $comment($this->auditor)->assertForbidden();
        $comment(User::factory()->create())->assertForbidden();
        $comment($penyelia, ['section' => 'result'])->assertStatus(422);
        $comment($penyelia, ['section' => 'lanjutan.9'])->assertStatus(422); // butir tidak ada
        $thread = $comment($penyelia)->assertCreated()->json('focus');
        $comment($pj, ['body' => 'Tambahkan periode.', 'section' => 'objective', 'quote' => 'Memastikan', 'start_offset' => 0, 'end_offset' => 10])->assertCreated();
        $this->assertContains('Komentar tinjauan baru pada Audit Program', $this->lead->notifications()->pluck('data')->pluck('title')->all());

        $threads = $this->actingAs($this->lead)->getJson(route('audit-programs.comments.index', $procedure))->assertOk()->json('threads');
        $this->assertSame(['I. Tujuan Pemeriksaan', 'III. Langkah Kerja Pendahuluan · butir 1'], array_column($threads, 'section_label'));
        $this->assertSame(['Penanggungjawab', 'Penyelia'], array_column(array_column($threads, 'author'), 'role'));

        // Ketua Tim membalas dan memperbaiki lewat Edit → highlight mengikuti teks baru
        $this->actingAs($this->lead)->postJson(route('audit-programs.comments.store', $procedure), ['body' => 'Sudah diperbaiki.', 'parent_id' => $thread])->assertCreated();
        $this->actingAs($this->lead)->put(route('audit-programs.update', $procedure), $this->payload(['program_rows' => ['pendahuluan' => ['items' => [['text' => 'Pelajari seluruh SOP pembayaran vendor.']]]] + $rows]))->assertRedirect();
        $anchored = AuditProcedureComment::find($thread);
        $this->assertSame([32, 38], [$anchored->start_offset, $anchored->end_offset]);
        $this->actingAs($penyelia)->patchJson(route('audit-programs.comments.resolve', [$procedure, $thread]))->assertOk();
        $this->assertNotNull($anchored->fresh()->resolved_at);

        // Setelah disetujui Penanggungjawab komentar ditutup
        $procedure->update(['status' => 'Reviewed']);
        $comment($penyelia)->assertForbidden();
        $this->actingAs($penyelia)->get(route('audit-programs.show', $procedure))->assertOk()->assertSee('Perjelas kata');
    }

    public function test_outsider_cannot_change_status(): void
    {
        $procedure = $this->procedure();

        $this->actingAs(User::factory()->create())->patch(route('audit-programs.status', $procedure), ['status' => 'In Progress'])->assertForbidden();

        // Administrator tidak ada di SPT: ikut ditolak; Super Admin boleh
        $this->actingAs($this->admin())->patch(route('audit-programs.status', $procedure), ['status' => 'In Progress'])->assertForbidden();
        $this->actingAs($this->superAdmin())->patch(route('audit-programs.status', $procedure), ['status' => 'In Progress'])->assertRedirect();
    }

    public function test_only_admin_edits_and_deletes_procedure(): void
    {
        $procedure = $this->procedure();
        $admin = $this->superAdmin();

        // Ubah: Ketua Tim SPT engagement atau Administrator; hapus tetap Administrator
        $this->actingAs($this->auditor)->get(route('audit-programs.edit', $procedure))->assertForbidden();
        $this->actingAs($this->auditor)->put(route('audit-programs.update', $procedure), $this->payload(['area' => 'Diubah']))->assertForbidden();
        $this->actingAs($this->auditor)->get(route('audit-programs.show', $procedure))->assertDontSee(route('audit-programs.edit', $procedure));
        $this->actingAs($this->lead)->delete(route('audit-programs.destroy', $procedure))->assertForbidden();
        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))->assertSee(route('audit-programs.edit', $procedure))->assertDontSee('Hapus prosedur');
        $this->actingAs($this->lead)->get(route('audit-programs.edit', $procedure))->assertOk();
        $this->actingAs($this->lead)->put(route('audit-programs.update', $procedure), $this->payload(['area' => 'Diubah Ketua Tim']))->assertRedirect(route('audit-programs.show', $procedure));
        $this->assertSame('Diubah Ketua Tim', $procedure->fresh()->area);

        $this->actingAs($admin)->get(route('audit-programs.edit', $procedure))
            ->assertOk()->assertSee('Edit Prosedur Audit — APR-2026-001')->assertSee('Simpan Perubahan');
        $this->actingAs($admin)->put(route('audit-programs.update', $procedure), $this->payload([
            'area' => 'Treasury', 'methods' => ['Compliance Testing'], 'sample_type' => 'Population', 'auditor_ids' => [$this->lead->id],
        ]))->assertRedirect(route('audit-programs.show', $procedure));
        $procedure->refresh();
        $this->assertSame(['Treasury', ['Compliance Testing'], 'Populasi', $this->lead->id, 'APR-2026-001', 'Not Started'],
            [$procedure->area, $procedure->methods, $procedure->sample_label, $procedure->auditor_id, $procedure->procedure_code, $procedure->status]);

        // Prosedur yang sudah memiliki kertas kerja tidak dapat dihapus
        $paper = WorkingPaper::create([
            'wp_code' => 'KKP-2026-001', 'audit_engagement_id' => $this->engagement->id, 'audit_procedure_id' => $procedure->id, 'title' => 'KKP',
            'area' => 'Treasury', 'prepared_date' => '2026-02-01', 'prepared_by' => $this->auditor->id, 'status' => 'In Progress',
        ]);
        $this->actingAs($admin)->delete(route('audit-programs.destroy', $procedure))->assertSessionHas('error');
        $this->assertModelExists($procedure);

        $paper->delete();
        $this->actingAs($admin)->delete(route('audit-programs.destroy', $procedure))->assertRedirect(route('audit-programs.index'));
        $this->assertModelMissing($procedure);
    }

    public function test_index_kpis_and_pages(): void
    {
        $this->procedure();
        $this->procedure(['status' => 'In Progress']);
        AuditProcedure::create(['audit_engagement_id' => $this->engagement->id, 'area' => 'Budget', 'objective' => 'x', 'method' => 'Compliance Testing', 'sample_type' => 'Sample', 'sample_size' => 6, 'auditor_id' => $this->auditor->id, 'status' => 'Reviewed', 'procedure_code' => 'APR-2026-003', 'working_paper_code' => 'KKP-2026-003']);
        $user = $this->engagement->spt->penanggungjawab;

        $response = $this->actingAs($user)->get(route('audit-programs.index', ['engagement' => $this->engagement->id]));
        $response->assertOk()->assertSee('Penyelesaian Prosedur')->assertSee('APR-2026-001')->assertSee('KKP-2026-002');
        $this->assertSame(3, $response->viewData('total'));
        $this->assertSame(1, $response->viewData('done'));
        $this->assertSame(33, $response->viewData('completion'));

        $this->actingAs($user)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertForbidden();
        $this->actingAs($this->admin())->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertForbidden();
        // Tombol Tambah Prosedur pada daftar: hanya Ketua Tim SPT yang belum memiliki Audit Program
        $this->actingAs($this->lead)->get(route('audit-programs.index'))->assertDontSee('Tambah Prosedur');
        $this->actingAs($this->admin())->get(route('audit-programs.index'))->assertDontSee('Tambah Prosedur');

        // Engagement tanpa SPT tidak dapat dipilih
        $other = AuditEngagement::create([
            'title' => 'Audit Lain', 'department_id' => $this->engagement->department_id, 'lead_auditor_id' => $this->lead->id,
            'start_date' => '2026-03-01', 'end_date' => '2026-06-30', 'current_stage' => 'SPT',
        ]);
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload(['audit_engagement_id' => $other->id, 'auditor_ids' => [$this->lead->id]]))->assertForbidden();

        $this->actingAs($user)->get(route('audit-programs.show', AuditProcedure::first()))
            ->assertOk()->assertSee('Account Payable &amp; Disbursement', false)
            // Penanggungjawab tidak berwenang memulai, jadi tombolnya tidak tampil
            ->assertDontSee('Mulai Pengujian')->assertSee('belum dimulai oleh tim pemeriksa');
        // Mulai pengerjaan hanya oleh Ketua Tim SPT (dan Administrator); anggota / auditor pelaksana tidak
        $this->actingAs($this->auditor)->get(route('audit-programs.show', AuditProcedure::first()))->assertDontSee('Mulai Pengujian')->assertSee('Pengerjaan dimulai oleh Ketua Tim Sofyan Irawan');
        $this->actingAs($this->lead)->get(route('audit-programs.show', AuditProcedure::first()))->assertSee('Mulai Pengujian');
        $this->actingAs($this->superAdmin())->get(route('audit-programs.show', AuditProcedure::first()))->assertSee('Mulai Pengujian');

        // Urutan bawaan daftar: tahun / nomor terbaru lebih dulu
        $this->assertSame(['APR-2026-003', 'APR-2026-002', 'APR-2026-001'], collect($response->viewData('rows'))->pluck('code')->all());

        // Sinkron ke Audit Engagement
        $this->actingAs($user)->get(route('audit-engagements.show', $this->engagement))
            ->assertSee('3 prosedur · 1 selesai');
        $this->actingAs($user)->get(route('audit-engagements.index'))
            ->assertSee('1/3 prosedur selesai');

        $this->actingAs($user)->getJson(route('search', ['q' => 'APR-2026']))->assertJsonFragment(['key' => 'pka']);
    }

    public function test_ketua_tim_creates_audit_program_from_approved_spt_without_existing_engagement(): void
    {
        // SPT baru (belum punya engagement); Lidya = Ketua Tim pada SPT, role akunnya hanya "Auditor"
        Role::findOrCreate('Auditor');
        $lidya = User::factory()->create(['first_name' => 'Lidya', 'last_name' => 'Laksmi']);
        $lidya->assignRole('Auditor');
        $anggota = User::factory()->create(['first_name' => 'Wulan', 'last_name' => 'Falentina']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-001/2026', 'perihal' => 'Evaluasi Pemberian Konsesi', 'tanggal_surat' => '2026-10-09',
            'tanggal_mulai' => '2026-10-09', 'tanggal_selesai' => '2027-02-18', 'lokasi' => 'Tangerang',
            'department_id' => $this->engagement->department_id, 'penanggungjawab_id' => User::factory()->create()->id,
            'penyelia_id' => User::factory()->create()->id, 'ketua_tim_id' => $lidya->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'REVIEW',
        ]);
        $spt->anggotaTim()->attach($anggota->id);

        // Selama SPT masih REVIEW: belum ada tombol, belum dapat membuat Audit Program
        $this->assertFalse(AuditProcedure::canCreateFromSpt($spt, $lidya));
        $this->actingAs($lidya)->get(route('audit-programs.index'))->assertOk()->assertDontSee('Tambah Prosedur');
        $this->actingAs($lidya)->get(route('audit-programs.create', ['spt' => $spt->id]))->assertForbidden();
        $this->assertSame(0, AuditEngagement::where('spt_id', $spt->id)->count());

        // Setelah disetujui Penanggungjawab: tombol muncul untuk Ketua Tim SPT itu saja
        $spt->update(['status' => 'APPROVED']);
        $this->actingAs($lidya)->get(route('spt.show', $spt))->assertOk()
            ->assertSee('Buat Audit Program')->assertSee(route('audit-programs.create', ['spt' => $spt->id]), false);
        $this->actingAs($lidya)->get(route('audit-programs.index'))->assertSee('Tambah Prosedur');
        foreach ([$anggota, $this->admin()] as $other) {
            $this->actingAs($other)->get(route('spt.show', $spt))->assertOk()->assertDontSee('Buat Audit Program');
            $this->actingAs($other)->get(route('audit-programs.create', ['spt' => $spt->id]))->assertForbidden();
        }
        $this->assertSame(0, AuditEngagement::where('spt_id', $spt->id)->count());

        // Membuka form: engagement SPT dibuat otomatis dari SPT dan langsung terpilih
        $form = $this->actingAs($lidya)->get(route('audit-programs.create', ['spt' => $spt->id]))->assertOk()->assertSee('Informasi Surat Perintah Tugas');
        $engagement = AuditEngagement::where('spt_id', $spt->id)->sole();
        $this->assertSame(
            ['Evaluasi Pemberian Konsesi', $spt->department_id, $lidya->id, '2026-10-09', '2027-02-18', 'Audit Program', $lidya->id],
            [$engagement->title, $engagement->department_id, $engagement->lead_auditor_id, $engagement->start_date->toDateString(), $engagement->end_date->toDateString(), $engagement->current_stage, $engagement->created_by]
        );
        $this->assertSame($engagement->id, $form->viewData('selectedEngagement')->id);
        $this->assertSame([$engagement->id], $form->viewData('engagements')->pluck('id')->all());

        // Membuka form lagi tidak membuat engagement kedua; prosedur tersimpan pada engagement itu
        $this->actingAs($lidya)->get(route('audit-programs.create'))->assertOk();
        $this->assertSame(1, AuditEngagement::where('spt_id', $spt->id)->count());
        $this->actingAs($lidya)->post(route('audit-programs.store'), $this->payload(['audit_engagement_id' => $engagement->id, 'auditor_ids' => [$anggota->id]]))
            ->assertRedirect();
        $this->assertSame($engagement->id, AuditProcedure::sole()->audit_engagement_id);
    }

    public function test_penanggungjawab_and_penyelia_are_notified_of_every_audit_program_step(): void
    {
        $pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $penyelia = User::factory()->create(['first_name' => 'Triksy', 'last_name' => 'Rishen']);
        $this->engagement->spt->update(['penanggungjawab_id' => $pj->id, 'penyelia_id' => $penyelia->id]);
        $titles = fn (User $user) => $user->notifications()->get()->sortBy('created_at')->pluck('data.title')->values()->all();

        // Dibuat oleh Ketua Tim: Penanggungjawab & Penyelia diberi tahu; auditor pelaksana mendapat penugasan
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload())->assertRedirect();
        $procedure = AuditProcedure::sole();
        $this->assertSame(['Audit Program baru disusun'], $titles($pj));
        $this->assertSame(['Audit Program baru disusun'], $titles($penyelia));
        $this->assertSame(['Prosedur audit ditugaskan kepada Anda'], $titles($this->auditor));
        $this->assertSame([], $titles($this->lead)); // pelaku aksi tidak dikirimi

        // Mulai dikerjakan → selesai & diajukan untuk ditinjau (keduanya oleh Ketua Tim)
        $this->actingAs($this->auditor)->patch(route('audit-programs.status', $procedure), ['status' => 'In Progress'])->assertForbidden();
        $this->actingAs($this->lead)->patch(route('audit-programs.status', $procedure), ['status' => 'In Progress']);
        $this->actingAs($this->lead)->patch(route('audit-programs.status', $procedure), ['status' => 'Completed', 'result' => 'Selesai diuji.']);
        $expected = ['Audit Program baru disusun', "Prosedur {$procedure->procedure_code} mulai dikerjakan", "Prosedur {$procedure->procedure_code} selesai — menunggu ditinjau Penyelia"];
        $this->assertEqualsCanonicalizing($expected, $titles($pj));
        $this->assertEqualsCanonicalizing($expected, $titles($penyelia));
        $this->assertCount(0, $titles($this->lead)); // mulai & pengajuan dilakukan Ketua Tim sendiri: pelaku tidak dikirimi
        $this->assertTrue((bool) $pj->notifications()->get()->firstWhere('data.title', "Prosedur {$procedure->procedure_code} selesai — menunggu ditinjau Penyelia")->data['important']);

        // Direview Penyelia: Penanggungjawab & Ketua Tim diberi tahu untuk persetujuan akhir
        $this->actingAs($penyelia)->patch(route('audit-programs.status', $procedure), ['status' => 'Penyelia Reviewed']);
        $waiting = "Prosedur {$procedure->procedure_code} Approved Penyelia — menunggu persetujuan Penanggung Jawab";
        $this->assertContains($waiting, $titles($pj));
        $this->assertContains($waiting, $titles($this->lead));
        $this->assertNotContains($waiting, $titles($penyelia));

        // Disetujui Penanggungjawab: Penyelia, Ketua Tim, dan auditor pelaksana diberi tahu
        $this->actingAs($pj)->patch(route('audit-programs.status', $procedure), ['status' => 'Reviewed']);
        $approved = "Prosedur {$procedure->procedure_code} Approved Penanggung Jawab";
        $this->assertContains($approved, $titles($penyelia));
        $this->assertContains($approved, $titles($this->auditor));
        $this->assertNotContains($approved, $titles($pj));
    }

    public function test_index_puts_users_audit_programs_first_and_ketua_tim_gets_buat_button(): void
    {
        $mine = $this->procedure();
        // Audit Program lain (tahun lebih baru) dari SPT tanpa user ini
        $outsiderSpt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-099/2027', 'perihal' => 'Audit Lain', 'tanggal_surat' => '2027-01-10', 'lokasi' => 'Tangerang',
            'penanggungjawab_id' => User::factory()->create()->id, 'ketua_tim_id' => User::factory()->create()->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $otherEngagement = AuditEngagement::create([
            'title' => 'Audit Lain', 'department_id' => $this->engagement->department_id, 'spt_id' => $outsiderSpt->id,
            'lead_auditor_id' => $outsiderSpt->ketua_tim_id, 'start_date' => '2027-01-16', 'end_date' => '2027-05-29', 'current_stage' => 'Audit Program',
        ]);
        $other = AuditProcedure::create(['audit_engagement_id' => $otherEngagement->id, 'area' => 'Budget', 'objective' => 'x', 'method' => 'Compliance Testing',
            'sample_type' => 'Sample', 'sample_size' => 6, 'auditor_id' => $outsiderSpt->ketua_tim_id, 'status' => 'Not Started', 'procedure_code' => 'APR-2027-001', 'working_paper_code' => 'KKP-2027-001']);

        // Ketua Tim: Audit Program SPT-nya paling atas (walau tahunnya lebih lama), dengan tombol Buat ke form isi AP
        $rows = collect($this->actingAs($this->lead)->get(route('audit-programs.index'))->assertOk()->assertSee('Audit Program Saya')->viewData('rows'));
        $this->assertSame([$mine->id], $rows->pluck('id')->all()); // SPT lain tidak tampil
        $this->assertSame([true, ['Ketua Tim'], route('audit-programs.edit', $mine), 'Siap dimulai oleh Anda'], [$rows[0]['mine'], $rows[0]['roles'], $rows[0]['fill_url'], $rows[0]['action']]);
        // Judul Audit = Perihal SPT; Sasaran Pemeriksaan hanya keterangan
        $this->assertSame(['Finance Audit', 'Account Payable & Disbursement'], [$rows[0]['title'], $rows[0]['area']]);
        $this->actingAs($this->lead)->get(route('audit-programs.show', $mine))->assertSee('Finance Audit')->assertSee('Sasaran: Account Payable &amp; Disbursement', false);
        $this->actingAs($this->lead)->get(route('audit-programs.edit', $mine))->assertOk();

        // Anggota Tim: tanpa tombol Buat; nama di luar SPT tidak melihat apa pun; Super Admin melihat semua (tahun terbaru dulu)
        $rows = collect($this->actingAs($this->auditor)->get(route('audit-programs.index'))->viewData('rows'));
        $this->assertSame([$mine->id, null], [$rows[0]['id'], $rows[0]['fill_url']]);
        $this->assertSame([], collect($this->actingAs(User::factory()->create())->get(route('audit-programs.index'))->viewData('rows'))->all());
        $this->assertSame([$other->id, $mine->id], collect($this->actingAs($this->superAdmin())->get(route('audit-programs.index'))->viewData('rows'))->pluck('id')->all());

        // Setelah Approved Penanggung Jawab tombol Buat hilang
        $mine->update(['status' => 'Reviewed']);
        $this->assertNull(collect($this->actingAs($this->lead)->get(route('audit-programs.index'))->viewData('rows'))->firstWhere('id', $mine->id)['fill_url']);
    }

    public function test_rich_text_editor_fields_are_cleaned_and_rendered_on_the_document(): void
    {
        $form = $this->actingAs($this->lead)->get(route('audit-programs.create', ['engagement' => $this->engagement->id]))->assertOk();
        $form->assertSee('data-ap-editor', false)->assertSee('vendor/tinymce/tinymce.min.js', false)->assertSee('data-ap-preview', false);

        // Editor kosong ("<p></p>") tetap dianggap belum diisi
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload(['objective' => '<p>&nbsp;</p>']))
            ->assertSessionHasErrors('objective');

        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload([
            'objective' => '<p style="margin-left: 1cm">Memastikan <strong>pembayaran</strong> sah.</p><script>alert(1)</script>',
            'scope' => '<ol><li>Vendor lokal</li><li>Vendor asing</li></ol>',
            'program_rows' => ['lanjutan' => ['items' => [['text' => '<p>Uji <em>sampel</em> pembayaran</p><table><tr><td>A</td><td>B</td></tr></table>', 'pelaksana' => ['Ketua Tim']]]]],
        ]))->assertRedirect();

        $procedure = AuditProcedure::first();
        $this->assertStringNotContainsString('<script', $procedure->objective);
        $this->assertStringContainsString('<strong>pembayaran</strong>', $procedure->objective);
        $this->assertStringContainsString('margin-left', $procedure->objective);
        // Kolom teks lama & panel review memakai teks polos
        $this->assertSame('1. Uji sampel pembayaran'."\n".'A	B', trim($procedure->steps));
        $this->assertSame('Memastikan pembayaran sah.', $procedure->sectionText('objective'));
        $this->assertSame('Uji sampel pembayaranAB', $procedure->sectionText('lanjutan.0'));

        $this->actingAs($this->lead)->get(route('audit-programs.show', $procedure))->assertOk()
            ->assertSee('class="ap-text ap-rich" data-section="objective"', false)
            ->assertSee('<strong>pembayaran</strong>', false)
            ->assertSee('<li>Vendor asing</li>', false)
            ->assertDontSee('alert(1)', false);

        // Isian KKP yang diambil dari Audit Program: rich text ikut ke KKP, tampil di form KKP sebagai teks polos
        $fields = WorkingPaper::programFields([$procedure]);
        $this->assertStringContainsString('<strong>pembayaran</strong>', $fields['tujuan']);

        // Ubah: isi lama tampil di editor, perubahan tersimpan
        $this->actingAs($this->lead)->get(route('audit-programs.edit', $procedure))->assertOk()
            ->assertSee('&lt;strong&gt;pembayaran&lt;/strong&gt;', false);
    }

    public function test_preview_renders_unsaved_form_values_as_the_da004ap_paper(): void
    {
        $payload = $this->payload([
            'area' => 'Pengadaan Barang Pratinjau',
            'objective' => '<p>Tujuan <strong>belum disimpan</strong></p>',
            'program_rows' => ['pendahuluan' => ['items' => [['text' => '<p>Pelajari SOP</p>', 'pelaksana' => ['Anggota Tim'], 'waktu' => 'Feb week 3']]]],
        ]);

        $this->actingAs($this->lead)->post(route('audit-programs.preview'), $payload)->assertOk()
            ->assertSee('data-ap-document', false)
            ->assertSee('Pengadaan Barang Pratinjau')
            ->assertSee('<strong>belum disimpan</strong>', false)
            ->assertSee('Pelajari SOP')
            ->assertSee('Feb week 3')
            ->assertSee('KKP-2026-001');
        $this->assertSame(0, AuditProcedure::count());

        // Ubah: pratinjau memakai prosedur yang ada tanpa mengubahnya
        $this->actingAs($this->lead)->post(route('audit-programs.store'), $this->payload())->assertRedirect();
        $procedure = AuditProcedure::first();
        $this->actingAs($this->lead)->post(route('audit-programs.preview'), ['procedure' => $procedure->id] + $payload)->assertOk()
            ->assertSee('Pengadaan Barang Pratinjau')->assertSee($procedure->working_paper_code);
        $this->assertSame('Account Payable & Disbursement', $procedure->fresh()->area);

        // Bukan tim SPT: ditolak
        $this->actingAs(User::factory()->create())->post(route('audit-programs.preview'), $payload)->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('audit-programs.preview'), ['procedure' => $procedure->id] + $payload)->assertForbidden();
    }
}
