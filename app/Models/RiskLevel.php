<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Master Risk Level: rentang skor (Likelihood × Impact) per tingkat risiko.
 * Diurutkan dari tingkat tertinggi (sort_order 1) ke terendah.
 */
class RiskLevel extends Model
{
    /** Skor maksimum matriks 5×5. */
    public const MAX_SCORE = 25;

    private const CACHE_KEY = 'risk.levels';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'min_score' => 'integer',
            'max_score' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $flush = fn () => app()->forgetInstance(self::CACHE_KEY);

        static::saved($flush);
        static::deleted($flush);
    }

    /** Seluruh level, tertinggi lebih dulu (dimuat sekali per request). */
    public static function ordered(): Collection
    {
        if (! app()->bound(self::CACHE_KEY)) {
            app()->instance(self::CACHE_KEY, static::query()->orderBy('sort_order')->get());
        }

        return app(self::CACHE_KEY);
    }

    /** @return array<int, string> */
    public static function names(): array
    {
        return static::ordered()->pluck('name')->all();
    }

    /**
     * Bentuk ringkas untuk view & JavaScript: nama => [min, max, color].
     *
     * @return array<string, array{min: int, max: int, color: string}>
     */
    public static function map(): array
    {
        return static::ordered()->mapWithKeys(fn (RiskLevel $level) => [
            $level->name => ['min' => $level->min_score, 'max' => $level->max_score, 'color' => $level->color],
        ])->all();
    }

    public static function nameForScore(int $score): string
    {
        $levels = static::ordered();

        return $levels->first(fn (RiskLevel $level) => $score >= $level->min_score && $score <= $level->max_score)?->name
            ?? $levels->last()?->name
            ?? 'Low';
    }
}
