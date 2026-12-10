<?php

namespace App\Models;

use App\Support\AuditAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dokumen audit yang diunggah ke repositori (Audit Documents).
 */
class AuditDocument extends Model
{
    use SoftDeletes;

    /** Kategori file buatan / unggahan cepat: tidak wajib ditautkan ke audit. */
    public const GENERAL = 'Dokumen Umum';

    /** Kunci edit dianggap lepas bila tidak diperpanjang selama ini (detik). */
    public const LOCK_SECONDS = 120;

    /** Kategori dokumen: [ikon, warna] — urutan = urutan tab. */
    public const CATEGORIES = [
        'Annual Audit' => ['icon' => 'fa-calendar-check', 'tone' => 'blue', 'hint' => 'PKPT / rencana audit tahunan'],
        'Surat Tugas' => ['icon' => 'fa-file-signature', 'tone' => 'teal', 'hint' => 'Surat Perintah Tugas (DA-001/002/003SPT)'],
        'Risk Assessment' => ['icon' => 'fa-shield-halved', 'tone' => 'amber', 'hint' => 'Register & matriks risiko'],
        'Kertas Kerja Pemeriksaan' => ['icon' => 'fa-folder-open', 'tone' => 'violet', 'hint' => 'Kertas Kerja Pemeriksaan (KKP)'],
        'Draft Report' => ['icon' => 'fa-file-pen', 'tone' => 'orange', 'hint' => 'Daftar Temuan Sementara (DTS)'],
        'Final Report' => ['icon' => 'fa-file-circle-check', 'tone' => 'green', 'hint' => 'Laporan Hasil Pemeriksaan (LHP)'],
        'Management Response' => ['icon' => 'fa-comments', 'tone' => 'sky', 'hint' => 'Tanggapan manajemen / Group Divisi'],
        'Audit Evidence' => ['icon' => 'fa-magnifying-glass', 'tone' => 'yellow', 'hint' => 'Bukti audit pendukung pengujian'],
        'Follow Up Evidence' => ['icon' => 'fa-circle-check', 'tone' => 'emerald', 'hint' => 'Bukti penyelesaian tindak lanjut'],
        self::GENERAL => ['icon' => 'fa-file-lines', 'tone' => 'blue', 'hint' => 'File kerja umum (Word, Excel, PDF, dll.)'],
    ];

    public const STATUSES = ['Draft', 'In Review', 'Reviewed', 'Final'];

    public const FILE_TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip'];

