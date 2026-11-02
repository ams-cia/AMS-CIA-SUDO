<?php

namespace App\Console\Commands;

use App\Models\WorkCalendar;
use Illuminate\Console\Command;

class GenerateWorkCalendar extends Command
{
    protected $signature = 'calendar:generate
                            {year* : Tahun kalender, bisa lebih dari satu (mis. 2026 2027)}
                            {--reset : Kembalikan semua tanggal ke status bawaan (hari libur yang sudah diatur akan terhapus)}';

    protected $description = 'Generate kalender kerja tahunan (Senin–Jumat = WORKING, Sabtu–Minggu = WEEKEND)';

    public function handle(): int
    {
        foreach ($this->argument('year') as $year) {
            if (! preg_match('/^\d{4}$/', $year) || $year < 1901 || $year > 2155) {
                $this->error("Tahun tidak valid: {$year}");

                return self::FAILURE;
            }

            $result = WorkCalendar::generateYear((int) $year, (bool) $this->option('reset'));

            $this->info(sprintf(
                'Kalender %s: %d tanggal dibuat, %d diperbarui, %d sudah ada (tidak diubah).',
                $year, $result['created'], $result['updated'], $result['skipped']
            ));
        }

        return self::SUCCESS;
    }
}
