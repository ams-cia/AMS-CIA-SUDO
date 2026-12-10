<?php

namespace App\Http\Controllers;

use App\Models\BankDocument;
use App\Models\BankDocumentCategory;
use App\Models\BankDocumentVersion;
use App\Models\Spt;
use App\Support\AuditBank;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dokumen Audit Bank: upload, ganti (versi baru), ubah informasi, tetapkan versi aktif,
 * arsip/pulihkan, serta pratinjau & unduh file. Tidak ada hapus permanen.
 * Hak ubah, lihat & unduh: semua user login (AuditBank::canManageDocuments).
 */
class AuditBankDocumentController extends Controller
{
    public function store(Request $request, Spt $spt): RedirectResponse
    {
        $this->authorizeManage($request, $spt);

        $validated = $request->validate([
            'category_id' => ['required', Rule::exists('bank_document_categories', 'id')->where('is_active', true)->where('group', BankDocumentCategory::GROUP_SUPPORTING)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => $this->fileRules(),
        ], $this->messages());

        // Hanya Data Pendukung yang diunggah; dokumen audit terhubung otomatis dari menu asalnya
        $category = BankDocumentCategory::findOrFail($validated['category_id']);

        $document = BankDocument::create([
            'spt_id' => $spt->id,
            'category_id' => $category->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'created_by' => $request->user()->id,
        ]);
        $version = AuditBank::storeVersion($document, $request->file('file'), $request->user(), $validated['note'] ?? null);
        AuditBank::log('upload', $document, $spt->id, $this->logDetails($document, $version));

        return back()->with('status', "Dokumen \"{$document->title}\" ({$category->name}) berhasil diunggah.");
    }

    /** Ganti dokumen: unggah file sebagai versi baru; versi lama tetap tersimpan di riwayat. */
    public function storeVersion(Request $request, BankDocument $bankDocument): RedirectResponse
    {
        $this->authorizeManage($request, $bankDocument->spt);
        abort_if($bankDocument->isArchived(), 422, 'Dokumen yang diarsipkan tidak dapat diganti. Pulihkan terlebih dahulu.');

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'file' => $this->fileRules(),
        ], $this->messages());

        $version = AuditBank::storeVersion($bankDocument, $request->file('file'), $request->user(), $validated['note'] ?? null);
        AuditBank::log('replace', $bankDocument, $bankDocument->spt_id, $this->logDetails($bankDocument, $version));

