<?php

namespace App\Console\Commands;

use App\Models\WorkCalendar;
use Illuminate\Console\Command;

class SyncNationalHolidays extends Command
{
    protected $signature = 'calendar:sync-holidays
                            {year?* : Tahun yang disinkronkan (kosong = semua tahun yang tersedia di database/data/national_holidays.php)}';

    protected $description = 'Terapkan hari libur nasional & cuti bersama (SKB 3 Menteri) ke kalender kerja';

    public function handle(): int
    {
        $years = $this->argument('year') ?: array_keys(WorkCalendar::nationalHolidayData());

        foreach ($years as $year) {
            $result = WorkCalendar::syncNationalHolidays((int) $year);

            if (! $result) {
                $this->warn("Data libur nasional {$year} belum tersedia. Tambahkan di database/data/national_holidays.php sesuai SKB 3 Menteri.");

                continue;
            }

            $this->info("Kalender {$year}: {$result['total']} libur nasional & cuti bersama diterapkan ({$result['on_workdays']} jatuh pada hari kerja).");
            $this->line("  Sumber: {$result['source']}");
        }

        return self::SUCCESS;
    }
}
