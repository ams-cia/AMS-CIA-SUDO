<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen audit yang diunggah ke repositori (Audit Documents).
 */
class AuditDocument extends Model
{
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
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AuditDocument $document) {
            $document->doc_code ??= static::nextCode((int) now()->year);
        });

        static::deleting(function (AuditDocument $document) {
            Storage::disk(self::FILE_DISK)->delete($document->file_path);
        });
    }

    public static function nextCode(int $year): string
    {
        $prefix = "DOC-{$year}-";
        $last = static::where('doc_code', 'like', $prefix.'%')->pluck('doc_code')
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

    /** Ubah, ganti versi, dan hapus dokumen hanya oleh Administrator (Gate manage-data). */
    public function canManage(User $user): bool
    {
        return $user->can('manage-data');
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
