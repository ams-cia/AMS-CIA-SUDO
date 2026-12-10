<?php

namespace App\Http\Controllers;

use App\Models\BankDocument;
use App\Models\BankDocumentCategory;
use App\Models\BankDocumentVersion;
use App\Models\Spt;
use App\Support\AuditAccess;
use App\Support\AuditBank;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Audit Bank — repositori dokumen audit historis per SPT: daftar SPT (dengan kelengkapan dokumen),
 * detail SPT (6 kategori dokumen audit yang terhubung otomatis dari menu asalnya + Data Pendukung
 * yang diunggah), deskripsi & arsip SPT.
 * Bank temuan (lama) kini berada di menu DTS: FindingBankController.
 */
class AuditBankController extends Controller
{
    public function index(Request $request): View
    {
        $auditCategories = AuditBank::categories(BankDocumentCategory::GROUP_AUDIT);

        $spts = AuditBank::sptQuery()
            ->with(['bankProfile', 'bankDocuments' => fn ($q) => $q->active()->whereNotNull('current_version_id')->select(['id', 'spt_id'])])
            ->orderByDesc('tanggal_surat')->orderByDesc('id')
            ->get();
        // Dokumen audit diambil dari menu asalnya (KKP, DTS, LHP, Exsum, MTL, BATL) sekaligus untuk semua SPT
        $linked = AuditBank::linkedDocuments($spts->pluck('id'));

        $rows = $spts->map(function (Spt $spt) use ($auditCategories, $linked) {
            $completeness = AuditBank::completeness($linked[$spt->id], $auditCategories);
            $archived = (bool) $spt->bankProfile?->archived_at;

            return [
                'id' => $spt->id,
                'nomor' => $spt->nomor_surat,
                'title' => $spt->perihal ?: '-',
                'year' => (string) ($spt->tanggal_surat?->year ?? $spt->created_at->year),
                'period' => $this->period($spt),
                'status' => $archived ? 'Arsip' : ($spt->isCompleted() ? 'Completed' : 'Approved'),
                'archived' => $archived,
                'documents' => collect($linked[$spt->id])->sum(fn ($items) => count($items)),
                'supporting' => $spt->bankDocuments->count(),
                'available' => $completeness['available'],
                'total' => $completeness['total'],
                'percent' => $completeness['percent'],
                'missing' => array_keys(array_filter($completeness['items'], fn ($ok) => ! $ok)),
                'url' => route('audit-bank.show', $spt),
            ];
        })->values();

        return view('audit-bank.index', [
            'rows' => $rows,
            'years' => $rows->pluck('year')->unique()->sortDesc()->values(),
            'canCreateSpt' => $request->user()->can('manage-data'),
            'canManageCategories' => $request->user()->can('manage-data'),
        ]);
    }

    public function show(Request $request, Spt $spt): View
    {
        abort_unless($spt->status === 'APPROVED', 404);
        $spt->load(['bankProfile.archiver', 'department', 'penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim']);

        $auditCategories = AuditBank::categories(BankDocumentCategory::GROUP_AUDIT);
        $supportingCategories = AuditBank::categories(BankDocumentCategory::GROUP_SUPPORTING);

        $documents = BankDocument::where('spt_id', $spt->id)
            ->with(['category', 'currentVersion.uploader', 'versions.uploader', 'archiver'])
            ->orderBy('id')->get();
        $active = $documents->whereNull('archived_at');
        $linked = AuditBank::linkedDocuments([$spt->id])[$spt->id];
        $user = $request->user();

        return view('audit-bank.show', [
            'spt' => $spt,
            'period' => $this->period($spt),
            'auditCategories' => $auditCategories,
            'supportingCategories' => $supportingCategories,
            'documents' => $active->groupBy('category_id'),
            'docData' => $documents->mapWithKeys(fn (BankDocument $d) => [$d->id => $this->documentData($d)]),
            'archivedDocuments' => $documents->whereNotNull('archived_at')->values(),
            'completeness' => AuditBank::completeness($linked, $auditCategories),
            // KKP, DTS, Laporan, Executive Summary: isi daftarnya hanya untuk nama di SPT (kelengkapan tetap dihitung)
            'linked' => AuditAccess::canOpenSpt($spt, $user) ? $linked : array_diff_key($linked, array_flip(AuditBank::RESTRICTED_CATEGORIES)),
            'restricted' => AuditAccess::canOpenSpt($spt, $user) ? [] : AuditBank::RESTRICTED_CATEGORIES,
            'logs' => AuditBank::logsFor($spt),
            'canManage' => AuditBank::canManageDocuments($user, $spt) && ! $spt->bankProfile?->archived_at,
            'canManageSpt' => AuditBank::canManageSpt($user),
            'canEditSpt' => $spt->canEdit($user),
            'signedFile' => $this->signedFile($spt),
            'fileTypes' => BankDocumentVersion::FILE_TYPES,
            'maxMb' => (int) (BankDocumentVersion::MAX_KB / 1024),
        ]);
    }

