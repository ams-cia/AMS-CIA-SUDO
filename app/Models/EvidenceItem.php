<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvidenceItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
        ];
    }

    public function finding()
    {
        return $this->belongsTo(Finding::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
