<?php

namespace App\Support\Risk;

use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use Illuminate\Support\Collection;

/**
 * Perhitungan dashboard Risk Assessment: ringkasan per level, heatmap, dan ranking divisi.
 */
class RiskStatistics
{
    /** Indikator ranking divisi yang dapat dipilih. */
    public const RANK_BY = [
        'total_score' => 'Total Risk Score',
        'average' => 'Average Risk Score',
        'count' => 'Jumlah Risiko',
    ];

    /** Kunci kelompok untuk risiko yang belum memiliki divisi. */
    public const NO_DIVISION = 'none';

    /**
     * @param  Collection<int, RiskAssessment>  $risks
     * @return array<string, int> nama level => jumlah risiko (tertinggi lebih dulu)
     */
    public static function levelCounts(Collection $risks): array
    {
        $counts = array_fill_keys(RiskLevel::names(), 0);

        foreach ($risks as $risk) {
            if (isset($counts[$risk->risk_level])) {
                $counts[$risk->risk_level]++;
            }
        }

        return $counts;
    }

    /**
     * Jumlah risiko per sel matriks: [likelihood][impact] => jumlah.
     *
     * @param  Collection<int, RiskAssessment>  $risks
     * @return array<int, array<int, int>>
     */
    public static function heatmap(Collection $risks): array
    {
        $heatmap = [];

        foreach ($risks as $risk) {
            $heatmap[$risk->likelihood][$risk->impact] = ($heatmap[$risk->likelihood][$risk->impact] ?? 0) + 1;
        }

        return $heatmap;
    }

    /**
     * Ranking divisi dari risiko tertinggi ke terendah. Setiap divisi membawa seluruh indikator:
     * jumlah risiko, total skor, rata-rata skor, dan jumlah risiko per level.
     *
     * @param  Collection<int, RiskAssessment>  $risks
     * @return array<int, array{rank: int, key: string, name: string, code: ?string, count: int, total_score: int, average: float, levels: array<string, int>}>
     */
    public static function ranking(Collection $risks, string $rankBy = 'total_score'): array
    {
        $rankBy = array_key_exists($rankBy, self::RANK_BY) ? $rankBy : 'total_score';

        $rows = $risks
            ->groupBy(fn (RiskAssessment $risk) => $risk->department_id ?: self::NO_DIVISION)
            ->map(function (Collection $group, $key) {
                $first = $group->first();

                return [
                    'key' => (string) $key,
                    'name' => $first->department?->name ?? 'Belum ditetapkan',
                    'code' => $first->department?->code,
                    'count' => $group->count(),
                    'total_score' => (int) $group->sum('risk_score'),
                    'average' => round((float) $group->avg('risk_score'), 2),
                    'levels' => static::levelCounts($group),
                ];
            })
            ->sort(fn (array $a, array $b) => [$b[$rankBy], $b['total_score'], $a['name']] <=> [$a[$rankBy], $a['total_score'], $b['name']])
            ->values();

        return $rows->map(fn (array $row, int $index) => ['rank' => $index + 1] + $row)->all();
    }
}