        return back()->with('status', "\"{$bankDocument->title}\": versi {$version->label} diunggah dan menjadi versi aktif.");
    }

    public function update(Request $request, BankDocument $bankDocument): RedirectResponse
    {
        $this->authorizeManage($request, $bankDocument->spt);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
        ], $this->messages());

        $before = $bankDocument->only(['title', 'description']);
        $bankDocument->update(['title' => $validated['title'], 'description' => $validated['description'] ?? null]);
        $changed = array_keys(array_diff_assoc(array_map('strval', $bankDocument->only(['title', 'description'])), array_map('strval', $before)));

        if ($changed) {
            AuditBank::log('update_info', $bankDocument, $bankDocument->spt_id, [
                'document' => $bankDocument->title,
                'fields' => implode(', ', array_map(fn ($f) => ['title' => 'Nama dokumen', 'description' => 'Deskripsi'][$f], $changed)),
            ]);
        }

        return back()->with('status', "Informasi dokumen \"{$bankDocument->title}\" diperbarui.");
    }

    /**
     * Pindahkan dokumen Data Pendukung ke kategori Data Pendukung lain (mis. salah unggah: Dokumen Pendukung Lainnya → SOP).
     * File, versi, dan riwayat tetap; hanya kategorinya yang berubah dan tercatat di activity log.
     */
    public function move(Request $request, BankDocument $bankDocument): RedirectResponse
    {
        $this->authorizeManage($request, $bankDocument->spt);
        abort_if($bankDocument->isArchived(), 422, 'Dokumen yang diarsipkan tidak dapat dipindahkan. Pulihkan terlebih dahulu.');
        $from = $bankDocument->category;
        abort_unless($from?->group === BankDocumentCategory::GROUP_SUPPORTING, 422, 'Hanya dokumen Data Pendukung yang dapat dipindahkan.');

        $validated = $request->validate([
            'category_id' => ['required', Rule::exists('bank_document_categories', 'id')->where('is_active', true)->where('group', BankDocumentCategory::GROUP_SUPPORTING),
                Rule::notIn([$from->id])],
        ], $this->messages() + ['category_id.not_in' => 'Pilih kategori tujuan yang berbeda dari kategori saat ini.']);

        $to = BankDocumentCategory::findOrFail($validated['category_id']);
        $bankDocument->update(['category_id' => $to->id]);
        AuditBank::log('move', $bankDocument, $bankDocument->spt_id, [
            'document' => $bankDocument->title, 'field' => 'Kategori', 'from' => $from->name, 'to' => $to->name,
        ]);

        return back()->with('status', "Dokumen \"{$bankDocument->title}\" dipindahkan dari {$from->name} ke {$to->name}.");
    }

    /** Tetapkan versi aktif (mis. kembali ke versi sebelumnya). */
    public function activateVersion(Request $request, BankDocument $bankDocument, BankDocumentVersion $version): RedirectResponse
    {
        $this->authorizeManage($request, $bankDocument->spt);
        abort_unless((int) $version->bank_document_id === (int) $bankDocument->id, 404);
        abort_if($bankDocument->isArchived(), 422, 'Dokumen yang diarsipkan tidak dapat diubah.');

        $bankDocument->forceFill(['current_version_id' => $version->id])->save();
        AuditBank::log('activate_version', $bankDocument, $bankDocument->spt_id, $this->logDetails($bankDocument, $version));

        return back()->with('status', "\"{$bankDocument->title}\": versi {$version->label} ditetapkan sebagai versi aktif.");
    }

    public function archive(Request $request, BankDocument $bankDocument): RedirectResponse
    {
        $this->authorizeManage($request, $bankDocument->spt);

        $bankDocument->forceFill(['archived_at' => now(), 'archived_by' => $request->user()->id])->save();
        AuditBank::log('archive', $bankDocument, $bankDocument->spt_id, ['document' => $bankDocument->title]);

        return back()->with('status', "Dokumen \"{$bankDocument->title}\" diarsipkan. File dan riwayat versinya tetap tersimpan.");
    }

    public function restore(Request $request, BankDocument $bankDocument): RedirectResponse
    {
        $this->authorizeManage($request, $bankDocument->spt);

        $bankDocument->forceFill(['archived_at' => null, 'archived_by' => null])->save();
        AuditBank::log('restore', $bankDocument, $bankDocument->spt_id, ['document' => $bankDocument->title]);

        return back()->with('status', "Dokumen \"{$bankDocument->title}\" dipulihkan.");
    }

    /** Pratinjau (inline untuk PDF/gambar) atau unduh (?download=1). Hanya lewat aplikasi — tidak ada URL publik. */
    public function file(Request $request, BankDocumentVersion $version): StreamedResponse
    {
        $version->loadMissing('document');
        $disk = Storage::disk(BankDocumentVersion::FILE_DISK);
        abort_unless($version->document && $disk->exists($version->file_path), 404);

        $download = $request->boolean('download') || ! $version->inline_type;
        AuditBank::log($request->boolean('download') ? 'download' : 'preview', $version->document, $version->document->spt_id, $this->logDetails($version->document, $version));

        if ($download) {
            return $disk->download($version->file_path, $version->file_name, ['X-Content-Type-Options' => 'nosniff']);
        }

        return $disk->response($version->file_path, $version->file_name, [
            'Content-Type' => $version->inline_type,
            'Content-Disposition' => 'inline; filename="'.addslashes($version->file_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeManage(Request $request, ?Spt $spt): void
    {
        abort_unless($spt && $spt->status === 'APPROVED', 404);
        abort_unless(AuditBank::canManageDocuments($request->user(), $spt), 403, 'Anda tidak dapat mengelola dokumen Audit Bank.');
        abort_if((bool) $spt->bankProfile?->archived_at, 422, 'SPT ini diarsipkan. Pulihkan SPT terlebih dahulu untuk mengubah dokumen.');
    }

    private function fileRules(): array
    {
        $types = implode(',', BankDocumentVersion::FILE_TYPES);

        // mimes: isi file dikenali sebagai salah satu format; extensions: ekstensi nama file juga harus sesuai
        return ['required', 'file', 'max:'.BankDocumentVersion::MAX_KB, 'mimes:'.$types, 'extensions:'.$types];
    }

    private function messages(): array
    {
        $types = strtoupper(implode(', ', BankDocumentVersion::FILE_TYPES));

        return [
            'category_id.required' => 'Pilih kategori dokumen.',
            'category_id.exists' => 'Kategori Data Pendukung tidak valid. Dokumen audit (KKP, DTS, LHP, Exsum, MTL, BATL) terhubung otomatis dari menunya.',
            'title.required' => 'Nama dokumen wajib diisi.',
            'file.required' => 'Pilih file yang akan diunggah.',
            'file.uploaded' => 'File gagal diunggah (kemungkinan melebihi batas ukuran server).',
            'file.mimes' => "Format file harus {$types}.",
            'file.extensions' => "Format file harus {$types}.",
            'file.max' => 'Ukuran file maksimal '.(int) (BankDocumentVersion::MAX_KB / 1024).' MB.',
        ];
    }

    private function logDetails(BankDocument $document, BankDocumentVersion $version): array
    {
        return [
            'document' => $document->title,
            'version' => $version->label,
            'file' => $version->file_name,
        ];
    }
}