    /**
     * SPT bertanda tangan yang diunggah di menu SPT (PDF/gambar) untuk thumbnail halaman pertama + popup.
     * Disajikan lewat rute spt.signed (perlu login; SPT APPROVED dapat dilihat semua user).
     */
    private function signedFile(Spt $spt): ?array
    {
        $disk = Storage::disk(Spt::SIGNED_DISK);
        if (blank($spt->signed_file_path) || ! $disk->exists($spt->signed_file_path)) {
            return null;
        }

        $extension = strtolower(pathinfo($spt->signed_file_path, PATHINFO_EXTENSION));
        $url = route('spt.signed', $spt);

        return [
            'name' => $spt->signed_file_name ?: 'SPT bertanda tangan.'.$extension,
            'kind' => $extension === 'pdf' ? 'pdf' : 'image',
            'size' => (int) $disk->size($spt->signed_file_path),
            'url' => $url,
            'download' => $url,
            'uploaded_at' => $spt->signed_uploaded_at?->locale('id')->translatedFormat('d M Y'),
        ];
    }

    /** Ubah deskripsi SPT di Audit Bank (Administrator). Data SPT lain diubah lewat menu SPT. */
    public function update(Request $request, Spt $spt): RedirectResponse
    {
        abort_unless(AuditBank::canManageSpt($request->user()), 403, 'Hanya Administrator yang dapat mengubah informasi SPT.');
        abort_unless($spt->status === 'APPROVED', 404);

        $validated = $request->validate(['description' => ['nullable', 'string', 'max:3000']]);
        $profile = $spt->bankProfile()->firstOrNew();
        $before = $profile->description;
        $profile->fill(['description' => $validated['description'] ?? null])->save();

        if ($before !== $profile->description) {
            AuditBank::log('spt_update', $spt, $spt->id, ['field' => 'Deskripsi', 'from' => $before, 'to' => $profile->description]);
        }

        return back()->with('status', 'Deskripsi SPT diperbarui.');
    }

    public function archive(Request $request, Spt $spt): RedirectResponse
    {
        abort_unless(AuditBank::canManageSpt($request->user()), 403, 'Hanya Administrator yang dapat mengarsipkan SPT.');
        abort_unless($spt->status === 'APPROVED', 404);

        $spt->bankProfile()->firstOrNew()->fill(['archived_at' => now(), 'archived_by' => $request->user()->id])->save();
        AuditBank::log('spt_archive', $spt, $spt->id, ['nomor' => $spt->nomor_surat]);

        return back()->with('status', "SPT {$spt->nomor_surat} diarsipkan. Dokumen tetap tersimpan dan dapat dilihat.");
    }

    public function restore(Request $request, Spt $spt): RedirectResponse
    {
        abort_unless(AuditBank::canManageSpt($request->user()), 403, 'Hanya Administrator yang dapat memulihkan SPT.');

        $spt->bankProfile?->update(['archived_at' => null, 'archived_by' => null]);
        AuditBank::log('spt_restore', $spt, $spt->id, ['nomor' => $spt->nomor_surat]);

        return back()->with('status', "SPT {$spt->nomor_surat} dipulihkan dari arsip.");
    }

    /** Data dokumen untuk modal (riwayat versi, ganti, ubah informasi) & popup pratinjau. */
    private function documentData(BankDocument $document): array
    {
        $version = fn ($v) => [
            'id' => $v->id,
            'label' => $v->label,
            'file_name' => $v->file_name,
            'ext' => strtoupper($v->extension),
            'size' => $v->size_label,
            'date' => $v->created_at->translatedFormat('d M Y H:i'),
            'uploader' => $v->uploader?->name ?? '-',
            'note' => $v->note,
            'active' => (int) $v->id === (int) $document->current_version_id,
            'viewer' => $v->viewerData(),
            'activate_url' => route('audit-bank.documents.versions.activate', [$document, $v]),
        ];

        return [
            'id' => $document->id,
            'title' => $document->title,
            'description' => $document->description,
            'category' => $document->category->name,
            'category_id' => $document->category_id,
            'archived' => $document->isArchived(),
            'update_url' => route('audit-bank.documents.update', $document),
            'move_url' => route('audit-bank.documents.move', $document),
            'replace_url' => route('audit-bank.documents.versions.store', $document),
            'versions' => $document->versions->map($version)->values(),
        ];
    }

    private function period(Spt $spt): string
    {
        $from = $spt->tanggal_mulai?->translatedFormat('d M Y');
        $to = $spt->tanggal_selesai?->translatedFormat('d M Y');

        return $from || $to ? trim(($from ?? '…').' – '.($to ?? '…')) : '-';
    }
}
