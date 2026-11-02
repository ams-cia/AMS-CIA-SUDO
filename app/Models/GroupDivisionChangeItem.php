<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Group Divisi asal (role from) atau tujuan (role to) pada satu peristiwa Perubahan Struktur. */
class GroupDivisionChangeItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(GroupDivisionChange::class, 'group_division_change_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }
}
