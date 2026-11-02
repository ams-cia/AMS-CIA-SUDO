<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AuditType extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    public function auditPlans()
    {
        return $this->hasMany(AuditPlan::class);
    }
}