    public const FILE_DISK = 'local';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'superseded_at' => 'datetime',
            'file_size' => 'integer',
            'revision' => 'integer',
            'edited_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AuditDocument $document) {
            $document->doc_code ??= static::nextCode((int) now()->year);
        });

        // File dihapus dari penyimpanan hanya saat dihapus permanen (bukan saat masuk Trash)
        static::forceDeleting(function (AuditDocument $document) {
            $document->revisions->each(fn (DocumentRevision $revision) => $revision->delete());
            Storage::disk(self::FILE_DISK)->delete($document->file_path);
            DB::table('document_marks')->where('item_key', 'doc-'.$document->id)->delete();
        });
    }

    public static function nextCode(int $year): string
    {
        $prefix = "DOC-{$year}-";
        $last = static::withTrashed()->where('doc_code', 'like', $prefix.'%')->pluck('doc_code')
            ->map(fn ($code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Saran nomor versi berikutnya: v1.0 → v1.1 ... */
    public function nextVersion(): string
    {
        if (preg_match('/^v?(\d+)\.(\d+)$/i', (string) $this->version, $m)) {
            return 'v'.$m[1].'.'.((int) $m[2] + 1);
        }

        return 'v2.0';
    }

    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
    }

    public function isPreviewable(): bool
    {
        return in_array($this->extension, ['pdf', 'jpg', 'jpeg', 'png'], true);
    }

    public function getSizeLabelAttribute(): string
    {
        $size = (int) $this->file_size;

        return $size >= 1048576 ? number_format($size / 1048576, 1).' MB' : max(1, (int) round($size / 1024)).' KB';
    }

    /** Kode audit terkait: engagement → annual audit → temuan → rekomendasi. */
    public function getRelatedLabelAttribute(): string
    {
        return $this->engagement?->engagement_code
            ?? $this->auditPlan?->nomor_pkpt
            ?? $this->finding?->nomor_dts
            ?? $this->recommendation?->rec_code
            ?? '-';
    }

    /** Jenis pembuka file: sheet (Excel/CSV), word, pdf, image, atau none (hanya unduh). */
    public function getEditorKindAttribute(): string
    {
        return match ($this->extension) {
            'xlsx', 'xls', 'csv' => 'sheet',
            'docx' => 'word',
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png' => 'image',
            default => 'none',
        };
    }

    /** Lampiran modul (DTS / Audit Program) dikelola dari modulnya; di menu Documents hanya dibaca. */
    public function isModuleAttachment(): bool
    {
        return $this->finding_section !== null || $this->audit_procedure_id !== null;
    }

    /** Kategori unggahan yang berisi dokumen audit (KKP, DTS, Laporan, tanggapan, bukti) bila ditautkan ke engagement. */
    public const AUDIT_CATEGORIES = ['Kertas Kerja Pemeriksaan', 'Draft Report', 'Final Report', 'Management Response', 'Audit Evidence'];

    /**
     * Lampiran & dokumen milik Audit Program, KKP, DTS, atau Laporan hanya untuk nama di SPT-nya (App\Support\AuditAccess);
     * unggahan sendiri tetap terlihat pengunggahnya kecuali lampiran modul. Dokumen lain terbuka bagi semua user.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (AuditAccess::seesAll($user)) {
            return $query;
        }

        return $query->where(fn (Builder $query) => $query
            // Bukan dokumen audit yang dibatasi
            ->where(fn (Builder $open) => $open->whereNull('finding_section')->whereNull('audit_procedure_id')
                ->where(fn (Builder $open) => $open->where('category', 'Follow Up Evidence')
                    ->orWhere(fn (Builder $open) => $open->whereNull('finding_id')
                        ->where(fn (Builder $open) => $open->whereNull('audit_engagement_id')->orWhereNotIn('category', self::AUDIT_CATEGORIES)))))
            ->orWhere(fn (Builder $own) => $own->whereNull('finding_section')->whereNull('audit_procedure_id')->where('uploaded_by', $user->id))
            ->orWhereIn('audit_procedure_id', AuditProcedure::query()->visibleTo($user)->select('id'))
            ->orWhereIn('finding_id', Finding::query()->visibleTo($user)->select('id'))
            ->orWhere(fn (Builder $audit) => $audit->whereNull('finding_id')->whereNull('audit_procedure_id')
                ->whereIn('audit_engagement_id', AuditAccess::engagementIds($user))));
    }

    public function isVisibleTo(User $user): bool
    {
        return AuditAccess::seesAll($user) || static::withTrashed()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    /**
     * Ubah data, pindahkan, ganti versi, dan buang ke Trash: Administrator, atau pengunggahnya selama dokumen
     * belum Final dan bukan lampiran modul.
     */
    public function canManage(User $user): bool
    {
        return $user->can('manage-data')
            || ($this->uploaded_by !== null && (int) $this->uploaded_by === (int) $user->id && $this->status !== 'Final' && ! $this->isModuleAttachment());
    }

    /** Edit isi lewat editor: yang boleh mengelola, versi terbaru, dan status belum Final. */
    public function canEditContent(User $user): bool
    {
        return in_array($this->editor_kind, ['sheet', 'word'], true) && $this->status !== 'Final'
            && ! $this->superseded_at && ! $this->trashed() && $this->canManage($user);
    }

    public function isLocked(): bool
    {
        return $this->lock_token !== null && $this->locked_at !== null && $this->locked_at->gt(now()->subSeconds(self::LOCK_SECONDS));
    }

    public function lockedByOther(User $user): bool
    {
        return $this->isLocked() && (int) $this->lock_user_id !== (int) $user->id;
    }

    /** Dokumen baru dari isi berkas (file baru / unggahan cepat). */
    public static function storeContents(string $contents, string $extension, array $attributes): self
    {
        $document = new self($attributes + [
            'category' => self::GENERAL, 'version' => 'v1.0', 'status' => 'Draft', 'document_date' => now(), 'file_size' => strlen($contents),
        ]);
        $document->doc_code = static::nextCode((int) now()->year);
        $document->file_path = 'audit-documents/'.Str::lower($document->doc_code).'-'.Str::random(8).'.'.$extension;
        if (! Storage::disk(self::FILE_DISK)->put($document->file_path, $contents)) {
            throw new \RuntimeException('File tidak dapat ditulis ke penyimpanan.');
        }
        $document->save();

        return $document;
    }

    /** Masuk Trash; versi sebelumnya kembali menjadi versi aktif. */
    public function moveToTrash(?User $user): void
    {
        $this->getRelationValue('previous')?->update(['superseded_at' => null]);
        $this->forceFill(['deleted_by' => $user?->id, 'lock_user_id' => null, 'lock_token' => null, 'locked_at' => null])->saveQuietly();
        $this->delete();
    }

    /** Keluar dari Trash; bila menggantikan sebuah versi, versi itu kembali menjadi versi lama. */
    public function restoreFromTrash(): void
    {
        $this->restore();
        $this->forceFill(['deleted_by' => null])->saveQuietly();
        $this->getRelationValue('previous')?->update(['superseded_at' => now()]);
    }

    public static function markOpened(User $user, string $key): void
    {
        DB::table('document_marks')->updateOrInsert(['user_id' => $user->id, 'item_key' => $key], ['opened_at' => now()]);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'folder_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lock_user_id');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DocumentRevision::class)->orderByDesc('revision');
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(AuditEngagement::class, 'audit_engagement_id');
    }

    public function auditPlan(): BelongsTo
    {
        return $this->belongsTo(AuditPlan::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(AuditProcedure::class, 'audit_procedure_id');
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function next(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }
}
