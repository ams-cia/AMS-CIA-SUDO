<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Informasi tambahan SPT di Audit Bank (deskripsi & status arsip) tanpa mengubah tabel spts. */
class BankSptProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function spt(): BelongsTo
    {
        return $this->belongsTo(Spt::class);
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }
}
