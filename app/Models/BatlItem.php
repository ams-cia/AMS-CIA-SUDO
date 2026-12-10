<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris Matriks Tindak Lanjut pada BATL: temuan (DTS disetujui Penyelia), rekomendasi (LHP),
 * UIC, Direktorat, serta Status & Keterangan Tindak Lanjut yang diisi manual.
 */
class BatlItem extends Model
{
    protected $guarded = [];

    public function batl(): BelongsTo
    {
        return $this->belongsTo(Batl::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    /** Daftar rekomendasi (satu per baris teks). */
    public function rekomendasiList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~\R~', (string) $this->rekomendasi))));
    }

    public function isComplete(): bool
    {
        return in_array($this->status, Batl::ITEM_STATUSES, true) && filled(trim((string) $this->keterangan));
    }
}
