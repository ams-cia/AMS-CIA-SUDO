<?php

/*
|--------------------------------------------------------------------------
| Progress Keseluruhan Annual Audit
|--------------------------------------------------------------------------
|
| Tahapan audit beserta bobotnya. Urutan di sini adalah urutan tampil.
|
|   Hasil Progress tahap   = Bobot × Penilaian ÷ 100
|   Progress Keseluruhan   = Σ (Bobot × Penilaian ÷ 100)
|
| Penilaian tiap tahap (0–100) diisi Admin pada side panel Annual Audit.
| TOTAL BOBOT HARUS 100. Bila bobot diubah dan jumlahnya bukan 100,
| aplikasi menolak menghitung progress dan menampilkan pesan kesalahan.
|
*/

return [

    'stages' => [
        'spt' => ['label' => 'Surat Perintah Tugas', 'weight' => 10],
        'audit_program' => ['label' => 'Audit Program', 'weight' => 20],
        'kkp' => ['label' => 'Kertas Kerja Pemeriksaan', 'weight' => 20],
        'dts' => ['label' => 'Daftar Temuan Sementara', 'weight' => 25],
        'lhp' => ['label' => 'Laporan Hasil Pemeriksaan', 'weight' => 15],
        'executive_summary' => ['label' => 'Executive Summary', 'weight' => 5],
        'batl' => ['label' => 'Berita Acara Tindak Lanjut', 'weight' => 5],
    ],

];
