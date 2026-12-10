<?php

namespace App\Http\Controllers;

use App\Models\AuditDocument;
use App\Models\DocumentFolder;
use App\Support\OfficeFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menu Documents — aksi file: buat, unggah cepat, ganti nama, pindah, trash, bintang, dan folder.
 * Semua user boleh membuat & mengunggah; mengubah file: pengunggahnya atau Administrator (AuditDocument::canManage).
 */
class DocumentFileController extends Controller
{
    /** Word / Spreadsheet baru: dibuat kosong lalu langsung dibuka di editor. */
    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['docx', 'xlsx'])],
            'title' => ['required', 'string', 'max:200'],
            'folder_id' => ['nullable', 'exists:document_folders,id'],
        ], ['title.required' => 'Nama file wajib diisi.']);

        $title = trim($data['title']);
        $document = AuditDocument::storeContents(OfficeFile::blank($data['type']), $data['type'], [
            'title' => $title, 'file_name' => $this->fileName($title, $data['type']),
            'folder_id' => $data['folder_id'] ?? null, 'uploaded_by' => $request->user()->id,
        ]);

        return redirect()->route('documents.open', $document);
    }

    /** Unggah cepat (satu / beberapa file) sebagai Dokumen Umum. */
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'max:20'],
            // CSV sering terdeteksi sebagai teks biasa (txt); ekstensi nama file tetap diperiksa di bawah
            'files.*' => ['file', 'max:20480', 'mimes:'.implode(',', [...AuditDocument::FILE_TYPES, 'txt'])],
            'folder_id' => ['nullable', 'exists:document_folders,id'],
        ], [
            'files.required' => 'Pilih file yang akan diunggah.',
            'files.max' => 'Maksimal 20 file sekali unggah.',
            'files.*.mimes' => 'Format file harus '.strtoupper(implode(', ', AuditDocument::FILE_TYPES)).'.',
            'files.*.max' => 'Ukuran file maksimal 20 MB.',
        ]);

        foreach ($request->file('files') as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, AuditDocument::FILE_TYPES, true)) {
                throw ValidationException::withMessages(['files' => 'Format file harus '.strtoupper(implode(', ', AuditDocument::FILE_TYPES)).'.']);
            }
        }
        foreach ($request->file('files') as $file) {
            $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
            AuditDocument::storeContents((string) file_get_contents($file->getRealPath()), strtolower($file->getClientOriginalExtension()), [
                'title' => mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 200) ?: 'Dokumen', 'file_name' => mb_substr($name, -200),
                'folder_id' => $data['folder_id'] ?? null, 'uploaded_by' => $request->user()->id,
            ]);
        }

        return response()->json(['message' => count($data['files']).' file berhasil diunggah.']);
    }

    public function rename(Request $request, AuditDocument $document): JsonResponse
    {
        $this->authorizeManage($request, $document);
        $title = trim($request->validate(['title' => ['required', 'string', 'max:200']], ['title.required' => 'Nama file wajib diisi.'])['title']);
        $document->update(['title' => $title, 'file_name' => $this->fileName($title, $document->extension)]);

        return response()->json(['message' => 'Nama file diubah.', 'title' => $title]);
    }

    public function move(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'], 'ids.*' => ['integer'],
            'folder_id' => ['nullable', 'exists:document_folders,id'],
        ]);
        $documents = $this->manageable($request, AuditDocument::whereKey($data['ids'])->get());
        AuditDocument::whereKey($documents->modelKeys())->update(['folder_id' => $data['folder_id'] ?? null]);

        return response()->json(['message' => $documents->count().' file dipindahkan.']);
    }

    public function trash(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $documents = $this->manageable($request, AuditDocument::whereKey($ids)->get());
        foreach ($documents as $document) {
            if ($document->isLocked()) {
                throw ValidationException::withMessages(['ids' => "{$document->title} sedang diedit ".($document->locker?->name ?? 'pengguna lain').'.']);
            }
        }
        DB::transaction(fn () => $documents->each(fn (AuditDocument $document) => $document->moveToTrash($request->user())));

        return response()->json(['message' => $documents->count().' file dipindahkan ke Trash.']);
    }

    public function restore(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $documents = $this->manageable($request, AuditDocument::onlyTrashed()->whereKey($ids)->get());
        DB::transaction(fn () => $documents->each(fn (AuditDocument $document) => $document->restoreFromTrash()));

        return response()->json(['message' => $documents->count().' file dikembalikan.']);
    }

    /** Hapus permanen dari Trash: hanya Administrator. */
    public function purge(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-data'), 403, 'Hanya Administrator yang dapat menghapus file secara permanen.');
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $documents = AuditDocument::onlyTrashed()->visibleTo($request->user())->whereKey($ids)->get();
        $documents->each(fn (AuditDocument $document) => $document->forceDelete());

        return response()->json(['message' => $documents->count().' file dihapus permanen.']);
    }

    public function star(Request $request): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:60', 'regex:/^[a-z]+-[A-Za-z0-9-]+$/'], 'starred' => ['required', 'boolean']]);
        DB::table('document_marks')->updateOrInsert(['user_id' => $request->user()->id, 'item_key' => $data['key']], ['starred' => $data['starred']]);

        return response()->json(['ok' => true]);
    }

    /** Dicatat saat item dibuka (tab Recent Files). */
    public function opened(Request $request): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:60', 'regex:/^[a-z]+-[A-Za-z0-9-]+$/']]);
        AuditDocument::markOpened($request->user(), $data['key']);

        return response()->json(['ok' => true]);
    }

    public function storeFolder(Request $request): JsonResponse
    {
        $data = $this->validateFolder($request, $request->input('parent_id'));
        $folder = DocumentFolder::create($data + ['created_by' => $request->user()->id]);

        return response()->json(['message' => 'Folder dibuat.', 'id' => $folder->id]);
    }

    public function updateFolder(Request $request, DocumentFolder $folder): JsonResponse
    {
        abort_unless($folder->canManage($request->user()), 403, 'Hanya pembuat folder atau Administrator yang dapat mengubah folder ini.');
        $folder->update(['name' => $this->validateFolder($request, $folder->parent_id, $folder)['name']]);

        return response()->json(['message' => 'Nama folder diubah.']);
    }

    /** Folder hanya dapat dihapus bila kosong (file di Trash dihitung sebagai isi). */
    public function destroyFolder(Request $request, DocumentFolder $folder): JsonResponse
    {
        abort_unless($folder->canManage($request->user()), 403, 'Hanya pembuat folder atau Administrator yang dapat menghapus folder ini.');
        if ($folder->children()->exists() || $folder->documents()->exists()) {
            throw ValidationException::withMessages(['folder' => 'Folder masih berisi file atau folder lain (termasuk file di Trash). Pindahkan isinya terlebih dahulu.']);
        }
        $folder->delete();

        return response()->json(['message' => 'Folder dihapus.']);
    }

    private function validateFolder(Request $request, $parentId, ?DocumentFolder $folder = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $unique = Rule::unique('document_folders', 'name')->ignore($folder)
            ->where(fn ($query) => $parentId ? $query->where('parent_id', $parentId) : $query->whereNull('parent_id'));

        return $request->validate([
            'name' => ['required', 'string', 'max:120', $unique],
            'parent_id' => ['nullable', 'exists:document_folders,id'],
        ], ['name.required' => 'Nama folder wajib diisi.', 'name.unique' => 'Folder dengan nama ini sudah ada.']);
    }

    private function authorizeManage(Request $request, AuditDocument $document): void
    {
        abort_unless($document->canManage($request->user()), 403, 'Hanya pengunggah atau Administrator yang dapat mengubah file ini.');
    }

    /** Seluruh file terpilih harus boleh diubah user; bila ada yang tidak, tidak ada yang diproses. */
    private function manageable(Request $request, Collection $documents): Collection
    {
        // Dokumen audit yang SPT-nya tidak mencantumkan user diperlakukan seperti tidak ada
        $documents = $documents->whereIn('id', AuditDocument::withTrashed()->whereKey($documents->modelKeys())->visibleTo($request->user())->pluck('id'));
        abort_if($documents->isEmpty(), 404, 'File tidak ditemukan.');
        $denied = $documents->reject(fn (AuditDocument $document) => $document->canManage($request->user()));
        abort_if($denied->isNotEmpty(), 403, 'Anda tidak dapat mengubah: '.$denied->pluck('title')->take(3)->implode(', ').'. Hanya pengunggah (selama belum Final) atau Administrator.');

        return $documents;
    }

    private function fileName(string $title, string $extension): string
    {
        $base = trim((string) preg_replace('~[\\\\/:*?"<>|\x00-\x1F]+~', '-', $title), ' .') ?: 'Dokumen';

        return $base.'.'.$extension;
    }
}
