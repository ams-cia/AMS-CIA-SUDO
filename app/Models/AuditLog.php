<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = [];

    public $timestamps = false; // We use a single 'timestamp' column instead of created_at/updated_at

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'timestamp' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
