<?php

namespace App\Support;

/**
 * Mengurai teks bagian SPT (Menimbang, Memperhatikan, Untuk) yang diketik
 * bebas di form menjadi struktur untuk dirender sesuai template resmi.
 */
class SptText
{
    /** Penanda butir di awal baris: "1.", "1)", "a.", "b)", "-", "•" */
    private const MARKER = '/^\s*(?:(?:\d{1,2}|[a-zA-Z])[.)]|[-•])\s+/u';

    /**
     * @return array{list: bool, items: array<int, string|null>}
     *                                                           items berisi teks per butir/paragraf; null = baris kosong (jarak paragraf)
     */
    public static function parse(?string $text): array
    {
        $lines = preg_split('/\R/u', trim(str_replace("\r\n", "\n", (string) $text)));
        $lines = array_map('trim', $lines ?: []);
        $filled = array_values(array_filter($lines, fn ($line) => $line !== ''));

        // Satu butir saja (mis. "1. Undang-Undang ...") ditulis sebagai paragraf tanpa nomor
        if (count($filled) === 1) {
            return ['list' => false, 'items' => [preg_replace(self::MARKER, '', $filled[0], 1)]];
        }

        $isList = count($filled) >= 2
            && count(array_filter($filled, fn ($line) => preg_match(self::MARKER, $line))) === count($filled);

        if ($isList) {
            return [
                'list' => true,
                'items' => array_map(fn ($line) => preg_replace(self::MARKER, '', $line, 1), $filled),
            ];
        }

        // Paragraf biasa: pertahankan satu baris kosong sebagai jarak antarparagraf
        $items = [];
        foreach ($lines as $line) {
            if ($line === '') {
                if ($items !== [] && end($items) !== null) {
                    $items[] = null;
                }

                continue;
            }
            $items[] = $line;
        }

        return ['list' => false, 'items' => $items];
    }

    /** Istilah asing yang dicetak miring pada dokumen (sesuai template, mis. DA-002SPT). */
    public const ITALIC_TERMS = [
        'internal control',
        'good corporate governance',
        'risk based audit',
    ];

    /**
     * HTML aman untuk satu butir/paragraf: teks di-escape, istilah asing dibungkus <em>.
     * Teks yang tampil tidak berubah, sehingga posisi komentar review tetap sama.
     */
    public static function inline(string $text): string
    {
        $html = e($text);
        $pattern = '/\b(?:'.implode('|', array_map(fn ($term) => preg_quote($term, '/'), self::ITALIC_TERMS)).')\b/iu';

        return preg_replace($pattern, '<em>$0</em>', $html);
    }

    /** Penanda huruf: 0 -> "a.", 1 -> "b.", ... */
    public static function letter(int $index): string
    {
        return chr(ord('a') + ($index % 26)).'.';
    }
}
