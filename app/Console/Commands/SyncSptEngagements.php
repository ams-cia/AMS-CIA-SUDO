<?php

namespace App\Console\Commands;

use App\Models\AuditEngagement;
use App\Models\Spt;
use Illuminate\Console\Command;

/**
 * Buat engagement untuk SPT yang sudah APPROVED tetapi belum punya engagement (data sebelum engagement otomatis).
 * Sama dengan yang dilakukan sistem saat SPT disetujui. --dry-run: hanya menampilkan daftar.
 */
class SyncSptEngagements extends Command
{
    protected $signature = 'engagements:sync-spt {--dry-run : Hanya tampilkan SPT yang belum punya engagement, tanpa membuat}';

    protected $description = 'Buat Audit Engagement untuk SPT APPROVED yang belum memiliki engagement';

    public function handle(): int
    {
        $missing = Spt::where('status', 'APPROVED')->whereNotIn('id', AuditEngagement::whereNotNull('spt_id')->select('spt_id'))
            ->orderBy('id')->get();

        if ($missing->isEmpty()) {
            $this->info('Seluruh SPT APPROVED sudah memiliki engagement.');

            return self::SUCCESS;
        }

        foreach ($missing as $spt) {
            if ($this->option('dry-run')) {
                $this->line("- {$spt->nomor_surat} — {$spt->perihal}");

                continue;
            }
            $engagement = AuditEngagement::ensureForSpt($spt);
            $this->line("✓ {$engagement->engagement_code} dibuat untuk {$spt->nomor_surat} — {$spt->perihal}");
        }

        $this->info(($this->option('dry-run') ? 'Belum punya engagement: ' : 'Engagement dibuat: ').$missing->count().' SPT.');

        return self::SUCCESS;
    }
}
