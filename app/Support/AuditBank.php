<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditLog;
use App\Models\BankDocument;
use App\Models\BankDocumentCategory;
use App\Models\BankDocumentVersion;
use App\Models\Batl;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Logika bersama Audit Bank: hak akses, kelengkapan dokumen, penyimpanan versi file,
 * tautan dokumen yang dihasilkan modul AMS, dan activity log (tabel audit_logs).
 */
class AuditBank
{
    /** Prefix action pada audit_logs. */
    public const LOG_PREFIX = 'audit_bank.';

    public const LOG_ACTIONS = [
        'upload' => 'Mengunggah dokumen',
        'replace' => 'Mengganti dokumen (versi baru)',
        'activate_version' => 'Menetapkan versi aktif',
        'update_info' => 'Mengubah informasi dokumen',
        'move' => 'Memindahkan dokumen ke kategori lain',
        'archive' => 'Mengarsipkan dokumen',
        'restore' => 'Memulihkan dokumen',
        'preview' => 'Melihat dokumen',
        'download' => 'Mengunduh dokumen',
        'spt_update' => 'Mengubah informasi SPT',
        'spt_archive' => 'Mengarsipkan SPT',
        'spt_restore' => 'Memulihkan SPT dari arsip',
        'category_create' => 'Menambah kategori',
        'category_update' => 'Mengubah kategori',
    ];

    /** SPT yang tampil di Audit Bank: SPT yang sudah disetujui (APPROVED / Completed). */
    public static function sptQuery(): Builder
    {
        return Spt::query()->where('status', 'APPROVED');
    }

    /**
     * Upload, ganti, ubah info, arsip Data Pendukung: semua user login (Audit Bank terbuka untuk semua user,
     * tidak terbatas tim SPT). Versi lama tidak pernah dihapus dan setiap aksi tercatat di log.
     */
    public static function canManageDocuments(User $user, Spt $spt): bool
    {
        return $user->exists;
    }

    /** Deskripsi & arsip SPT, pengelolaan kategori: Administrator (Gate manage-data). */
    public static function canManageSpt(User $user): bool
    {
        return $user->can('manage-data');
    }

    /** Kategori aktif per kelompok, urut. */
    public static function categories(string $group): EloquentCollection
    {
        return BankDocumentCategory::active()->where('group', $group)->ordered()->get();
    }

    /**
     * Kelengkapan dokumen: kategori audit aktif & wajib yang memiliki minimal satu dokumen
     * di menu asalnya (KKP, DTS, LHP, Exsum, MTL, BATL) untuk SPT ini.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $linked  hasil linkedDocuments() untuk satu SPT
     * @return array{available:int,total:int,percent:float,label:string,items:array<string,bool>}
     */
    public static function completeness(array $linked, Collection $auditCategories): array
    {
        $items = $auditCategories->where('is_required', true)
            ->mapWithKeys(fn (BankDocumentCategory $c) => [$c->name => ! empty($linked[$c->code])])->all();
        $available = count(array_filter($items));
        $total = count($items);
        $percent = $total ? round($available / $total * 100, 2) : 0.0;

        return [
            'available' => $available,
            'total' => $total,
            'percent' => $percent,
            'label' => "{$available} dari {$total} dokumen tersedia (".number_format($percent, 2, ',', '.').'%)',
            'items' => $items,
        ];
    }

    /**
     * Simpan file sebagai versi baru dokumen dan jadikan versi aktif. File versi lama tidak dihapus.
     */
    public static function storeVersion(BankDocument $document, UploadedFile $file, User $user, ?string $note = null): BankDocumentVersion
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $path = $file->storeAs(
            'audit-bank/'.$document->spt_id,
            Str::uuid()->toString().'.'.$extension,
            BankDocumentVersion::FILE_DISK
        );

