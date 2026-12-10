<?php

namespace App\Http\Controllers;

use App\Models\AuditDocument;
use App\Models\DocumentRevision;
use App\Support\OfficeEngine;
use App\Support\OfficeFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menu Documents — membuka & mengedit file di dalam AMS: Word (.docx), Spreadsheet (.xlsx, .xls, .csv), serta
 * melihat PDF & gambar. Penyimpanan memakai kunci edit dan mencatat riwayat (DocumentRevision).
 */
class DocumentEditorController extends Controller
{
    public function open(Request $request, AuditDocument $document): View
    {
        $user = $request->user();
        AuditDocument::markOpened($user, 'doc-'.$document->id);
        $document->load(['uploader', 'editor', 'locker', 'folder']);
        $canEdit = $document->canEditContent($user);

        return view('documents.editor', [
            'document' => $document,
            'canEdit' => $canEdit,
            'canManage' => $document->canManage($user),
            'config' => [
                'kind' => $document->editor_kind,
                'extension' => $document->extension,
                'title' => $document->title,
                'canEdit' => $canEdit,
                'canRename' => $document->canManage($user),
                'revision' => $document->revision,
                'token' => Str::random(32),
                'author' => $user->name,
                'userId' => $user->id,
                'engine' => in_array($document->editor_kind, ['sheet', 'word'], true) ? OfficeEngine::url() : null,
                'urls' => [
                    'content' => route('documents.content', $document),
                    'save' => route('documents.content.store', $document),
                    'lock' => route('documents.lock', $document),
                    'unlock' => route('documents.unlock', $document),
                    'rename' => route('documents.rename', $document),
                    'revisions' => route('documents.revisions', $document),
                ],
            ],
        ]);
    }

    /** Isi file untuk editor / penampil. */
    public function content(AuditDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk(AuditDocument::FILE_DISK)->exists($document->file_path), 404, 'File tidak ditemukan di penyimpanan.');

