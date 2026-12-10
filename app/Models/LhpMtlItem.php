<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isian bebas Matriks Tindak Lanjut (MTL) di Laporan Audit, satu per temuan DTS yang disetujui Penyelia:
 * Temuan & Rekomendasi diketik Penyelia. Masuk menu Recommendations saat Laporan bertanda tangan diunggah.
 */
class LhpMtlItem extends Model
{
    protected $fillable = ['lhp_id', 'finding_id', 'temuan', 'rekomendasi'];

    public function lhp(): BelongsTo
    {
        return $this->belongsTo(Lhp::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }
}
