<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Isi file sebuah dokumen sebelum diubah lewat editor (riwayat simpan). */
class DocumentRevision extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['saved_at' => 'datetime', 'file_size' => 'integer', 'revision' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleting(fn (DocumentRevision $revision) => Storage::disk(AuditDocument::FILE_DISK)->delete($revision->file_path));
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(AuditDocument::class, 'audit_document_id');
    }

    public function saver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saved_by');
    }
}
