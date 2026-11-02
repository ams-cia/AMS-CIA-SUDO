<?php

namespace App\Services\Summary;

/**
 * Peringkas ekstraktif (tanpa model AI): memilih kalimat terpenting dari sebuah teks berdasarkan
 * kata kunci yang paling sering muncul, dan menarik angka penting (nominal, persentase, tanggal).
 * Hasilnya selalu berupa kutipan dari teks asli — tidak ada kalimat yang dikarang.
 */
class ExtractiveSummarizer
{
    /** Kata umum Bahasa Indonesia / Inggris yang tidak dihitung sebagai kata kunci. */
    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'pada', 'untuk', 'dengan', 'atau', 'ini', 'itu', 'adalah', 'oleh', 'dalam', 'tidak',
        'akan', 'telah', 'sudah', 'belum', 'juga', 'karena', 'sebagai', 'atas', 'bahwa', 'agar', 'serta', 'maupun', 'namun',
        'tetapi', 'saat', 'setelah', 'sebelum', 'antara', 'secara', 'dapat', 'harus', 'masih', 'hanya', 'lebih', 'kepada',
        'terhadap', 'tersebut', 'yaitu', 'yakni', 'sehingga', 'maka', 'jika', 'bila', 'apabila', 'ada', 'adanya', 'hal',
        'para', 'bagi', 'per', 'tiap', 'setiap', 'sesuai', 'seperti', 'lain', 'lainnya', 'sama', 'baik', 'saja', 'pun',
        'the', 'and', 'of', 'to', 'in', 'for', 'is', 'on', 'with', 'by', 'as', 'at', 'an', 'be', 'are', 'was', 'or', 'that', 'this',
    ];

    private const MONTHS = 'januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember|jan|feb|mar|apr|jun|jul|agu|agt|sep|okt|nov|des';

    /**
     * Kalimat inti teks, dalam urutan aslinya.
     *
     * @return array<int, string>
     */
    public function keySentences(string $text, int $limit): array
    {
        $sentences = $this->sentences($text);
        if (count($sentences) <= $limit) {
            return $sentences;
        }

        // Bobot kata = seberapa sering kata kunci itu muncul di seluruh teks
        $frequency = array_count_values($this->keywords(implode(' ', $sentences)));
        $scores = [];
        foreach ($sentences as $index => $sentence) {
            $words = $this->keywords($sentence);
            if ($words === []) {
                $scores[$index] = 0;

                continue;
            }
            $score = array_sum(array_map(fn ($word) => $frequency[$word] ?? 0, $words)) / sqrt(count($words));
            // Kalimat yang memuat angka (nominal, jumlah sampel, tanggal) dan kalimat pembuka lebih informatif
            if (preg_match('/\d/', $sentence)) {
                $score *= 1.25;
            }
            if ($index === 0) {
                $score *= 1.15;
            }
            $scores[$index] = $score;
        }

        arsort($scores);
        $chosen = array_slice(array_keys($scores), 0, $limit);
        sort($chosen);

        return array_map(fn ($index) => $sentences[$index], $chosen);
    }

    /**
     * Angka penting yang disebut dalam teks: nominal rupiah, persentase, dan tanggal.
     *
     * @return array<int, string>
     */
    public function figures(string $text, int $limit = 8): array
    {
        $patterns = [
            '/\bRp\.?\s?\d[\d.,]*(?:\s?(?:ribu|juta|miliar|milyar|triliun|rb|jt|M|T)\b)?/iu',
            '/\b\d[\d.,]*\s?(?:%|persen\b)/iu',
            '/\b\d{1,2}\s(?:'.self::MONTHS.')\.?\s\d{4}\b/iu',
            '/\b\d{1,2}[\/-]\d{1,2}[\/-]\d{2,4}\b/u',
        ];

        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [$value, $offset]) {
                    $found[$offset] = trim(rtrim(trim($value), '.,'));
                }
            }
        }
        ksort($found);

        return array_slice(array_values(array_unique($found)), 0, $limit);
    }

    /**
     * Pecah teks menjadi kalimat (baris baru dan tanda akhir kalimat); potongan yang terlalu pendek dibuang.
     *
     * @return array<int, string>
     */
    public function sentences(string $text): array
    {
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', str_replace("\r", '', $text));
        $parts = preg_split('/\n+|(?<=[.!?])\s+(?=[\p{Lu}\d"(-])/u', (string) $text) ?: [];

        $sentences = [];
        foreach ($parts as $part) {
            $part = trim($part, " \t-•*·");
            if (mb_strlen($part) >= 15 && preg_match('/\p{L}{3,}/u', $part)) {
                $sentences[] = mb_strlen($part) > 400 ? rtrim(mb_substr($part, 0, 397)).'…' : $part;
            }
        }

        return array_values(array_unique($sentences));
    }

    /** @return array<int, string> */
    private function keywords(string $text): array
    {
        preg_match_all('/\p{L}{3,}/u', mb_strtolower($text), $matches);

        return array_values(array_diff($matches[0], self::STOPWORDS));
    }
}
