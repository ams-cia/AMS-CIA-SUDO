<?php

namespace App\Http\Controllers;

use App\Models\AuditDocument;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Support\DocumentCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit Documents — repositori terpusat seluruh dokumen audit.
 */
class AuditDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $documents = DocumentCatalog::all();
        $categories = collect(AuditDocument::CATEGORIES)->map(fn ($meta, $name) => $documents->where('category', $name)->count());

        return view('documents.index', [
            'documents' => $documents,
            'categoryCounts' => $categories,
            'selectedCategory' => (string) $request->query('category', 'All'),
        ]);
    }

    public function create(Request $request): View
    {
        $previous = $request->filled('replaces')
            ? AuditDocument::whereNull('superseded_at')->find($request->query('replaces'))
            : null;

        $document = $previous
            ? $previous->replicate(['doc_code', 'file_path', 'file_name', 'file_size', 'superseded_at', 'replaces_id', 'uploaded_by'])
                ->fill(['version' => $previous->nextVersion(), 'status' => 'Draft', 'document_date' => now()])
            : new AuditDocument([
                'category' => $request->query('category', array_key_first(AuditDocument::CATEGORIES)),
                'audit_engagement_id' => $request->query('engagement'),
                'audit_plan_id' => $request->query('plan'),
                'finding_id' => $request->query('finding'),
                'recommendation_id' => $request->query('recommendation'),
                'version' => 'v1.0',
                'status' => 'Draft',
                'document_date' => now(),
            ]);

        // Prefill engagement dari temuan / rekomendasi yang dipilih
        if (! $document->audit_engagement_id && $document->finding_id) {
            $document->audit_engagement_id = Finding::find($document->finding_id)?->audit_engagement_id;
        }
        if (! $document->audit_engagement_id && $document->recommendation_id) {
            $document->audit_engagement_id = Recommendation::with('finding')->find($document->recommendation_id)?->finding?->audit_engagement_id;
        }

        return view('documents.form', ['document' => $document, 'previous' => $previous] + DocumentCatalog::relatedOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateDocument($request, true);
        $previous = isset($validated['replaces_id']) ? AuditDocument::find($validated['replaces_id']) : null;
        abort_if($previous && $previous->superseded_at, 422, 'Dokumen tersebut sudah memiliki versi yang lebih baru.');

        $file = $request->file('file');
        $document = new AuditDocument(collect($validated)->except('file')->all() + [
            'uploaded_by' => $request->user()->id,
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
        ]);
        $document->doc_code = AuditDocument::nextCode((int) now()->year);
        $document->file_path = $file->storeAs('audit-documents', Str::lower($document->doc_code).'-'.Str::random(8).'.'.$file->getClientOriginalExtension(), AuditDocument::FILE_DISK);
        $document->save();

        $previous?->update(['superseded_at' => now()]);

        return redirect()->route('documents.show', $document)
            ->with('status', $previous
                ? "Versi {$document->version} berhasil diunggah menggantikan {$previous->version}."
                : "Dokumen {$document->doc_code} berhasil diunggah.");
    }

    public function show(AuditDocument $document): View
    {
        $document->load(['engagement', 'auditPlan', 'finding', 'recommendation', 'uploader', 'next']);

        // Riwayat versi (terbaru → terlama)
        $history = collect();
        $cursor = $document;
        while ($cursor->next) {
            $cursor = $cursor->next;
        }
        while ($cursor) {
            $history->push($cursor);
            $cursor = $cursor->previous;
        }

        return view('documents.show', [
            'document' => $document,
            'history' => $history,
            'canManage' => $document->canManage(request()->user()),
        ]);
    }

    public function edit(AuditDocument $document): View
    {
        abort_unless($document->canManage(request()->user()), 403, 'Hanya Administrator yang dapat mengubah dokumen.');

        return view('documents.form', ['document' => $document, 'previous' => null] + DocumentCatalog::relatedOptions());
    }

    public function update(Request $request, AuditDocument $document): RedirectResponse
    {
        abort_unless($document->canManage($request->user()), 403, 'Hanya Administrator yang dapat mengubah dokumen.');

        $document->update(collect($this->validateDocument($request, false))->except(['file', 'replaces_id'])->all());

        return redirect()->route('documents.show', $document)->with('status', "Dokumen {$document->doc_code} diperbarui.");
    }

    public function destroy(AuditDocument $document): RedirectResponse
    {
        abort_unless($document->canManage(request()->user()), 403, 'Hanya Administrator yang dapat menghapus dokumen.');

        // Versi sebelumnya kembali menjadi versi aktif
        $document->previous?->update(['superseded_at' => null]);
        $document->delete();

        return redirect()->route('documents.index')->with('status', "Dokumen {$document->doc_code} {$document->version} dihapus.");
    }

    public function download(AuditDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk(AuditDocument::FILE_DISK)->exists($document->file_path), 404);

        return Storage::disk(AuditDocument::FILE_DISK)->download($document->file_path, $document->file_name);
    }

    /** Tampilkan PDF / gambar langsung di halaman View. */
    public function preview(AuditDocument $document)
    {
        abort_unless($document->isPreviewable() && Storage::disk(AuditDocument::FILE_DISK)->exists($document->file_path), 404);

        return Storage::disk(AuditDocument::FILE_DISK)->response($document->file_path, $document->file_name, [
            'Content-Disposition' => 'inline; filename="'.addslashes($document->file_name).'"',
        ]);
    }

    private function validateDocument(Request $request, bool $creating): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(AuditDocument::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:3000'],
            'audit_engagement_id' => ['nullable', 'exists:audit_engagements,id', 'required_without:audit_plan_id'],
            'audit_plan_id' => ['nullable', 'exists:audit_plans,id'],
            'finding_id' => ['nullable', 'exists:findings,id', Rule::requiredIf($request->input('category') === 'Management Response')],
            'recommendation_id' => ['nullable', 'exists:recommendations,id', Rule::requiredIf($request->input('category') === 'Follow Up Evidence')],
            'version' => ['required', 'string', 'max:10', 'regex:/^v?\d+(\.\d+)?$/i'],
            'status' => ['required', Rule::in(AuditDocument::STATUSES)],
            'document_date' => ['required', 'date'],
            'replaces_id' => ['nullable', 'exists:audit_documents,id'],
            'file' => [$creating ? 'required' : 'nullable', 'file', 'max:20480', 'mimes:'.implode(',', AuditDocument::FILE_TYPES)],
        ], [
            'title.required' => 'Judul dokumen wajib diisi.',
            'audit_engagement_id.required_without' => 'Pilih Related Audit (engagement atau annual audit).',
            'finding_id.required' => 'Tanggapan manajemen harus ditautkan ke temuan (DTS).',
            'recommendation_id.required' => 'Bukti tindak lanjut harus ditautkan ke rekomendasi.',
            'version.regex' => 'Format versi seperti v1.0.',
            'file.required' => 'Pilih file yang akan diunggah.',
            'file.mimes' => 'Format file harus '.strtoupper(implode(', ', AuditDocument::FILE_TYPES)).'.',
            'file.max' => 'Ukuran file maksimal 20 MB.',
        ]);
    }
}
