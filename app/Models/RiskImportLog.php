<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catatan satu kali unggah file import Risk Assessment.
 * Failed = ada kesalahan; Validated = lolos validasi, menunggu konfirmasi;
 * Imported = data sudah masuk; Cancelled = dibatalkan user.
 */
class RiskImportLog extends Model
{
    public const STATUS_FAILED = 'Failed';

    public const STATUS_VALIDATED = 'Validated';

    public const STATUS_IMPORTED = 'Imported';

    public const STATUS_CANCELLED = 'Cancelled';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'error_rows' => 'integer',
            'uploaded_at' => 'datetime',
            'imported_at' => 'datetime',
        ];
    }

    public function errors(): HasMany
    {
        return $this->hasMany(RiskImportError::class, 'import_log_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function awaitsConfirmation(): bool
    {
        return $this->status === self::STATUS_VALIDATED;
    }
}
