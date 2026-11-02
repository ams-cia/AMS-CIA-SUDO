<?php

/**
 * Struktur organisasi PT Citilink Indonesia: Direktorat → Group Divisi (daftar distribusi manual).
 * units: Group Divisi awal (tabel departments)
 *   code     : kode organisasi (dipakai pula pada penomoran surat, mis. CITILINK/JKTDZQG/ST-...)
 *   position : pejabat / pimpinan unit (default PIC auditee)
 *   name     : nama Group Divisi / auditee
 * Perubahan struktur setelahnya (ganti kode, pemekaran, peleburan, pindah direktorat, nonaktif/aktif kembali)
 * dicatat lewat menu Perubahan Struktur, bukan di file ini.
 */
return [
    'units' => [
        ['no' => 1, 'code' => 'JKTDZQG', 'position' => 'President & CEO', 'name' => 'President & CEO Office', 'manual_type' => 'Soft Copy'],
        ['no' => 2, 'code' => 'JKTDFQG', 'position' => 'Director of Finance', 'name' => 'Finance Directorate', 'manual_type' => 'Soft Copy'],
        ['no' => 3, 'code' => 'JKTDEQG', 'position' => 'Director of Maintenance', 'name' => 'Maintenance Directorate', 'manual_type' => 'Soft Copy'],
        ['no' => 4, 'code' => 'JKTDOQG', 'position' => 'Director of Operations', 'name' => 'Operations Directorate', 'manual_type' => 'Soft Copy'],
        ['no' => 5, 'code' => 'JKTDIQG', 'position' => 'Director of Human Capital', 'name' => 'Human Capital Directorate', 'manual_type' => 'Soft Copy'],
        ['no' => 6, 'code' => 'JKTDNQG', 'position' => 'Director Of Commercial', 'name' => 'Commercial Directorate', 'manual_type' => 'Soft Copy'],
        ['no' => 7, 'code' => 'JKTDAQG', 'position' => 'Internal Audit Group Head', 'name' => 'Internal Audit Group', 'manual_type' => 'Soft Copy'],
        ['no' => 8, 'code' => 'JKTDBQG', 'position' => 'Corporate Strategy Group Head', 'name' => 'Corporate Strategy Group', 'manual_type' => 'Soft Copy'],
        ['no' => 9, 'code' => 'JKTDSQG', 'position' => 'Corporate Secretary & CSR Group Head', 'name' => 'Corporate Secretary & CSR Group', 'manual_type' => 'Soft Copy'],
        ['no' => 10, 'code' => 'JKTDVQG', 'position' => 'Corp Safety, Sec & Quality Group Head', 'name' => 'Corp Safety, Sec & Quality Group', 'manual_type' => 'Soft Copy'],
        ['no' => 11, 'code' => 'JKTIBQG', 'position' => 'Business Support Group Head', 'name' => 'Business Support Group', 'manual_type' => 'Soft Copy'],
        ['no' => 12, 'code' => 'JKTIDQG', 'position' => 'Human Capital Management Group Head', 'name' => 'Human Capital Management Group', 'manual_type' => 'Soft Copy'],
        ['no' => 13, 'code' => 'JKTIGQG', 'position' => 'Corporate Legal & Compliance Group Head', 'name' => 'Corporate Legal & Compliance Group', 'manual_type' => 'Soft Copy'],
        ['no' => 14, 'code' => 'JKTIXQG', 'position' => 'Information Technology Group Head', 'name' => 'Information Technology Group', 'manual_type' => 'Soft Copy'],
        ['no' => 15, 'code' => 'JKTMEQG', 'position' => 'Aircraft Engineering Group Head', 'name' => 'Aircraft Engineering Group', 'manual_type' => 'Soft Copy'],
        ['no' => 16, 'code' => 'JKTMHQG', 'position' => 'Aircraft Asset Management Group Head', 'name' => 'Aircraft Asset Management Group', 'manual_type' => 'Soft Copy'],
        ['no' => 17, 'code' => 'JKTMMQG', 'position' => 'Aircraft Maintenance Group Head', 'name' => 'Aircraft Maintenance Group', 'manual_type' => 'Soft Copy'],
        ['no' => 18, 'code' => 'JKTMQQG', 'position' => 'Aircraft Airworthiness Group Head', 'name' => 'Aircraft Airworthiness Group', 'manual_type' => 'Soft Copy'],
        ['no' => 19, 'code' => 'JKTNCQG', 'position' => 'Customer Care Group Head', 'name' => 'Customer Care Group', 'manual_type' => 'Soft Copy'],
        ['no' => 20, 'code' => 'JKTNDQG', 'position' => 'Sales & Distribution Group Head', 'name' => 'Sales & Distribution Group', 'manual_type' => 'Soft Copy'],
        ['no' => 21, 'code' => 'JKTNGQG', 'position' => 'Cargo Group Head', 'name' => 'Cargo Group', 'manual_type' => 'Soft Copy'],
        ['no' => 22, 'code' => 'JKTNLQG', 'position' => 'Ancillary & Loyalty Group Head', 'name' => 'Ancillary & Loyalty Group', 'manual_type' => 'Soft Copy'],
        ['no' => 23, 'code' => 'JKTNMQG', 'position' => 'Marketing Group Head', 'name' => 'Marketing Group', 'manual_type' => 'Soft Copy'],
        ['no' => 24, 'code' => 'JKTNNQG', 'position' => 'Network Management Group Head', 'name' => 'Network Management Group', 'manual_type' => 'Soft Copy'],
        ['no' => 25, 'code' => 'JKTNZQG', 'position' => 'Revenue Management Group Head', 'name' => 'Revenue Management Group', 'manual_type' => 'Soft Copy'],
        ['no' => 26, 'code' => 'JKTOFQG', 'position' => 'Flight Operation Group Head', 'name' => 'Flight Operation Group', 'manual_type' => 'Soft Copy'],
        ['no' => 27, 'code' => 'JKTOGQG', 'position' => 'Ground Operation Group Head', 'name' => 'Ground Operation Group', 'manual_type' => 'Soft Copy'],
        ['no' => 28, 'code' => 'JKTOMQG', 'position' => 'Operation Control Group Head', 'name' => 'Operation Control Group', 'manual_type' => 'Soft Copy'],
        ['no' => 29, 'code' => 'JKTWAQG', 'position' => 'Accounting Group Head', 'name' => 'Accounting Group', 'manual_type' => 'Soft Copy'],
        ['no' => 30, 'code' => 'JKTWFQG', 'position' => 'Treasury Management Group Head', 'name' => 'Treasury Management Group', 'manual_type' => 'Soft Copy'],
        ['no' => 31, 'code' => 'JKTWLQG', 'position' => 'Financial Analysis Group Head', 'name' => 'Financial Analysis Group', 'manual_type' => 'Soft Copy'],
        ['no' => 32, 'code' => 'JKTWRQG', 'position' => 'Enterprise Risk Management Group Head', 'name' => 'Enterprise Risk Management Group', 'manual_type' => 'Soft Copy'],
    ],

    /**
     * Master Direktorat (tabel directorates), di atas Group Divisi.
     * legacy_unit: baris "... Directorate" lama di tabel departments yang digantikan direktorat ini
     * (baris lama dinonaktifkan; data yang menunjuk ke sana tetap utuh sampai ditautkan ulang).
     * DE belum ada di daftar kode dari Internal Audit; diambil dari data sistem sampai daftar lengkap diterima.
     */
    'directorates' => [
        ['no' => 1, 'code' => 'BOD', 'name' => 'Management', 'legacy_unit' => null],
        ['no' => 2, 'code' => 'DZ', 'name' => 'Direktur Utama', 'legacy_unit' => 'JKTDZQG'],
        ['no' => 3, 'code' => 'DN', 'name' => 'Direktur Niaga', 'legacy_unit' => 'JKTDNQG'],
        ['no' => 4, 'code' => 'DF', 'name' => 'Direktur Keuangan', 'legacy_unit' => 'JKTDFQG'],
        ['no' => 5, 'code' => 'DI', 'name' => 'Direktur Human Capital', 'legacy_unit' => 'JKTDIQG'],
        ['no' => 6, 'code' => 'DO', 'name' => 'Direktur Operasional', 'legacy_unit' => 'JKTDOQG'],
        ['no' => 7, 'code' => 'DE', 'name' => 'Maintenance Directorate', 'legacy_unit' => 'JKTDEQG'],
    ],

    /**
     * Direktorat tiap Group Divisi aktif (kode group => kode direktorat), dari daftar kode Internal Audit.
     * Group yang belum tercantum (JKTDAQG, JKTIGQG, JKTM*, JKTNNQG) menunggu daftar lengkap.
     */
    'unit_directorates' => [
        'JKTDBQG' => 'DZ', 'JKTDSQG' => 'DZ', 'JKTDVQG' => 'DZ',
        'JKTIBQG' => 'DI', 'JKTIDQG' => 'DI', 'JKTIXQG' => 'DI',
        'JKTNCQG' => 'DN', 'JKTNDQG' => 'DN', 'JKTNGQG' => 'DN', 'JKTNLQG' => 'DN', 'JKTNMQG' => 'DN', 'JKTNZQG' => 'DN',
        'JKTOFQG' => 'DO', 'JKTOGQG' => 'DO', 'JKTOMQG' => 'DO',
        'JKTWAQG' => 'DF', 'JKTWFQG' => 'DF', 'JKTWLQG' => 'DF', 'JKTWRQG' => 'DF',
    ],

    /** Kode departemen lama → kode unit Citilink (data yang sudah ada tetap tertaut). */
    'legacy_codes' => [
        'FLT-OPS' => 'JKTOFQG',
        'FO' => 'JKTOFQG',
        'MAINT' => 'JKTMMQG',
        'ENG' => 'JKTMEQG',
        'GND-HND' => 'JKTOGQG',
        'SAFE-QA' => 'JKTDVQG',
        'IA' => 'JKTDAQG',
        'FIN' => 'JKTWAQG',
        'IT' => 'JKTIXQG',
        'HR' => 'JKTIDQG',
        'COMM' => 'JKTNDQG',
        'PROC' => 'JKTIBQG',
    ],
];