        return Storage::disk(AuditDocument::FILE_DISK)->response($document->file_path, null, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'attachment');
    }

    /** Ambil / perpanjang kunci edit. 423 bila sedang diedit orang lain (atau tab lain milik sendiri). */
    public function lock(Request $request, AuditDocument $document): JsonResponse
    {
        abort_unless($document->canEditContent($request->user()), 403, 'Anda tidak dapat mengedit file ini.');
        $token = $this->token($request);

        return DB::transaction(function () use ($request, $document, $token) {
            $fresh = AuditDocument::lockForUpdate()->findOrFail($document->id);
            $own = (int) $fresh->lock_user_id === (int) $request->user()->id;
            // Kunci milik sendiri (tab lain / browser tertutup paksa) boleh diambil alih; milik orang lain tidak
            if ($fresh->isLocked() && $fresh->lock_token !== $token && ! ($own && $request->boolean('take'))) {
                $who = $own ? 'Anda di tab / perangkat lain' : ($fresh->locker?->name ?? 'pengguna lain');

                return response()->json(['message' => "File sedang diedit oleh {$who}.", 'own' => $own], 423);
            }
            $fresh->timestamps = false;
            $fresh->forceFill(['lock_user_id' => $request->user()->id, 'lock_token' => $token, 'locked_at' => now()])->save();

            return response()->json(['revision' => $fresh->revision]);
        });
    }

    /** Lepas kunci (dipanggil saat editor ditutup, sendBeacon). */
    public function unlock(Request $request, AuditDocument $document): JsonResponse
    {
        AuditDocument::whereKey($document->id)->where('lock_token', $this->token($request))->where('lock_user_id', $request->user()->id)
            ->toBase()->update(['lock_user_id' => null, 'lock_token' => null, 'locked_at' => null]);

        return response()->json(['ok' => true]);
    }

    /**
     * Simpan isi dari editor. Simpan pertama dalam satu sesi edit menyimpan isi sebelumnya sebagai riwayat;
     * simpan berikutnya pada sesi yang sama hanya memperbarui isi (riwayat tidak menumpuk).
     */
    public function save(Request $request, AuditDocument $document): JsonResponse
    {
        $user = $request->user();
        abort_unless($document->canEditContent($user), 403, 'Anda tidak dapat mengedit file ini.');
        $token = $this->token($request);
        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'revision' => ['required', 'integer'],
        ], ['file.required' => 'Isi file tidak terkirim (mungkin melebihi 20 MB).', 'file.max' => 'Ukuran file maksimal 20 MB.']);

        // .xls (format lama) disimpan sebagai .xlsx; aslinya tetap ada di riwayat
        $extension = $document->extension === 'xls' ? 'xlsx' : $document->extension;
        $upload = $request->file('file');
        if ($problem = OfficeFile::problem($upload->getRealPath(), $extension)) {
            return response()->json(['message' => $problem], 422);
        }

        $disk = Storage::disk(AuditDocument::FILE_DISK);
        $path = 'audit-documents/'.Str::lower($document->doc_code).'-'.Str::random(8).'.'.$extension;
        abort_unless($disk->put($path, (string) file_get_contents($upload->getRealPath())), 500, 'File tidak dapat ditulis ke penyimpanan.');

        try {
            [$fresh, $obsolete] = DB::transaction(function () use ($request, $document, $user, $token, $path, $extension, $upload) {
                $fresh = AuditDocument::lockForUpdate()->findOrFail($document->id);
                abort_if($fresh->lock_token !== $token || (int) $fresh->lock_user_id !== (int) $user->id, 423, 'Kunci edit sudah tidak berlaku (file dibuka di tempat lain). Salin perubahan Anda lalu muat ulang halaman.');
                abort_if((int) $request->input('revision') !== (int) $fresh->revision, 409, 'File sudah berubah sejak Anda membukanya. Muat ulang halaman sebelum menyimpan.');

                $obsolete = null;
                if ($fresh->saved_token === $token) {
                    $obsolete = $fresh->file_path;
                } else {
                    $this->keepCurrent($fresh);
                    $fresh->revision++;
                }
                $fresh->forceFill([
                    'file_path' => $path, 'file_size' => $upload->getSize(),
                    'file_name' => pathinfo($fresh->file_name, PATHINFO_FILENAME).'.'.$extension,
                    'edited_by' => $user->id, 'edited_at' => now(), 'saved_token' => $token, 'locked_at' => now(),
                ])->save();

                return [$fresh, $obsolete];
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        if ($obsolete) {
            $disk->delete($obsolete);
        }

        return response()->json(['message' => 'Tersimpan.', 'revision' => $fresh->revision, 'extension' => $fresh->extension, 'size' => $fresh->size_label]);
    }

    /** Daftar riwayat (panel kanan editor). */
    public function revisions(Request $request, AuditDocument $document): JsonResponse
    {
        $document->load(['revisions.saver', 'editor', 'uploader']);
        $format = fn ($date) => $date?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i');
        $canEdit = $document->canEditContent($request->user());

        return response()->json([
            'current' => [
                'revision' => $document->revision, 'by' => ($document->editor ?? $document->uploader)?->name ?? '-',
                'at' => $format($document->edited_at ?? $document->created_at), 'size' => $document->size_label,
            ],
            'items' => $document->revisions->map(fn (DocumentRevision $item) => [
                'id' => $item->id, 'revision' => $item->revision, 'by' => $item->saver?->name ?? '-', 'at' => $format($item->saved_at), 'name' => $item->file_name,
                'download' => route('documents.revisions.download', [$document, $item]),
                'restore' => $canEdit ? route('documents.revisions.restore', [$document, $item]) : null,
            ])->values(),
        ]);
    }

    public function downloadRevision(AuditDocument $document, DocumentRevision $revision): StreamedResponse
    {
        abort_unless((int) $revision->audit_document_id === (int) $document->id && Storage::disk(AuditDocument::FILE_DISK)->exists($revision->file_path), 404);
        $name = pathinfo($revision->file_name, PATHINFO_FILENAME)." (revisi {$revision->revision}).".pathinfo($revision->file_name, PATHINFO_EXTENSION);

        return Storage::disk(AuditDocument::FILE_DISK)->download($revision->file_path, $name);
    }

    /** Pulihkan sebuah revisi: isi saat ini disimpan dulu sebagai riwayat. */
    public function restoreRevision(Request $request, AuditDocument $document, DocumentRevision $revision): RedirectResponse
    {
        $user = $request->user();
        abort_unless((int) $revision->audit_document_id === (int) $document->id, 404);
        abort_unless($document->canEditContent($user), 403, 'Anda tidak dapat mengedit file ini.');
        $disk = Storage::disk(AuditDocument::FILE_DISK);
        abort_unless($disk->exists($revision->file_path), 404);

        $path = 'audit-documents/'.Str::lower($document->doc_code).'-'.Str::random(8).'.'.pathinfo($revision->file_name, PATHINFO_EXTENSION);
        $disk->copy($revision->file_path, $path);
        try {
            DB::transaction(function () use ($document, $revision, $user, $path) {
                $fresh = AuditDocument::lockForUpdate()->findOrFail($document->id);
                abort_if($fresh->lockedByOther($user), 423, 'File sedang diedit '.($fresh->locker?->name ?? 'pengguna lain').'.');
                $this->keepCurrent($fresh);
                $fresh->forceFill([
                    'file_path' => $path, 'file_name' => $revision->file_name, 'file_size' => $revision->file_size, 'revision' => $fresh->revision + 1,
                    'edited_by' => $user->id, 'edited_at' => now(), 'saved_token' => null, 'lock_user_id' => null, 'lock_token' => null, 'locked_at' => null,
                ])->save();
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }

        return redirect()->route('documents.open', $document)->with('status', "Revisi {$revision->revision} dipulihkan.");
    }

    /** Bandingkan isi dua file sejenis (Word dengan Word, spreadsheet dengan spreadsheet). */
    public function compare(Request $request): View
    {
        $ids = $request->validate(['a' => ['required', 'integer'], 'b' => ['required', 'integer', 'different:a']]);
        $left = AuditDocument::visibleTo($request->user())->findOrFail($ids['a']);
        $right = AuditDocument::visibleTo($request->user())->findOrFail($ids['b']);
        abort_unless($left->editor_kind === $right->editor_kind && in_array($left->editor_kind, ['word', 'sheet'], true), 422, 'Hanya dua file Word atau dua file spreadsheet yang dapat dibandingkan.');

        return view('documents.compare', ['left' => $left, 'right' => $right]);
    }

    /** Isi saat ini disimpan sebagai riwayat. */
    private function keepCurrent(AuditDocument $document): void
    {
        $document->revisions()->create([
            'revision' => $document->revision, 'file_path' => $document->file_path, 'file_name' => $document->file_name, 'file_size' => $document->file_size,
            'saved_by' => $document->edited_by ?? $document->uploaded_by, 'saved_at' => $document->edited_at ?? $document->created_at,
        ]);
    }

    private function token(Request $request): string
    {
        return $request->validate(['token' => ['required', 'string', 'size:32', 'alpha_num']])['token'];
    }
}
