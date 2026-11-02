<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Lampiran KKP (gambar, PDF, Excel, Word, dan dokumen lain). Satu KKP dapat memiliki banyak lampiran.
 */
class WorkingPaperAttachment extends Model
{
    /** Jenis pratinjau per ekstensi; ekstensi lain hanya dapat diunduh. */
    public const KINDS = [
        'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'gif' => 'image', 'webp' => 'image', 'bmp' => 'image',
        'pdf' => 'pdf',
        'xlsx' => 'sheet', 'xls' => 'sheet', 'csv' => 'sheet',
        'docx' => 'word',
        'txt' => 'text',
    ];

    /** Jenis isi yang aman dibuka langsung di browser (pratinjau gambar / PDF / teks). */
    private const INLINE_TYPES = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp',
        'pdf' => 'application/pdf',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleting(function (WorkingPaperAttachment $attachment) {
            Storage::disk(WorkingPaper::FILE_DISK)->delete($attachment->file_path);
        });
    }

    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
    }

    /** image / pdf / sheet / word / text / other. */
    public function getKindAttribute(): string
    {
        return self::KINDS[$this->extension] ?? 'other';
    }

    public function getInlineTypeAttribute(): ?string
    {
        return self::INLINE_TYPES[$this->extension] ?? null;
    }

    /** Data lampiran untuk popup pratinjau (working-papers.partials.file-viewer). */
    public function viewerData(): array
    {
        $url = route('working-papers.attachments.show', [$this->working_paper_id, $this->id]);

        return [
            'id' => $this->id,
            'name' => $this->file_name,
            'kind' => $this->kind,
            'size' => (int) $this->file_size,
            'url' => $url,
            'download' => $url.'?download=1',
        ];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(WorkingPaper::class, 'working_paper_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