        return DB::transaction(function () use ($document, $file, $user, $note, $extension, $path) {
            $version = $document->versions()->create([
                'version_no' => $document->nextVersionNo(),
                'file_path' => $path,
                'file_name' => static::cleanFileName($file->getClientOriginalName(), $extension),
                'extension' => $extension,
                'mime' => $file->getMimeType(),
                'file_size' => (int) $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()) ?: null,
                'note' => $note,
                'uploaded_by' => $user->id,
            ]);

            $document->forceFill(['current_version_id' => $version->id])->save();

            return $version;
        });
    }

    /** Nama file asli tanpa karakter path / kontrol (nama simpan di disk tetap UUID). */
    public static function cleanFileName(string $name, string $extension): string
    {
        $base = trim(preg_replace('/[\x00-\x1F\x7F\\\\\/:*?"<>|]+/u', ' ', pathinfo($name, PATHINFO_FILENAME)) ?? '');
        $base = Str::limit(preg_replace('/\s+/', ' ', $base) ?: 'dokumen', 180, '');

        return $base.'.'.$extension;
    }

    public static function fileExists(BankDocumentVersion $version): bool
    {
        return Storage::disk(BankDocumentVersion::FILE_DISK)->exists($version->file_path);
    }

    /** Menu asal tiap kategori dokumen audit (tombol "Buka menu"). */
    public const CATEGORY_MENUS = [
        'KKP' => ['route' => 'working-papers.index', 'label' => 'Kertas Kerja Pemeriksaan'],
        'DTS' => ['route' => 'findings.index', 'label' => 'Daftar Temuan Sementara'],
        'LHP' => ['route' => 'lhps.index', 'label' => 'Laporan Audit'],
        'EXSUM' => ['route' => 'lhps.index', 'label' => 'Laporan Audit'],
        'MTL' => ['route' => 'tindak-lanjut.index', 'label' => 'Follow Up (MTL)'],
        'BATL' => ['route' => 'batls.index', 'label' => 'BATL'],
    ];

    private const REPORT_STATUSES = [
        'DRAFT' => 'Draft', 'PENDING_APPROVAL' => 'Menunggu Persetujuan', 'APPROVED' => 'Disetujui', 'FINAL' => 'Final', 'REJECTED' => 'Dikembalikan',
    ];

    /**
     * Dokumen audit tiap SPT diambil langsung dari menu asalnya (tidak diunggah ulang):
     * KKP (Kertas Kerja Pemeriksaan engagement SPT), DTS (temuan), LHP & Exsum (menu Laporan Audit — Executive
     * Summary PKPT disusun Penanggungjawab setelah LHP disetujui), MTL (menu Follow Up: temuan yang memiliki rekomendasi), BATL.
     *
     * @param  iterable<int>  $sptIds
     * @return array<int, array<string, array<int, array{code:string,title:string,status:string,date:?string,url:string,print:?string}>>>
     */
    public static function linkedDocuments(iterable $sptIds): array
    {
        $sptIds = collect($sptIds)->map(fn ($id) => (int) $id)->unique()->values();
        $result = $sptIds->mapWithKeys(fn ($id) => [$id => array_fill_keys(array_keys(self::CATEGORY_MENUS), [])])->all();
        if ($sptIds->isEmpty()) {
            return $result;
        }

        $date = fn ($value) => $value ? Carbon::parse($value)->translatedFormat('d M Y') : null;
        $engagementSpt = AuditEngagement::whereIn('spt_id', $sptIds)->pluck('spt_id', 'id');   // engagement id => spt id

        foreach (WorkingPaper::whereIn('audit_engagement_id', $engagementSpt->keys())->orderBy('wp_code')
            ->get(['id', 'wp_code', 'title', 'area', 'status', 'prepared_date', 'audit_engagement_id']) as $w) {
            $result[(int) $engagementSpt[$w->audit_engagement_id]]['KKP'][] = [
                'code' => (string) $w->wp_code, 'title' => $w->title ?: $w->area, 'status' => WorkingPaper::STATUSES[$w->status] ?? (string) $w->status,
                'date' => $date($w->prepared_date), 'url' => route('working-papers.show', $w), 'print' => route('working-papers.print', $w),
            ];
        }

        $findings = Finding::query()
            ->where(fn ($q) => $q->whereIn('spt_id', $sptIds)->orWhereIn('audit_engagement_id', $engagementSpt->keys()))
            ->orderBy('nomor_dts')->orderBy('id')
            ->get(['id', 'nomor_dts', 'title', 'dts_stage', 'spt_id', 'audit_engagement_id', 'created_at', 'rekomendasi', 'status', 'target_selesai']);
        foreach ($findings as $f) {
            $spt = (int) ($engagementSpt[$f->audit_engagement_id] ?? $f->spt_id);
            if (! isset($result[$spt])) {
                continue;
            }
            $result[$spt]['DTS'][] = [
                'code' => (string) $f->nomor_dts, 'title' => (string) $f->title, 'status' => (string) ($f->dts_stage ?? 'Draft DTS'),
                'date' => $date($f->created_at), 'url' => route('findings.show', $f), 'print' => route('findings.print', $f),
            ];

            // MTL: baris Matriks Pemantauan Tindak Lanjut di menu Follow Up (temuan yang memiliki rekomendasi)
            if ($f->rekomendasi !== null) {
                $overdue = $f->status === 'OVERDUE' || ($f->status !== 'CLOSED' && $f->target_selesai && Carbon::parse($f->target_selesai)->isPast());
                $result[$spt]['MTL'][] = [
                    'code' => (string) $f->nomor_dts, 'title' => (string) $f->title,
                    'status' => $f->status === 'CLOSED' ? 'Closed (Selesai)' : ($overdue ? 'Overdue' : 'In Progress'),
                    'date' => $f->target_selesai ? 'Target '.$date($f->target_selesai) : null,
                    'url' => route('tindak-lanjut.index', ['q' => $f->nomor_dts ?: $f->title]), 'print' => null,
                ];
            }
        }

        foreach (Lhp::whereIn('spt_id', $sptIds)->orderBy('id')->get(['id', 'nomor_lhp', 'judul_lhp', 'status', 'tanggal_lhp', 'spt_id']) as $l) {
            $item = [
                'code' => (string) $l->nomor_lhp, 'title' => (string) $l->judul_lhp, 'status' => self::REPORT_STATUSES[$l->status] ?? (string) $l->status,
                'date' => $date($l->tanggal_lhp), 'url' => route('lhps.show', $l), 'print' => route('lhps.print', $l),
            ];
            $result[(int) $l->spt_id]['LHP'][] = $item;
        }

        // EXSUM (hanya PKPT): dokumen Executive Summary dari menu Laporan Audit
        foreach ((Exsum::ready() ? Exsum::whereIn('spt_id', $sptIds)->orderBy('id')->get(['id', 'nomor', 'perihal', 'status', 'tanggal', 'spt_id', 'signed_file_path']) : collect()) as $x) {
            $result[(int) $x->spt_id]['EXSUM'][] = [
                'code' => (string) $x->nomor, 'title' => 'Executive Summary — '.$x->perihal, 'status' => $x->statusMeta()['label'],
                'date' => $date($x->tanggal), 'url' => route('exsums.show', $x), 'print' => route('exsums.print', $x),
            ];
        }

        foreach (Batl::whereIn('spt_id', $sptIds)->orderBy('id')->get(['id', 'nomor_batl', 'judul_batl', 'status', 'tanggal_batl', 'spt_id']) as $b) {
            $result[(int) $b->spt_id]['BATL'][] = [
                'code' => (string) $b->nomor_batl, 'title' => (string) $b->judul_batl, 'status' => self::REPORT_STATUSES[$b->status] ?? (string) $b->status,
                'date' => $date($b->tanggal_batl), 'url' => route('batls.show', $b), 'print' => null,
            ];
        }

        return $result;
    }

    /** Kategori berisi dokumen audit yang hanya boleh dilihat nama di SPT-nya. */
    public const RESTRICTED_CATEGORIES = ['KKP', 'DTS', 'LHP', 'EXSUM'];

    /**
     * Catat aktivitas ke audit_logs. spt_id disimpan sebagai teks agar filter JSON
     * berperilaku sama di PostgreSQL, MySQL, dan SQLite.
     *
     * @param  array<string, mixed>  $details
     */
    public static function log(string $action, ?Model $entity, ?int $sptId, array $details = []): void
    {
        AuditTrail::record(self::LOG_PREFIX.$action, $entity, array_filter(
            ['spt_id' => $sptId !== null ? (string) $sptId : null] + $details,
            fn ($value) => $value !== null && $value !== ''
        ));
    }

    /** Activity log satu SPT, terbaru di atas. */
    public static function logsFor(Spt $spt, int $limit = 200): EloquentCollection
    {
        return AuditLog::with('user')
            ->where('action', 'like', self::LOG_PREFIX.'%')
            ->where('changes->spt_id', (string) $spt->id)
            ->orderByDesc('timestamp')->orderByDesc('id')
            ->limit($limit)->get();
    }

    public static function actionLabel(string $action): string
    {
        $key = Str::after($action, self::LOG_PREFIX);

        return self::LOG_ACTIONS[$key] ?? $key;
    }
}
