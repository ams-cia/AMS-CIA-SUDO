<?php

namespace App\Support\Risk;

use App\Models\RiskLevel;

/**
 * Class Tailwind untuk Risk Level, efektivitas kontrol, dan status mitigasi
 * (resources/views/risk-assessments/partials/palette.blade.php).
 */
class RiskPalette
{
    private static ?array $palette = null;

    /**
     * Gaya satu Risk Level berdasarkan namanya.
     *
     * @return array{cell: string, badge: string, dot: string, circle: string, card: string, text: string, legend: string}
     */
    public static function level(?string $name): array
    {
        $color = RiskLevel::map()[$name]['color'] ?? 'gray';

        return static::palette()['colors'][$color] ?? static::palette()['colors']['gray'];
    }

    /**
     * Gaya seluruh level (nama level => class), untuk JavaScript.
     *
     * @return array<string, array<string, string>>
     */
    public static function levels(): array
    {
        return array_map(fn (array $level) => static::palette()['colors'][$level['color']] ?? static::palette()['colors']['gray'], RiskLevel::map());
    }

    public static function effectiveness(?string $value): string
    {
        return static::palette()['effectiveness'][$value] ?? 'text-gray-600';
    }

    public static function status(?string $value): string
    {
        return static::palette()['statuses'][$value] ?? static::palette()['statuses']['Open'];
    }

    private static function palette(): array
    {
        return self::$palette ??= require resource_path('views/risk-assessments/partials/palette.blade.php');
    }
}
