<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;

class WorkCalendar extends Model
{
    public const WORKING = 'WORKING';

    public const WEEKEND = 'WEEKEND';

    public const HOLIDAY = 'HOLIDAY';

    public const COMPANY_HOLIDAY = 'COMPANY_HOLIDAY';

    /** Label, warna, dan keterangan default tiap status. */
    public const STATUSES = [
        self::WORKING => ['label' => 'Hari Kerja', 'short' => 'Kerja', 'description' => 'Hari Kerja'],
        self::WEEKEND => ['label' => 'Akhir Pekan', 'short' => 'Weekend', 'description' => 'Weekend'],
        self::HOLIDAY => ['label' => 'Libur Nasional / Cuti Bersama', 'short' => 'Libur', 'description' => 'Libur Nasional'],
        self::COMPANY_HOLIDAY => ['label' => 'Libur Khusus Perusahaan', 'short' => 'Libur Perusahaan', 'description' => 'Libur Khusus Perusahaan'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'year' => 'integer',
        ];
    }

    public function isWorking(): bool
    {
        return $this->status === self::WORKING;
    }

    /** Status bawaan tanggal berdasarkan harinya (Senin–Jumat kerja, Sabtu–Minggu weekend). */
    public static function defaultStatusFor(CarbonImmutable $date): string
    {
        return $date->isWeekend() ? self::WEEKEND : self::WORKING;
    }

    public static function dayNameFor(CarbonImmutable $date): string
    {
        return $date->locale('id')->dayName;
    }

    public static function hasYear(int $year): bool
    {
        return static::where('year', $year)->exists();
    }

    /**
     * Data libur nasional & cuti bersama (SKB 3 Menteri) per tahun.
     *
     * @return array<int, array{source: string, holidays: array, joint_leave: array}>
     */
    public static function nationalHolidayData(): array
    {
        return require database_path('data/national_holidays.php');
    }

    /** @return array{source: string, holidays: array, joint_leave: array}|null */
    public static function nationalHolidaysFor(int $year): ?array
    {
        return static::nationalHolidayData()[$year] ?? null;
    }

    /**
     * Terapkan libur nasional & cuti bersama resmi ke kalender tahun tersebut
     * (kalender dibuat dulu bila belum ada). Tanggal lain tidak diubah.
     *
     * @return array{source: string, total: int, on_workdays: int}|null null = data SKB tahun itu belum tersedia
     */
    public static function syncNationalHolidays(int $year): ?array
    {
        $data = static::nationalHolidaysFor($year);

        if (! $data) {
            return null;
        }

        static::generateYear($year);

        $entries = array_merge($data['holidays'], $data['joint_leave']);
        $onWorkdays = 0;

        foreach ($entries as [$date, $description]) {
            if (! CarbonImmutable::parse($date)->isWeekend()) {
                $onWorkdays++;
            }

            static::whereDate('date', $date)->update([
                'status' => self::HOLIDAY,
                'description' => $description,
                'updated_at' => now(),
            ]);
        }

        return ['source' => $data['source'], 'total' => count($entries), 'on_workdays' => $onWorkdays];
    }

    /**
     * Buat kalender 1 Januari – 31 Desember. Tanggal yang sudah ada tidak diubah
     * (hari libur yang sudah diatur tetap aman), kecuali $reset = true.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public static function generateYear(int $year, bool $reset = false): array
    {
        $existing = static::where('year', $year)->pluck('date')
            ->mapWithKeys(fn ($date) => [$date->toDateString() => true]);

        $rows = [];
        $now = now();
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach (CarbonPeriod::create("{$year}-01-01", "{$year}-12-31") as $day) {
            $date = CarbonImmutable::parse($day);
            $status = static::defaultStatusFor($date);
            $attributes = [
                'year' => $year,
                'day_name' => static::dayNameFor($date),
                'status' => $status,
                'description' => self::STATUSES[$status]['description'],
            ];

            if (isset($existing[$date->toDateString()])) {
                if ($reset) {
                    static::whereDate('date', $date)->update($attributes + ['updated_at' => $now]);
                    $result['updated']++;
                } else {
                    $result['skipped']++;
                }

                continue;
            }

            $rows[] = ['date' => $date->toDateString()] + $attributes + ['created_at' => $now, 'updated_at' => $now];
            $result['created']++;
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            static::insert($chunk);
        }

        return $result;
    }
}
