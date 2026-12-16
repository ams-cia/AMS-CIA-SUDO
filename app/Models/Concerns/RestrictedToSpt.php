<?php

namespace App\Models\Concerns;

use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\User;
use App\Support\AuditAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dokumen audit (Audit Program, KKP, DTS, Laporan) yang hanya boleh dilihat nama yang ada di SPT-nya dan Super Admin
 * (App\Support\AuditAccess). Daftar: ->visibleTo($user); satu dokumen: ->isVisibleTo($user).
 */
trait RestrictedToSpt
{
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (AuditAccess::seesAll($user)) {
            return $query;
        }
        // Laporan & EXSUM terhubung langsung ke SPT
        if ($this instanceof Lhp || $this instanceof Exsum) {
            return $query->whereIn($this->qualifyColumn('spt_id'), AuditAccess::sptIds($user));
        }
        $engagement = $this->qualifyColumn('audit_engagement_id');
        if (! $this instanceof Finding) {
            return $query->whereIn($engagement, AuditAccess::engagementIds($user));
        }

        // Temuan lama dapat terhubung langsung ke SPT tanpa engagement
        return $query->where(fn (Builder $query) => $query->whereIn($engagement, AuditAccess::engagementIds($user))
            ->orWhere(fn (Builder $query) => $query->whereNull($engagement)->whereIn($this->qualifyColumn('spt_id'), AuditAccess::sptIds($user))));
    }

    public function isVisibleTo(User $user): bool
    {
        return $this instanceof Lhp || $this instanceof Exsum || ($this instanceof Finding && $this->audit_engagement_id === null)
            ? AuditAccess::canOpenSpt($this->spt, $user)
            : AuditAccess::canOpenEngagement($this->engagement, $user);
    }
}
