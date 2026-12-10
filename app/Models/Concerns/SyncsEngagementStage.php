<?php

namespace App\Models\Concerns;

use App\Models\AuditEngagement;
use Illuminate\Support\Collection;

/**
 * Tahap Audit Engagement berjalan otomatis: setiap kali dokumen modul (SPT, Audit Program, KKP, DTS, LHP,
 * rekomendasi MTL) disimpan atau dihapus, engagement terkait menghitung ulang tahapnya (AuditEngagement::syncStage).
 */
trait SyncsEngagementStage
{
    /** Engagement yang tahapnya bergantung pada dokumen ini. */
    abstract public function stageEngagements(): Collection;

    public static function bootSyncsEngagementStage(): void
    {
        $sync = fn ($model) => $model->stageEngagements()
            ->filter(fn ($engagement) => $engagement instanceof AuditEngagement && $engagement->exists)
            ->unique('id')
            // Tanpa nilai kembali: each() berhenti bila callback mengembalikan false (engagement yang tahapnya tetap)
            ->each(function (AuditEngagement $engagement): void {
                $engagement->syncStage();
            });

        static::saved($sync);
        static::deleted($sync);
    }
}
