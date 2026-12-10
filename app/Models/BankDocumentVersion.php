<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu versi file dokumen Audit Bank. File versi lama tetap disimpan (tidak pernah dihapus). */
class BankDocumentVersion extends Model
{
    public const FILE_DISK = 'local';

    /** Format yang boleh diunggah. */
    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];

    /** Ukuran maksimal (KB) — mengikuti batas upload PHP server (40 MB). */
    public const MAX_KB = 40960;

    /** Jenis pratinjau untuk popup viewer (working-papers.partials.file-viewer); lainnya hanya diunduh. */
    public const KINDS = [
        'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image',
        'pdf' => 'pdf',
        'xlsx' => 'sheet', 'xls' => 'sheet',
        'docx' => 'word',
    ];

    /** Jenis yang disajikan inline di browser (lainnya dikirim sebagai unduhan). */
    public const INLINE_TYPES = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'pdf' => 'application/pdf',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['file_size' => 'integer', 'version_no' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(BankDocument::class, 'bank_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getKindAttribute(): string
    {
        return self::KINDS[$this->extension] ?? 'other';
    }

    public function getInlineTypeAttribute(): ?string
    {
        return self::INLINE_TYPES[$this->extension] ?? null;
    }

    public function getSizeLabelAttribute(): string
    {
        $size = (int) $this->file_size;

        return $size >= 1048576 ? number_format($size / 1048576, 1, ',', '.').' MB' : max(1, (int) round($size / 1024)).' KB';
    }

    public function getLabelAttribute(): string
    {
        return 'v'.$this->version_no;
    }

    /** Data untuk popup pratinjau. */
    public function viewerData(): array
    {
        $url = route('audit-bank.files.show', $this);

        return [
            'id' => $this->id,
            'name' => $this->file_name,
            'kind' => $this->kind,
            'size' => (int) $this->file_size,
            'url' => $url,
            'download' => $url.'?download=1',
        ];
    }
}
