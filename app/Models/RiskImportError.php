<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kesalahan pada file import: baris, kolom, jenis kesalahan, dan keterangan.
 */
class RiskImportError extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['row_number' => 'integer'];
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(RiskImportLog::class, 'import_log_id');
    }
}
