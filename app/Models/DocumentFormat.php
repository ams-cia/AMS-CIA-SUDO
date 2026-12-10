<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu format kertas (menu backend Perubahan Format Surat). Draft dapat diedit; setelah diaktifkan (published) isinya
 * dikunci karena dipakai dokumen yang disetujui selama format itu berlaku.
 */
class DocumentFormat extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['settings' => 'array', 'content' => 'array', 'version' => 'integer', 'published_at' => 'datetime'];
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function activations(): HasMany
    {
        return $this->hasMany(DocumentFormatActivation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
