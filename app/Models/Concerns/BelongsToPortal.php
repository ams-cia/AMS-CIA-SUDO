<?php

namespace App\Models\Concerns;

use App\Models\AuditEngagement;
use App\Models\Spt;
use App\Support\Portal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dokumen milik satu portal (Audit Reguler / Audit Khusus-Riksus), kolom `portal`.
 *
 * - Setiap query (termasuk route model binding) hanya melihat dokumen portal aktif sesi (App\Support\Portal);
 *   di console tanpa sesi tidak disaring.
 * - Dokumen baru mewarisi portal induknya (SPT / engagement), atau portal aktif bila tidak berinduk.
 */
trait BelongsToPortal
{
    public const PORTAL_SCOPE = 'portal';

    public static function bootBelongsToPortal(): void
    {
        static::addGlobalScope(self::PORTAL_SCOPE, function (Builder $query) {
            $portal = Portal::current();
            if ($portal !== null && Portal::ready()) {
                $query->where($query->qualifyColumn('portal'), $portal);
            }
        });

        static::creating(function ($model) {
            if (blank($model->portal) && Portal::ready()) {
                $model->portal = $model->inheritedPortal() ?? Portal::forNew();
            }
        });
    }

    /** Portal induk dokumen: SPT (spt_id) atau engagement (audit_engagement_id). */
    public function inheritedPortal(): ?string
    {
        if ($this->getAttribute('spt_id') && ! $this instanceof Spt) {
            $portal = Spt::withoutGlobalScope(self::PORTAL_SCOPE)->withTrashed()->whereKey($this->getAttribute('spt_id'))->value('portal');
            if ($portal) {
                return $portal;
            }
        }

        if ($this->getAttribute('audit_engagement_id')) {
            return AuditEngagement::withoutGlobalScope(self::PORTAL_SCOPE)->whereKey($this->getAttribute('audit_engagement_id'))->value('portal');
        }

        return null;
    }

    public function isRiksus(): bool
    {
        return $this->portal === Portal::RIKSUS;
    }

    /** Batasi ke satu portal tertentu, mengabaikan portal sesi. */
    public function scopeInPortal(Builder $query, string $portal): Builder
    {
        return $query->withoutGlobalScope(self::PORTAL_SCOPE)->where($query->qualifyColumn('portal'), $portal);
    }
}
