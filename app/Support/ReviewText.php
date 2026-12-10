<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** Teks ringkas pada ruang kerja review (KKP, DTS, Laporan): tanggal, nominal, persentase & nomor dokumen dapat diklik. */
class ReviewText
{
    /** Teks lebih panjang dari ini dilipat (tombol "Selengkapnya"). */
    public const FOLD = 420;

    private const MONTHS = 'Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember|Jan|Feb|Mar|Apr|Jun|Jul|Agt|Agu|Sep|Sept|Okt|Nov|Des';

    /**
     * Teks polos (di-escape) dengan sorotan kuning pada data penting. Setiap sorotan [data-rvw-cite] bila diklik
     * ditunjukkan letaknya pada dokumen (resources/js/review-workspace.js).
     */
    public static function cites(?string $text): HtmlString
    {
        $pattern = '~((?:\b\d{1,2}\s+)?\b(?:'.self::MONTHS.')\s+\d{4}\b'
            .'|\b\d{1,2}[/-]\d{1,2}[/-]\d{4}\b'
            .'|\bRp\.?\s?\d[\d.,]*\d(?:\s?(?:ribu|juta|miliar|milyar|triliun)\b)?'
            .'|\b\d+(?:[.,]\d+)?\s?%'
            .'|\b[A-Z]{2,}[\w-]*/[\w./-]*\d{2,})~u';
        $parts = preg_split($pattern, (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [(string) $text];

        return new HtmlString(collect($parts)->map(fn (string $part, int $i) => $i % 2
            ? '<mark class="rvw-cite" data-rvw-cite title="Tunjukkan di dokumen">'.e($part).'</mark>'
            : e($part))->implode(''));
    }

    /** Teks polos dari isian biasa / rich text, baris kosong beruntun dirapatkan. */
    public static function plain(?string $value): string
    {
        // Gambar / chart yang ditempel tidak punya teks — tampilkan penanda agar isian tidak terbaca "Belum diisi"
        $text = RichText::isHtml($value)
            ? RichText::plain(preg_replace('~<img\b[^>]*>~i', ' [Gambar / chart] ', (string) $value))
            : (string) $value;

        return trim(preg_replace('~\n\s*\n(?:\s*\n)+~', "\n\n", str_replace("\r", '', $text)));
    }
}
