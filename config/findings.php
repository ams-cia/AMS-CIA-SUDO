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

    /**
     * Klasifikasi Temuan sesuai template DTS revisi (Compliance / Process / Technology / People).
     * Temuan lama dengan klasifikasi sebelumnya tetap valid saat diubah (nilai tersimpan ikut menjadi pilihan).
     */
    'classifications' => [
        'Compliance',
        'Process',
        'Technology',
        'People',
    ],

    /** Field tambahan setelah Klasifikasi Temuan — nama & fungsi menyesuaikan kebutuhan proses bisnis. */
    'additional_field' => [
        'label' => 'Field Tambahan',
        'placeholder' => 'Keterangan tambahan temuan (nama & fungsi field menunggu ketetapan proses bisnis).',
    ],
];
