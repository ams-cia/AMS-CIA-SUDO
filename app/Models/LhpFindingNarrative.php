<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uraian Hasil Pemeriksaan (LHP II.B) untuk satu temuan DTS yang sudah disetujui Penyelia. */
class LhpFindingNarrative extends Model
{
    protected $guarded = [];

    public function lhp(): BelongsTo
    {
        return $this->belongsTo(Lhp::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }
}
