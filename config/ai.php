<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ringkasan otomatis KKP
    |--------------------------------------------------------------------------
    |
    | driver "extractive" = peringkas bawaan aplikasi (tanpa server AI, tanpa internet):
    | memilih kalimat & angka terpenting dari uraian dan isi lampiran.
    | Driver AI lokal (model bahasa di server sendiri) disiapkan terpisah, lihat
    | docs/Kerangka AI Summary KKP - AI Lokal.pdf.
    |
    */

    'summary' => [
        'driver' => env('AI_SUMMARY_DRIVER', 'extractive'),

        // Jumlah kalimat inti yang diambil
        'sentences_per_field' => 2,
        'sentences_per_file' => 3,

        // Batas pembacaan lampiran
        'max_file_chars' => 200000,   // teks per file yang dianalisis
        'max_sheet_rows' => 2000,     // baris per sheet Excel / CSV
        'max_sheets' => 5,
    ],

];
