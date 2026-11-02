<?php

namespace App\Services;

use App\Models\WorkCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Menghitung N hari kerja dari tanggal mulai berdasarkan kalender kerja di database.
 * Hanya tanggal berstatus WORKING yang dihitung; tanggal mulai dihitung sebagai
 * hari kerja ke-1 bila berstatus WORKING. Pergantian tahun ditangani otomatis.
 */
class WorkDayCalculator
{
    /** Batas pengaman agar perhitungan tidak berjalan tanpa akhir. */
    public const MAX_WORK_DAYS = 1000;

    /**
     * @return array{
     *     start_date: CarbonImmutable,
     *     work_days: int,
     *     end_date: CarbonImmutable,
     *     calendar_days: int,
     *     details: array<int, array{date: CarbonImmutable, day_name: string, status: string, description: ?string, counter: ?int}>,
     *     skipped: array<int, array{date: CarbonImmutable, day_name: string, status: string, description: ?string, counter: ?int}>,
     *     summary: array<string, int>
     * }
     */
    public function calculate(CarbonInterface|string $startDate, int $workDays): array
    {
        if ($workDays < 1 || $workDays > self::MAX_WORK_DAYS) {
            throw new InvalidArgumentException('Jumlah hari kerja harus antara 1 dan '.self::MAX_WORK_DAYS.'.');
        }

        $date = CarbonImmutable::parse($startDate)->startOfDay();
        $start = $date;
        $counted = 0;
        $details = [];
        $calendar = [];

        while ($counted < $workDays) {
            $key = $date->toDateString();

            if (! array_key_exists($key, $calendar)) {
                // Muat kalender per blok (perkiraan 2x sisa hari kerja + cadangan libur panjang)
                $calendar = $this->loadRange($date, $date->addDays(($workDays - $counted) * 2 + 45));
            }

            $day = $calendar[$key] ?? throw new CalendarNotAvailableException($date->year);

            $counter = null;
            if ($day->status === WorkCalendar::WORKING) {
                $counter = ++$counted;
            }

            $details[] = [
                'date' => $date,
                'day_name' => $day->day_name,
                'status' => $day->status,
                'description' => $day->description,
                'counter' => $counter,
            ];

            if ($counted < $workDays) {
                $date = $date->addDay();
            }
        }

        $summary = array_fill_keys(array_keys(WorkCalendar::STATUSES), 0);
        foreach ($details as $detail) {
            $summary[$detail['status']]++;
        }

        return [
            'start_date' => $start,
            'work_days' => $workDays,
            'end_date' => $date,
            'calendar_days' => count($details),
            'details' => $details,
            'skipped' => array_values(array_filter($details, fn ($d) => $d['counter'] === null)),
            'summary' => $summary,
        ];
    }

    /** Tanggal selesai saja (untuk form SPT). */
    public function endDate(CarbonInterface|string $startDate, int $workDays): CarbonImmutable
    {
        return $this->calculate($startDate, $workDays)['end_date'];
    }

    /**
     * Jumlah hari kerja antara dua tanggal (inklusif) — dipakai saat tanggal selesai diubah manual.
     *
     * @return array{work_days: int, calendar_days: int, weekend_count: int, holiday_count: int}
     */
    public function countBetween(CarbonInterface|string $startDate, CarbonInterface|string $endDate): array
    {
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            throw new InvalidArgumentException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $calendar = $this->loadRange($start, $end);
        $counts = ['work_days' => 0, 'calendar_days' => 0, 'weekend_count' => 0, 'holiday_count' => 0];

        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $day = $calendar[$date->toDateString()] ?? throw new CalendarNotAvailableException($date->year);
            $counts['calendar_days']++;
            match ($day->status) {
                WorkCalendar::WORKING => $counts['work_days']++,
                WorkCalendar::WEEKEND => $counts['weekend_count']++,
                default => $counts['holiday_count']++,
            };
        }

        return $counts;
    }

    /**
     * @return array<string, WorkCalendar>
     */
    private function loadRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return WorkCalendar::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get(['date', 'day_name', 'status', 'description'])
            ->mapWithKeys(fn (WorkCalendar $day) => [$day->date->toDateString() => $day])
            ->all();
    }
}
