<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Spt;
use App\Models\SptComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SptReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $approver;

    private User $penyelia;

    private User $creator;

    private User $outsider;

    private Spt $spt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->approver = User::factory()->create(['first_name' => 'Budi', 'last_name' => 'Penanggung']);
        $this->penyelia = User::factory()->create(['first_name' => 'Sari', 'last_name' => 'Penyelia', 'employee_code' => '302023']);
        $this->creator = User::factory()->create(['first_name' => 'Andi', 'last_name' => 'Pembuat']);
        $this->outsider = User::factory()->create(['first_name' => 'Tono', 'last_name' => 'Luar']);

        $this->spt = Spt::create([
            'nomor_surat' => 'SPT/REV/001',
            'perihal' => 'Audit Review',
            'tanggal_surat' => now(),
            'lokasi' => 'Tangerang',
            'penanggungjawab_id' => $this->approver->id,
            'penyelia_id' => $this->penyelia->id,
            'created_by' => $this->creator->id,
            'menimbang' => 'Bahwa perlunya dilakukan pemeriksaan operasional.',
            'mengingat' => '1. Undang-Undang BUMN.',
            'memutuskan' => '1. Melakukan pemeriksaan.',
            'status' => 'REVIEW',
        ]);
    }

    private function comment(User $user, array $data = [])
    {
        return $this->actingAs($user)->postJson(route('spt.comments.store', $this->spt), $data + [
            'body' => 'Mohon perbaiki kata "operasional".',
            'section' => 'menimbang',
            'quote' => 'operasional',
            'start_offset' => 37,
            'end_offset' => 48,
        ]);
    }

    public function test_spt_page_shows_stage_stepper(): void
    {
        // Review: Draft SPT selesai, Review sedang berjalan, Approved belum
        $html = $this->actingAs($this->penyelia)->get(route('spt.show', $this->spt))->assertOk()
            ->assertSeeInOrder(['data-spt-steps', 'Draft SPT', 'Disusun Penyelia', 'Review', 'Menunggu persetujuan', 'Approved', 'Disetujui Penanggungjawab',
                'Draft disusun Andi Pembuat', 'menunggu persetujuan Penanggungjawab Budi Penanggung'], false)
            ->getContent();
        preg_match_all('~data-step="(\w+)"~', $html, $states);
        $this->assertSame(['done', 'current', 'todo', 'todo'], $states[1]);

        // Disetujui Penanggungjawab: tercatat siapa & kapan; tahap Completed menunggu unggahan SPT bertanda tangan
        $this->travelTo('2026-10-09 16:24:00');
        $this->actingAs($this->approver)->post(route('spt.approve', $this->spt))->assertRedirect();
        $this->spt->refresh();
        $this->assertSame(['APPROVED', $this->approver->id], [$this->spt->status, $this->spt->approved_by]);
        // Engagement dibuat otomatis saat SPT disetujui, langsung di tahap Audit Program
        $engagement = AuditEngagement::where('spt_id', $this->spt->id)->sole();
        $this->assertSame(['Audit Program', 'Audit Review'], [$engagement->current_stage, $engagement->title]);

        $html = $this->actingAs($this->penyelia)->get(route('spt.show', $this->spt))->assertOk()
            ->assertSee('Disetujui oleh Budi Penanggung pada 09 Okt 2026 16:24.')
            ->getContent();
        preg_match_all('~data-step="(\w+)"~', $html, $states);
        $this->assertSame(['done', 'done', 'done', 'current'], $states[1]);
    }

    public function test_penyelia_uploads_signed_spt_to_complete_it(): void
    {
        Storage::fake('local');
        $file = fn (string $name = 'spt-ttd.pdf') => ['signed_file' => UploadedFile::fake()->create($name, 200)];

        // Belum disetujui: belum dapat diunggah
        $this->actingAs($this->penyelia)->post(route('spt.signed.store', $this->spt), $file())->assertForbidden();
        $this->actingAs($this->penyelia)->get(route('spt.index'))->assertOk()->assertSee('SPT Bertanda Tangan')->assertDontSee('Upload SPT TTD');

        $this->spt->update(['status' => 'APPROVED']);
        // Hanya Penyelia SPT (dan Administrator): Penanggungjawab, pembuat, dan luar tim tidak
        foreach ([$this->approver, $this->creator, $this->outsider] as $user) {
            $this->actingAs($user)->post(route('spt.signed.store', $this->spt), $file())->assertForbidden();
            $this->actingAs($user)->get(route('spt.index'))->assertSee('Belum diunggah')->assertDontSee('Upload SPT TTD');
        }
        $this->actingAs($this->penyelia)->get(route('spt.index'))->assertSee('Upload SPT TTD')->assertSee('<span>APPROVED</span>', false)->assertDontSee('<span>COMPLETED</span>', false);
        $this->actingAs($this->penyelia)->get(route('spt.show', $this->spt))->assertSee('Upload SPT Bertanda Tangan')->assertSee('Menunggu Penyelia Sari Penyelia mengunggah');
        $this->actingAs($this->approver)->get(route('spt.show', $this->spt))->assertDontSee('Upload SPT Bertanda Tangan');
        $this->actingAs($this->penyelia)->get(route('spt.signed', $this->spt))->assertNotFound();

        // Format salah ditolak
        $this->actingAs($this->penyelia)->from(route('spt.index'))->post(route('spt.signed.store', $this->spt), $file('spt.exe'))
            ->assertRedirect(route('spt.index'))->assertSessionHas('error');
        $this->assertFalse($this->spt->fresh()->isCompleted());

        // Penyelia mengunggah → Completed (status tersimpan tetap APPROVED agar modul lain tidak terpengaruh)
        $this->travelTo('2026-10-12 10:30:00');
        $this->actingAs($this->penyelia)->from(route('spt.index'))->post(route('spt.signed.store', $this->spt), $file())->assertRedirect(route('spt.index'))->assertSessionHas('status');
        $spt = $this->spt->fresh();
        $this->assertSame(['APPROVED', 'COMPLETED', 'spt-ttd.pdf', $this->penyelia->id], [$spt->status, $spt->display_status, $spt->signed_file_name, $spt->signed_uploaded_by]);
        Storage::disk('local')->assertExists($spt->signed_file_path);
        $this->assertContains('SPT selesai (Completed)', $this->approver->notifications()->pluck('data')->pluck('title')->all());

        $this->actingAs($this->approver)->get(route('spt.index'))->assertSee('<span>COMPLETED</span>', false)->assertSee('Lihat File')->assertSee('12 Okt 2026 10:30')->assertDontSee('Ganti file');
        $this->actingAs($this->penyelia)->get(route('spt.index'))->assertSee('Ganti file');
        $this->actingAs($this->approver)->get(route('spt.signed', $spt))->assertOk();
        $html = $this->actingAs($this->approver)->get(route('spt.show', $spt))->assertOk()
            ->assertSee('Completed — SPT bertanda tangan diunggah oleh Sari Penyelia pada 12 Okt 2026 10:30.')->getContent();
        preg_match_all('~data-step="(\w+)"~', $html, $states);
        $this->assertSame(['done', 'done', 'done', 'done'], $states[1]);

        // Ganti file: file lama dihapus
        $old = $spt->signed_file_path;
        $this->actingAs($this->penyelia)->post(route('spt.signed.store', $spt), $file('spt-ttd-revisi.pdf'));
        Storage::disk('local')->assertMissing($old);
        $this->assertSame('spt-ttd-revisi.pdf', $spt->fresh()->signed_file_name);
    }

    public function test_review_participants_can_open_draft_but_outsiders_cannot(): void
    {
        foreach ([$this->approver, $this->penyelia, $this->creator] as $user) {
            $this->actingAs($user)->get(route('spt.show', $this->spt))
                ->assertOk()
                ->assertSee('data-section="menimbang"', false)
                ->assertSee('Komentar Review');
        }

        $this->actingAs($this->outsider)->get(route('spt.show', $this->spt))->assertRedirect(route('spt.index'));
    }

    public function test_approver_can_comment_on_selected_text_and_penyelia_is_notified(): void
    {
        $this->comment($this->approver)
            ->assertCreated()
            ->assertJsonPath('threads.0.quote', 'operasional')
            ->assertJsonPath('threads.0.author.role', 'Penanggungjawab')
            ->assertJsonPath('threads.0.section_label', 'Menimbang');

        $this->assertSame(1, $this->penyelia->unreadNotifications()->count());
        $this->assertSame(0, $this->approver->notifications()->count());
    }

    public function test_outsider_cannot_comment_and_comments_close_after_approval(): void
    {
        $this->comment($this->outsider)->assertForbidden();

        $this->spt->update(['status' => 'APPROVED']);
        $this->comment($this->approver)->assertForbidden();
    }

    public function test_penyelia_reply_and_resolve_flow(): void
    {
        $threadId = $this->comment($this->approver)->json('focus');

        $this->actingAs($this->penyelia)
            ->postJson(route('spt.comments.store', $this->spt), ['body' => 'Sudah diperbaiki.', 'parent_id' => $threadId])
            ->assertCreated()
            ->assertJsonPath('threads.0.replies.0.body', 'Sudah diperbaiki.')
            ->assertJsonPath('threads.0.replies.0.author.role', 'Penyelia');

        $this->assertTrue($this->approver->notifications()->exists());

        $this->actingAs($this->approver)
            ->patchJson(route('spt.comments.resolve', [$this->spt, $threadId]))
            ->assertOk()
            ->assertJsonPath('threads.0.resolved', true);

        // Membalas thread yang selesai membukanya kembali
        $this->actingAs($this->penyelia)
            ->postJson(route('spt.comments.store', $this->spt), ['body' => 'Ada tambahan.', 'parent_id' => $threadId])
            ->assertJsonPath('threads.0.resolved', false);
    }

    public function test_admin_fixes_section_and_highlights_are_reanchored(): void
    {
        $threadId = $this->comment($this->approver)->json('focus');
        $this->comment($this->approver, ['quote' => 'pemeriksaan', 'start_offset' => 25, 'end_offset' => 36]);

        $this->actingAs($this->admin())
            ->patchJson(route('spt.section.update', $this->spt), [
                'section' => 'menimbang',
                'value' => 'Menimbang bahwa perlu dilakukan pemeriksaan kepatuhan.',
            ])
            ->assertOk()
            ->assertJsonPath('value', 'Menimbang bahwa perlu dilakukan pemeriksaan kepatuhan.');

        $this->assertSame('Menimbang bahwa perlu dilakukan pemeriksaan kepatuhan.', $this->spt->fresh()->menimbang);

        // "operasional" sudah dihapus -> komentar terlepas
        $detached = SptComment::find($threadId);
        $this->assertNull($detached->start_offset);

        // "pemeriksaan" masih ada -> posisi disesuaikan
        $moved = SptComment::where('quote', 'pemeriksaan')->first();
        $this->assertSame(32, $moved->start_offset);
        $this->assertSame(43, $moved->end_offset);
    }

    public function test_only_penyelia_and_system_admin_can_edit_sections(): void
    {
        // Penanggungjawab, pembuat, dan pihak luar hanya berkomentar; perbaikan teks draft oleh Penyelia / Administrator
        foreach ([$this->approver, $this->creator, $this->outsider] as $user) {
            $this->actingAs($user)
                ->patchJson(route('spt.section.update', $this->spt), ['section' => 'menimbang', 'value' => 'x'])
                ->assertForbidden();
        }

        // Penyelia memperbaiki satu bagian langsung pada dokumen: tercatat sebagai aktivitas edit di panel review
        $response = $this->actingAs($this->penyelia)
            ->patchJson(route('spt.section.update', $this->spt), ['section' => 'menimbang', 'value' => 'Bahwa perlu dilakukan pemeriksaan kepatuhan.'])
            ->assertOk();
        $log = collect($response->json('threads'))->firstWhere('kind', 'edit');
        $this->assertSame(['Mengubah Menimbang.', 'Sari Penyelia', 'Penyelia', false, false],
            [$log['body'], $log['author']['name'], $log['author']['role'], $log['can_resolve'], $log['can_delete']]);

        $this->actingAs($this->admin())
            ->patchJson(route('spt.section.update', $this->spt), ['section' => 'nomor_surat', 'value' => 'x'])
            ->assertUnprocessable();
    }

    public function test_penyelia_edits_spt_during_review_and_edit_is_logged_in_review_panel(): void
    {
        $department = Department::create(['name' => 'Divisi Review', 'code' => 'REVQG']);
        $member = User::factory()->create(['first_name' => 'Fenny', 'last_name' => 'Anggota']);
        $this->spt->update(['tanggal_surat' => now()->toDateString()]); // tanggal tanpa jam, seperti dari form
        $payload = [
            'nomor_surat' => $this->spt->nomor_surat, 'perihal' => $this->spt->perihal, 'tanggal_surat' => $this->spt->tanggal_surat->toDateString(),
            'lokasi' => 'Tangerang', 'department_id' => $department->id, 'ditugaskan_oleh' => 'Darsito Hendroseputro',
            'penanggungjawab_id' => $this->approver->id, 'penyelia_id' => $this->penyelia->id, 'anggota_ids' => [$member->id],
            'menimbang' => 'Bahwa perlunya dilakukan pemeriksaan kepatuhan.', 'mengingat' => $this->spt->mengingat, 'memutuskan' => $this->spt->memutuskan,
        ];
        // Komentar Penanggungjawab pada kata "pemeriksaan" (posisi 25–36 pada Menimbang)
        $this->comment($this->approver, ['section' => 'menimbang', 'quote' => 'pemeriksaan', 'start_offset' => 25, 'end_offset' => 36, 'body' => 'Pakai nama lengkap.']);

        // Tombol Edit hanya untuk Penyelia (dan Administrator); Penanggungjawab, pembuat, pihak luar tidak
        $this->actingAs($this->penyelia)->get(route('spt.show', $this->spt))->assertOk()->assertSee('Edit SPT')->assertSee(route('spt.edit', $this->spt));
        $this->actingAs($this->penyelia)->get(route('spt.index'))->assertDontSee(route('spt.edit', $this->spt))->assertDontSee('Hapus SPT'); // tombol Edit hanya di dalam halaman review
        $this->actingAs($this->approver)->get(route('spt.show', $this->spt))->assertOk()->assertDontSee('Edit SPT');
        foreach ([$this->approver, $this->creator, $this->outsider] as $user) {
            $this->actingAs($user)->get(route('spt.edit', $this->spt))->assertForbidden();
            $this->actingAs($user)->put(route('spt.update', $this->spt), $payload)->assertForbidden();
        }

        // Penyelia mengubah form: kembali ke halaman review, perubahan tersimpan
        $this->actingAs($this->penyelia)->get(route('spt.edit', $this->spt))->assertOk()->assertSee('Simpan Perubahan');
        $this->actingAs($this->penyelia)->put(route('spt.update', $this->spt), $payload)->assertRedirect(route('spt.show', $this->spt));
        $this->spt->refresh();
        $this->assertSame(['Darsito Hendroseputro', $department->id, 'Bahwa perlunya dilakukan pemeriksaan kepatuhan.'], [$this->spt->ditugaskan_oleh, $this->spt->department_id, $this->spt->menimbang]);

        // Log aktivitas edit bergabung dengan komentar di panel review: siapa, peran, dan apa yang diubah
        $threads = collect($this->actingAs($this->approver)->getJson(route('spt.comments.index', $this->spt))->assertOk()->json('threads'));
        $log = $threads->firstWhere('kind', 'edit');
        $this->assertSame('Mengubah Ditugaskan Oleh, Group Divisi, Menimbang, Anggota Tim.', $log['body']);
        $this->assertSame(['Sari Penyelia', 'Penyelia', false, false], [$log['author']['name'], $log['author']['role'], $log['can_resolve'], $log['can_delete']]);
        $this->assertSame(['comment', 'edit'], $threads->pluck('kind')->all());
        // Komentar tetap menempel pada teksnya; log tidak dapat dihapus / diselesaikan
        $this->assertSame([25, 36], [SptComment::where('quote', 'pemeriksaan')->first()->start_offset, SptComment::where('quote', 'pemeriksaan')->first()->end_offset]);
        $this->actingAs($this->approver)->get(route('spt.show', $this->spt))->assertOk()->assertSee('data-edit-log', false);
        $this->assertGreaterThan(0, $this->approver->notifications()->count()); // Penanggungjawab diberi tahu

        // Simpan tanpa perubahan: tidak ada log baru
        $this->actingAs($this->penyelia)->put(route('spt.update', $this->spt), $payload)->assertRedirect(route('spt.show', $this->spt));
        $this->assertSame(1, SptComment::where('kind', 'edit')->count());

        // Setelah disetujui, Penyelia tidak lagi dapat mengubah; Administrator tetap dapat
        $this->spt->update(['status' => 'APPROVED']);
        $this->actingAs($this->penyelia)->get(route('spt.edit', $this->spt))->assertForbidden();
        $this->actingAs($this->penyelia)->put(route('spt.update', $this->spt), $payload)->assertForbidden();
        $this->actingAs($this->penyelia)->get(route('spt.show', $this->spt))->assertOk()->assertDontSee('Edit SPT');
        $this->actingAs($this->admin())->get(route('spt.edit', $this->spt))->assertOk();
    }

    public function test_only_system_admin_edits_approved_spt_and_deletes_spt(): void
    {
        $admin = $this->admin();
        $department = Department::create(['name' => 'Divisi Review', 'code' => 'REVQG']);
        $payload = [
            'nomor_surat' => $this->spt->nomor_surat, 'perihal' => 'Audit Kepatuhan Revisi', 'tanggal_surat' => '2026-09-23',
            'tanggal_mulai' => '2026-09-23', 'tanggal_selesai' => '2026-12-31', 'lokasi' => 'Tangerang', 'department_id' => $department->id,
            'penanggungjawab_id' => $this->approver->id, 'penyelia_id' => $this->penyelia->id,
            'menimbang' => 'Menimbang baru', 'mengingat' => 'Mengingat baru', 'memutuskan' => 'Memutuskan baru',
        ];

        // Pembuat SPT / pihak lain tidak mengubah; hapus hanya Administrator (Penyelia pun tidak)
        $this->actingAs($this->creator)->get(route('spt.edit', $this->spt))->assertForbidden();
        $this->actingAs($this->creator)->put(route('spt.update', $this->spt), $payload)->assertForbidden();
        $this->actingAs($this->penyelia)->delete(route('spt.destroy', $this->spt))->assertForbidden();
        $this->actingAs($this->creator)->get(route('spt.index'))->assertDontSee(route('spt.edit', $this->spt))->assertDontSee('Buat SPT Baru');

        $this->actingAs($admin)->get(route('spt.index'))->assertDontSee(route('spt.edit', $this->spt))->assertDontSee('Buat SPT Baru');
        $this->actingAs($admin)->get(route('spt.show', $this->spt))->assertSee(route('spt.edit', $this->spt)); // Edit dari dalam halaman review
        $this->actingAs($admin)->get(route('spt.edit', $this->spt))
            ->assertOk()->assertSee('Ubah Surat Perintah Tugas (SPT)')->assertSee('Simpan Perubahan')->assertSee('name="_method" value="PUT"', false);
        $this->actingAs($admin)->put(route('spt.update', $this->spt), $payload)->assertRedirect(route('spt.index'));
        $this->assertSame(['Audit Kepatuhan Revisi', 'Menimbang baru', '2026-12-31'],
            [$this->spt->fresh()->perihal, $this->spt->fresh()->menimbang, $this->spt->fresh()->tanggal_selesai->toDateString()]);

        // SPT yang sudah dipakai temuan tidak dapat dihapus
        $finding = Finding::create(['title' => 'Temuan', 'spt_id' => $this->spt->id, 'department_id' => $department->id, 'severity' => 'HIGH']);
        $this->actingAs($admin)->delete(route('spt.destroy', $this->spt))->assertSessionHas('error');
        $this->assertNotSoftDeleted($this->spt);

        $finding->delete();
        $this->actingAs($admin)->delete(route('spt.destroy', $this->spt))->assertRedirect(route('spt.index'));
        $this->assertSoftDeleted($this->spt);
    }

    public function test_only_author_can_delete_comment(): void
    {
        $threadId = $this->comment($this->approver)->json('focus');

        $this->actingAs($this->penyelia)->deleteJson(route('spt.comments.destroy', [$this->spt, $threadId]))->assertForbidden();
        $this->actingAs($this->approver)->deleteJson(route('spt.comments.destroy', [$this->spt, $threadId]))->assertOk()->assertJsonPath('threads', []);
    }

    public function test_comment_from_another_spt_cannot_be_touched(): void
    {
        $threadId = $this->comment($this->approver)->json('focus');
        $other = $this->spt->replicate()->fill(['nomor_surat' => 'SPT/REV/002']);
        $other->save();

        $this->actingAs($this->approver)->patchJson(route('spt.comments.resolve', [$other, $threadId]))->assertNotFound();
    }

    public function test_spt_index_shows_penyelia_column(): void
    {
        $this->actingAs($this->penyelia)
            ->get(route('spt.index'))
            ->assertOk()
            ->assertSee('Penyelia')
            ->assertSee('Sari Penyelia')
            ->assertSee('NIP 302023')
            ->assertDontSee('Anggota Tim</div>', false);
    }

    public function test_spt_index_puts_the_users_spt_first_then_newest_year(): void
    {
        $base = [
            'tanggal_surat' => '2025-06-01', 'lokasi' => 'Tangerang', 'penanggungjawab_id' => $this->approver->id,
            'menimbang' => 'M', 'mengingat' => 'I', 'memutuskan' => 'U', 'status' => 'APPROVED',
        ];
        Spt::create(['nomor_surat' => 'CITILINK/X/ST-010/2024', 'perihal' => 'Audit Lama Milik Tono', 'ketua_tim_id' => $this->outsider->id] + $base);
        Spt::create(['nomor_surat' => 'CITILINK/X/ST-020/2026', 'perihal' => 'Audit Terbaru Orang Lain'] + $base);
        Spt::create(['nomor_surat' => 'CITILINK/X/ST-030/2025', 'perihal' => 'Audit Tengah Orang Lain'] + $base);

        $this->actingAs($this->outsider)->get(route('spt.index'))->assertOk()
            // SPT tempat user terlibat (Ketua Tim) paling atas, lalu tahun terbaru
            ->assertSeeInOrder(['Audit Lama Milik Tono', 'Anda: Ketua Tim', 'Audit Terbaru Orang Lain', 'Audit Tengah Orang Lain'])
            ->assertSee('data-mine="1"', false)
            ->assertSee('data-year="2026"', false)
            ->assertSee('Semua Tahun');

        // Penanggungjawab melihat SPT REVIEW yang menunggu persetujuannya
        $this->actingAs($this->approver)->get(route('spt.index'))->assertOk()
            ->assertSee('Anda: Penanggungjawab')
            ->assertSee('Menunggu persetujuan Anda');
    }

    public function test_spt_review_uses_shared_workspace_with_highlighted_steps(): void
    {
        $this->comment($this->approver, ['body' => 'Perjelas dasar pertimbangan.']);
        $html = $this->actingAs($this->approver)->get(route('spt.show', $this->spt))->assertOk()
            // Bilah atas: Kembali paling kiri, lalu Setujui; pita tahapan tepat di bawahnya, sebelum panel kiri
            ->assertSeeInOrder(['data-rvw-back', 'Setujui (Approve) SPT', 'data-spt-steps', 'spt-ball', 'data-rvw-chip'], false)
            ->assertSee('data-spt-document', false)->assertSee('data-rvw-static', false)
            ->assertSee('1 komentar perlu diperbaiki')->assertSee('Perjelas dasar pertimbangan.')
            ->getContent();

        // Satu item per bagian dokumen yang dapat dikomentari; bagian yang dikomentari menunggu perbaikan (kuning)
        preg_match_all('~class="rvw-chip is-(\w+)[^"]*"[^>]*data-rvw-chip="(\w+)"~', $html, $chips, PREG_SET_ORDER);
        $this->assertSame(array_keys(Spt::COMMENTABLE_SECTIONS), array_column($chips, 2));
        $this->assertSame('wait', collect($chips)->firstWhere(2, 'menimbang')[1]);
        $this->assertStringContainsString('aria-current="step"', $html);

        // Setelah disetujui seluruh bagian hijau, tombol cetak & SPT bertanda tangan sebagai tab setelah Completed
        $this->spt->update(['status' => 'APPROVED', 'approved_by' => $this->approver->id, 'approved_at' => now()]);
        $html = $this->actingAs($this->penyelia)->get(route('spt.show', $this->spt))->assertOk()
            ->assertSee('Cetak / Export PDF')->assertDontSee('data-rvw-tab="signed"', false)->getContent();
        preg_match_all('~class="rvw-chip is-(\w+)~', $html, $tones);
        $this->assertSame(['done', 'wait', 'done', 'done', 'done', 'done'], $tones[1]); // Menimbang masih punya komentar terbuka
    }
}
