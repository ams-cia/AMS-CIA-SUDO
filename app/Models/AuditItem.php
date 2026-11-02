<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'signature_data' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function audit()
    {
        return $this->belongsTo(Audit::class);
    }

    public function auditCriteria()
    {
        return $this->belongsTo(AuditCriteria::class, 'criteria_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function findings()
    {
        return $this->hasMany(Finding::class);
    }
}
