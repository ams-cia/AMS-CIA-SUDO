<?php

namespace App\Models;

use App\Models\Concerns\AnchorsToText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Komentar tinjauan KKP (ala Google Docs), sama seperti komentar review draft SPT. */
class WorkingPaperComment extends Model
{
    use AnchorsToText;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'start_offset' => 'integer',
            'end_offset' => 'integer',
        ];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(WorkingPaper::class, 'working_paper_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->oldest();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
