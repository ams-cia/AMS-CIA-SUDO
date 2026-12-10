<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\DocumentFolder;
use App\Models\User;
use App\Support\OfficeFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/** Menu Documents: buat/unggah/edit file, kunci edit, riwayat revisi, folder, bintang, dan Trash. */
class DocumentWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create(['first_name' => 'Budi', 'last_name' => 'Auditor']);
        $this->other = User::factory()->create(['first_name' => 'Ani', 'last_name' => 'Auditor']);
        $this->admin = $this->admin();
    }

    private function document(string $extension = 'xlsx', array $attributes = []): AuditDocument
    {
        $contents = in_array($extension, ['docx', 'xlsx'], true) ? OfficeFile::blank($extension) : "a,b\r\n1,2\r\n";

        return AuditDocument::storeContents($contents, $extension, $attributes + ['title' => 'Kertas Kerja', 'file_name' => 'Kertas Kerja.'.$extension, 'uploaded_by' => $this->owner->id]);
    }

    private function lock(User $user, AuditDocument $document, string $token, array $extra = [])
    {
        return $this->actingAs($user)->postJson(route('documents.lock', $document), ['token' => $token] + $extra);
    }

    private function save(User $user, AuditDocument $document, string $token, ?string $contents = null, ?int $revision = null)
    {
        $file = UploadedFile::fake()->createWithContent('isi.bin', $contents ?? OfficeFile::blank($document->extension));

        return $this->actingAs($user)->post(route('documents.content.store', $document), ['token' => $token, 'revision' => $revision ?? $document->fresh()->revision, 'file' => $file], ['Accept' => 'application/json']);
    }

    public function test_every_user_can_create_word_and_spreadsheet_files(): void
    {
        foreach (['docx' => 'word', 'xlsx' => 'sheet'] as $type => $kind) {
            $response = $this->actingAs($this->owner)->post(route('documents.new'), ['type' => $type, 'title' => 'Catatan: A/B']);
            $document = AuditDocument::latest('id')->first();
            $response->assertRedirect(route('documents.open', $document));
            $this->assertSame(['Catatan: A/B', 'Catatan- A-B.'.$type, $kind, AuditDocument::GENERAL, $this->owner->id], [$document->title, $document->file_name, $document->editor_kind, $document->category, $document->uploaded_by]);
            $this->assertNull(OfficeFile::problem(Storage::disk('local')->path($document->file_path), $type));
            $this->actingAs($this->owner)->get(route('documents.open', $document))->assertOk()->assertSee('data-doc-editor', false)->assertSee('data-save', false);
        }
        $this->actingAs($this->owner)->post(route('documents.new'), ['type' => 'exe', 'title' => 'x'])->assertSessionHasErrors('type');
    }

    public function test_quick_upload_accepts_only_allowed_formats(): void
    {
        $folder = DocumentFolder::create(['name' => 'Kerja', 'created_by' => $this->owner->id]);
        $this->actingAs($this->owner)->postJson(route('documents.upload'), ['folder_id' => $folder->id, 'files' => [
            UploadedFile::fake()->createWithContent('Data.csv', "a,b\n1,2\n"), UploadedFile::fake()->create('bukti.pdf', 20, 'application/pdf'),
        ]])->assertOk()->assertJson(['message' => '2 file berhasil diunggah.']);
        $this->assertSame(['Data', 'bukti'], AuditDocument::where('folder_id', $folder->id)->orderBy('id')->pluck('title')->all());

        $this->actingAs($this->owner)->postJson(route('documents.upload'), ['files' => [UploadedFile::fake()->create('virus.exe', 5)]])->assertUnprocessable();
        // Isi gambar tetapi nama file skrip: ditolak berdasarkan ekstensi nama file
        $this->actingAs($this->owner)->postJson(route('documents.upload'), ['files' => [new UploadedFile(UploadedFile::fake()->image('x.png')->getRealPath(), 'x.php', 'image/png', null, true)]])->assertUnprocessable();
        $this->assertSame(2, AuditDocument::count());
    }

    public function test_only_owner_and_administrator_can_edit_and_final_is_read_only(): void
    {
        $document = $this->document();
        $token = Str::random(32);

        // User lain: dapat membaca & mengunduh, tidak dapat mengedit
        $this->actingAs($this->other)->get(route('documents.open', $document))->assertOk()->assertSee('pengunggah) atau Administrator');
        $this->actingAs($this->other)->get(route('documents.content', $document))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->other)->get(route('documents.download', $document))->assertOk();
        $this->lock($this->other, $document, $token)->assertForbidden();
        $this->save($this->other, $document, $token)->assertForbidden();
        $this->actingAs($this->other)->patchJson(route('documents.rename', $document), ['title' => 'Diubah'])->assertForbidden();
        $this->actingAs($this->other)->postJson(route('documents.trash'), ['ids' => [$document->id]])->assertForbidden();
        $this->actingAs($this->other)->get(route('documents.edit', $document))->assertForbidden();
        $this->actingAs($this->other)->get(route('documents.create', ['replaces' => $document->id]))->assertForbidden();

        $this->lock($this->owner, $document, $token)->assertOk();
        $this->actingAs($this->owner)->patchJson(route('documents.rename', $document), ['title' => 'KKP Kas'])->assertOk();
        $this->assertSame(['KKP Kas', 'KKP Kas.xlsx'], [$document->fresh()->title, $document->fresh()->file_name]);
        $this->actingAs($this->owner)->postJson(route('documents.unlock', $document), ['token' => $token])->assertOk();
        $this->lock($this->admin, $document, Str::random(32))->assertOk();

        // Final: pemilik tidak dapat mengubah; isi tidak dapat diedit siapa pun
        $document->update(['status' => 'Final', 'lock_token' => null]);
        $this->lock($this->owner, $document, $token)->assertForbidden();
        $this->lock($this->admin, $document, $token)->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('documents.trash'), ['ids' => [$document->id]])->assertForbidden();

        // Lampiran modul (DTS / Audit Program) dikelola dari modulnya
        $attachment = $this->document('xlsx', ['finding_section' => 'kondisi']);
        $this->lock($this->owner, $attachment, $token)->assertForbidden();
    }

    public function test_edit_lock_blocks_other_sessions_until_released_or_expired(): void
    {
        $document = $this->document();
        [$first, $second] = [Str::random(32), Str::random(32)];

        $this->lock($this->owner, $document, $first)->assertOk()->assertJson(['revision' => 1]);
        $this->lock($this->admin, $document, $second)->assertStatus(423)->assertJson(['own' => false])->assertSee('Budi Auditor');
        $this->lock($this->admin, $document, $second, ['take' => true])->assertStatus(423); // milik orang lain tidak dapat diambil alih
        $this->save($this->admin, $document, $second)->assertStatus(423);
        $this->actingAs($this->admin)->postJson(route('documents.trash'), ['ids' => [$document->id]])->assertUnprocessable();

        // Kunci milik sendiri (tab lain) dapat diambil alih; tab lama tidak dapat menyimpan lagi
        $this->lock($this->owner, $document, $second)->assertStatus(423)->assertJson(['own' => true]);
        $this->lock($this->owner, $document, $second, ['take' => true])->assertOk();
        $this->save($this->owner, $document, $first)->assertStatus(423);

        $this->travel(AuditDocument::LOCK_SECONDS + 5)->seconds();
        $this->lock($this->admin, $document, $first)->assertOk();
    }

    public function test_saving_keeps_one_revision_per_session_and_can_be_restored(): void
    {
        $document = $this->document('csv');
        $original = $document->file_path;
        $token = Str::random(32);
        $this->lock($this->owner, $document, $token)->assertOk();

        $this->save($this->owner, $document, $token, "a,b\r\n1,99\r\n")->assertOk()->assertJson(['revision' => 2]);
        $this->save($this->owner, $document, $token, "a,b\r\n1,100\r\n")->assertOk()->assertJson(['revision' => 2]);
        $document->refresh();
        $this->assertSame([1], $document->revisions->pluck('revision')->all());
        $this->assertSame("a,b\r\n1,100\r\n", Storage::disk('local')->get($document->file_path));
        $this->assertSame("a,b\r\n1,2\r\n", Storage::disk('local')->get($original));
        $this->assertCount(2, Storage::disk('local')->files('audit-documents')); // isi sekarang + revisi 1, tanpa sisa
        $this->assertSame($this->owner->id, $document->edited_by);

        // Revisi usang ditolak, file sementara tidak tertinggal
        $this->save($this->owner, $document, $token, "x\r\n", 1)->assertStatus(409);
        $this->assertCount(2, Storage::disk('local')->files('audit-documents'));

        $revision = $document->revisions->first();
        $this->actingAs($this->other)->getJson(route('documents.revisions', $document))->assertOk()->assertJsonPath('items.0.revision', 1)->assertJsonPath('items.0.restore', null);
        $this->actingAs($this->other)->get(route('documents.revisions.download', [$document, $revision]))->assertOk();
        $this->actingAs($this->other)->post(route('documents.revisions.restore', [$document, $revision]))->assertForbidden();
        $this->actingAs($this->owner)->post(route('documents.revisions.restore', [$document, $revision]))->assertRedirect(route('documents.open', $document));
        $document->refresh();
        $this->assertSame([3, "a,b\r\n1,2\r\n"], [$document->revision, Storage::disk('local')->get($document->file_path)]);

        // Revisi dokumen lain tidak dapat diakses lewat dokumen ini
        $this->actingAs($this->owner)->get(route('documents.revisions.download', [$this->document(), $revision]))->assertNotFound();
    }

    public function test_saved_contents_must_match_the_file_format(): void
    {
        $document = $this->document('xlsx');
        $token = Str::random(32);
        $this->lock($this->owner, $document, $token)->assertOk();

        $this->save($this->owner, $document, $token, 'bukan excel')->assertUnprocessable();
        $this->save($this->owner, $document, $token, OfficeFile::blank('docx'))->assertUnprocessable();

        $path = tempnam(sys_get_temp_dir(), 'ams');
        file_put_contents($path, OfficeFile::blank('xlsx'));
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/vbaProject.bin', 'makro');
        $zip->close();
        $this->save($this->owner, $document, $token, (string) file_get_contents($path))->assertUnprocessable()->assertSee('makro');
        unlink($path);

        $this->assertSame(1, $document->fresh()->revision);
        $this->save($this->owner, $document, $token)->assertOk();
    }

    public function test_trash_restore_and_permanent_delete(): void
    {
        $document = $this->document();
        $path = $document->file_path;

        $this->actingAs($this->owner)->postJson(route('documents.trash'), ['ids' => [$document->id]])->assertOk();
        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertExists($path);
        $index = $this->actingAs($this->owner)->get(route('documents.index'))->assertOk();
        $this->assertSame([$document->id], $index->viewData('trash')->pluck('id')->all());
        $this->assertTrue($index->viewData('documents')->where('id', $document->id)->isEmpty());
        $this->assertTrue($this->actingAs($this->other)->get(route('documents.index'))->viewData('trash')->isEmpty());
        $this->actingAs($this->owner)->get(route('documents.open', $document->id))->assertNotFound();

        $this->actingAs($this->other)->postJson(route('documents.restore'), ['ids' => [$document->id]])->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('documents.restore'), ['ids' => [$document->id]])->assertOk();
        $this->assertNotSoftDeleted($document);

        $this->actingAs($this->owner)->postJson(route('documents.trash'), ['ids' => [$document->id]])->assertOk();
        $this->actingAs($this->owner)->postJson(route('documents.purge'), ['ids' => [$document->id]])->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('documents.purge'), ['ids' => [$document->id]])->assertOk();
        $this->assertDatabaseMissing('audit_documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_folders_move_star_and_recent(): void
    {
        $document = $this->document();
        $this->actingAs($this->owner)->postJson(route('documents.folders.store'), ['name' => 'Audit 2026'])->assertOk();
        $folder = DocumentFolder::sole();
        $this->actingAs($this->other)->postJson(route('documents.folders.store'), ['name' => 'Audit 2026'])->assertUnprocessable();
        $this->actingAs($this->other)->patchJson(route('documents.folders.update', $folder), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->owner)->patchJson(route('documents.folders.update', $folder), ['name' => 'Audit IT 2026'])->assertOk();

        $this->actingAs($this->other)->postJson(route('documents.move'), ['ids' => [$document->id], 'folder_id' => $folder->id])->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('documents.move'), ['ids' => [$document->id], 'folder_id' => $folder->id])->assertOk();
        $this->assertSame($folder->id, $document->fresh()->folder_id);
        $this->actingAs($this->owner)->deleteJson(route('documents.folders.destroy', $folder))->assertUnprocessable(); // masih berisi file

        $this->actingAs($this->other)->postJson(route('documents.star'), ['key' => 'doc-'.$document->id, 'starred' => true])->assertOk();
        $this->actingAs($this->other)->get(route('documents.open', $document))->assertOk();
        $item = fn (User $user) => $this->actingAs($user)->get(route('documents.index'))->viewData('documents')->firstWhere('id', $document->id);
        $this->assertTrue($item($this->other)['starred']);
        $this->assertNotNull($item($this->other)['opened']);
        $this->assertFalse($item($this->owner)['starred']); // bintang & riwayat buka bersifat pribadi
        $this->assertSame([false, true], [$item($this->other)['can'], $item($this->owner)['can']]);

        $this->actingAs($this->owner)->postJson(route('documents.move'), ['ids' => [$document->id], 'folder_id' => null])->assertOk();
        $this->actingAs($this->owner)->deleteJson(route('documents.folders.destroy', $folder))->assertOk();
    }

    public function test_compare_only_accepts_two_files_of_the_same_kind(): void
    {
        [$a, $b, $word] = [$this->document('xlsx'), $this->document('csv'), $this->document('docx')];
        $this->actingAs($this->other)->get(route('documents.compare', ['a' => $a->id, 'b' => $b->id]))->assertOk()->assertSee('data-doc-compare', false);
        $this->actingAs($this->other)->get(route('documents.compare', ['a' => $a->id, 'b' => $word->id]))->assertStatus(422);
    }

    public function test_guests_cannot_access_files(): void
    {
        $document = $this->document();
        foreach (['documents.open', 'documents.content', 'documents.download', 'documents.revisions'] as $route) {
            $this->get(route($route, $document))->assertRedirect(route('login'));
        }
        $this->post(route('documents.content.store', $document))->assertRedirect(route('login'));
    }
}
