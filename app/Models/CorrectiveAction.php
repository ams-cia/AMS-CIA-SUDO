<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CorrectiveAction extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'target_completion_date' => 'date',
            'approval_date' => 'datetime',
            'implementation_start_date' => 'datetime',
            'actual_completion_date' => 'datetime',
            'verification_date' => 'datetime',
            'escalation_date' => 'datetime',
        ];
    }

    public function finding()
    {
        return $this->belongsTo(Finding::class);
    }

    public function responsibleParty()
    {
        return $this->belongsTo(User::class, 'responsible_party_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
