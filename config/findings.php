<?php

/**
 * Master data pilihan pada form Temuan Audit (DTS).
 * Ubah daftar di bawah untuk menyesuaikan kategori yang berlaku; data temuan menyimpan teks pilihan apa adanya.
 */
return [
    /** Audit Funding — sumber pendanaan audit. */
    'audit_funding' => [
        'RKAP Internal Audit Group',
        'RKAP Divisi',
        'Anggaran Korporat (Direksi)',
        'Pendanaan Eksternal (Holding / Pemegang Saham)',
        'Tanpa Biaya (Non-Budget)',
    ],

    /** Klasifikasi Temuan (menggantikan field Proses). */
    'classifications' => [
        'Kelemahan Sistem Pengendalian Intern',
        'Ketidakpatuhan terhadap Ketentuan / SOP',
        'Kerugian Perusahaan',
        'Potensi Kerugian Perusahaan',
        'Kekurangan Penerimaan / Pendapatan',
        'Ketidakhematan / Pemborosan',
        'Ketidakefisienan',
        'Ketidakefektifan',
        'Administrasi',
    ],

    /** Field tambahan setelah Klasifikasi Temuan — nama & fungsi menyesuaikan kebutuhan proses bisnis. */
    'additional_field' => [
        'label' => 'Field Tambahan',
        'placeholder' => 'Keterangan tambahan temuan (nama & fungsi field menunggu ketetapan proses bisnis).',
    ],
];
