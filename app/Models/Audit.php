<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Audit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'actual_start_date' => 'datetime',
            'actual_end_date' => 'datetime',
        ];
    }

    public function auditPlan()
    {
        return $this->belongsTo(AuditPlan::class, 'plan_id');
    }

    public function auditor()
    {
        return $this->belongsTo(User::class, 'auditor_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function auditItems()
    {
        return $this->hasMany(AuditItem::class);
    }
}
