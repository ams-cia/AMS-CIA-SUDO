<?php

namespace App\Support\Formats;

/** Pengaturan halaman format: ukuran kertas, orientasi, margin (mm), kop & kaki halaman, jenis & ukuran huruf. */
final class PageSetup
{
    /** Ukuran kertas potret: lebar × tinggi (mm). */
    public const PAPERS = ['A4' => [210, 297], 'A5' => [148, 210], 'F4' => [215, 330], 'Letter' => [215.9, 279.4], 'Legal' => [215.9, 355.6]];

    public const FONTS = [
        'Arial' => 'Arial, "Liberation Sans", Helvetica, sans-serif',
        'Calibri' => 'Calibri, Carlito, "Segoe UI", Arial, sans-serif',
        'Aptos' => 'Aptos, Calibri, Carlito, "Segoe UI", Arial, sans-serif',
        'Tahoma' => 'Tahoma, Verdana, Arial, sans-serif',
        'Verdana' => 'Verdana, Tahoma, Arial, sans-serif',
        'Times New Roman' => '"Times New Roman", "Liberation Serif", Times, serif',
        'Cambria' => 'Cambria, Caladea, Georgia, serif',
        'Georgia' => 'Georgia, "Times New Roman", serif',
        'Courier New' => '"Courier New", "Liberation Mono", monospace',
    ];

    public const ORIENTATIONS = ['portrait', 'landscape'];

    /** Rapikan pengaturan dari form: nilai di luar batas / tidak dikenal kembali ke bawaan. */
    public static function clean(array $input, FormatType $type): array
    {
        $base = $type->defaults();
        $partDefaults = $base['parts'] ?? [];
        unset($base['parts']);
        $settings = self::page($input, $base);
        foreach (array_keys($type->parts()) as $part) {
            if (count($type->parts()) < 2) {
                break;
            }
            $raw = is_array($input['parts'][$part] ?? null) ? $input['parts'][$part] : [];
            $specific = array_filter([
                'orientation' => in_array($raw['orientation'] ?? null, self::ORIENTATIONS, true) ? $raw['orientation'] : null,
                'header' => in_array($raw['header'] ?? null, ['all', 'first', 'none'], true) ? $raw['header'] : null,
                'footer' => in_array($raw['footer'] ?? null, ['all', 'none'], true) ? $raw['footer'] : null,
                'restart' => filter_var($raw['restart'] ?? false, FILTER_VALIDATE_BOOL) ?: null,
            ], fn ($value) => $value !== null);
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                if (is_numeric($raw['margin'][$side] ?? null)) {
                    $specific['margin'][$side] = self::number($raw['margin'][$side], 0, 120, $partDefaults[$part]['margin'][$side] ?? $settings['margin'][$side]);
                }
            }
            if ($specific !== []) {
                $settings['parts'][$part] = $specific;
            }
        }

        return $settings;
    }

    private static function page(array $input, array $base): array
    {
        $pick = fn (string $key, array $options) => in_array($input[$key] ?? null, $options, true) ? $input[$key] : $base[$key];

        return [
            'paper' => $pick('paper', array_keys(self::PAPERS)),
            'orientation' => $pick('orientation', self::ORIENTATIONS),
            'margin' => collect(['top', 'right', 'bottom', 'left'])->mapWithKeys(fn ($side) => [$side => self::number($input['margin'][$side] ?? null, 0, 120, $base['margin'][$side])])->all(),
            'header_top' => self::number($input['header_top'] ?? null, 0, 100, $base['header_top']),
            'footer_bottom' => self::number($input['footer_bottom'] ?? null, 0, 100, $base['footer_bottom']),
            'header' => $pick('header', ['all', 'first', 'none']),
            'footer' => $pick('footer', ['all', 'none']),
            'font' => $pick('font', array_keys(self::FONTS)),
            'size' => self::number($input['size'] ?? null, 5, 36, $base['size']),
            'line' => self::number($input['line'] ?? null, 0.8, 4, $base['line']),
        ];
    }

    private static function number(mixed $value, float $min, float $max, float $default): float
    {
        return is_numeric($value) ? round(min($max, max($min, (float) $value)), 2) : $default;
    }

    /** @return array{0: float, 1: float} lebar × tinggi kertas (mm) sesuai orientasi */
    public static function size(array $page): array
    {
        [$width, $height] = self::PAPERS[$page['paper']] ?? self::PAPERS['A4'];

        return $page['orientation'] === 'landscape' ? [$height, $width] : [$width, $height];
    }

    public static function font(array $page): string
    {
        return self::FONTS[$page['font']] ?? self::FONTS['Arial'];
    }
}
