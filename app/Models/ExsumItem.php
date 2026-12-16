<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Poin hasil pemeriksaan EXSUM per temuan: poin, rating High / Moderate / Low, UIC, rekomendasi. */
class ExsumItem extends Model
{
    protected $guarded = [];

    public function exsum(): BelongsTo
    {
        return $this->belongsTo(Exsum::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }
}
