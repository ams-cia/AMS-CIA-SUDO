<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditCriteria extends Model
{
    protected $guarded = [];

    public function auditItems()
    {
        return $this->hasMany(AuditItem::class, 'criteria_id');
    }
}
