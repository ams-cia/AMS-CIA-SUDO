<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokumen Audit Bank milik satu SPT. File disimpan per versi (BankDocumentVersion);
 * current_version_id menunjuk versi aktif. Dokumen tidak dihapus permanen, hanya diarsipkan.
 */
class BankDocument extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function spt(): BelongsTo
    {
        return $this->belongsTo(Spt::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BankDocumentCategory::class, 'category_id');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(BankDocumentVersion::class, 'current_version_id');
    }

    /** Riwayat versi, terbaru di atas. */
    public function versions(): HasMany
    {
        return $this->hasMany(BankDocumentVersion::class)->orderByDesc('version_no');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function nextVersionNo(): int
    {
        return (int) $this->versions()->max('version_no') + 1;
    }
}
