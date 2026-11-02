<?php

namespace App\Support\Risk;

use App\Models\RiskAssessment;

/**
 * Struktur kolom template import Risk Assessment. Template dan validator import
 * sama-sama membaca definisi ini, sehingga header keduanya selalu cocok.
 */
class RiskSheet
{
    public const DATA_SHEET = 'Data Risiko';

    public const GUIDE_SHEET = 'Petunjuk';

    public const EXAMPLE_SHEET = 'Contoh';

    public const DIVISION_SHEET = 'Daftar Group Divisi';

    public const DATE_FORMAT_LABEL = 'DD-MM-YYYY';

    /**
     * field => [header, wajib, lebar kolom, ketentuan, contoh].
     *
     * @return array<string, array{header: string, required: bool, width: int, rule: string, example: string}>
     */
    public static function columns(): array
    {
        $categories = implode(', ', RiskAssessment::CATEGORIES);
        $statuses = implode(', ', RiskAssessment::STATUSES);

        return [
            'no' => ['header' => 'No', 'required' => false, 'width' => 6, 'rule' => 'Nomor urut. Hanya untuk memudahkan, tidak disimpan.', 'example' => '1'],
            'year' => ['header' => 'Tahun', 'required' => true, 'width' => 9, 'rule' => 'Tahun/periode risiko, 4 angka.', 'example' => (string) now()->year],
            // aliases: header lama tetap dikenali saat import (template sebelum istilah Group Divisi)
            'division' => ['header' => 'Group Divisi', 'aliases' => ['Divisi'], 'required' => true, 'width' => 34, 'rule' => 'Nama atau kode Group Divisi aktif persis seperti pada sheet "'.self::DIVISION_SHEET.'".', 'example' => 'Information Technology Group'],
            'unit_name' => ['header' => 'Unit/Departemen', 'required' => false, 'width' => 24, 'rule' => 'Unit atau departemen di bawah Group Divisi.', 'example' => 'IT Security'],
            'risk_owner' => ['header' => 'Risk Owner', 'required' => false, 'width' => 24, 'rule' => 'Nama atau jabatan pemilik risiko.', 'example' => 'Information Technology Group Head'],
            'process' => ['header' => 'Aktivitas/Proses', 'required' => true, 'width' => 30, 'rule' => 'Aktivitas atau proses yang memiliki risiko. Maksimal 255 karakter.', 'example' => 'Pengelolaan hak akses aplikasi'],
            'category' => ['header' => 'Jenis Risiko', 'required' => false, 'width' => 20, 'rule' => 'Salah satu dari: '.$categories.'.', 'example' => 'IT Risk'],
            'title' => ['header' => 'Risiko', 'required' => true, 'width' => 40, 'rule' => 'Deskripsi risiko (risk event). Maksimal 255 karakter.', 'example' => 'Akses tidak sah ke sistem keuangan'],
            'cause' => ['header' => 'Penyebab', 'required' => false, 'width' => 34, 'rule' => 'Penyebab risiko.', 'example' => 'Hak akses pegawai mutasi belum dicabut'],
            'impact_description' => ['header' => 'Dampak', 'required' => false, 'width' => 34, 'rule' => 'Dampak bila risiko terjadi.', 'example' => 'Transaksi tidak sah dan kerugian finansial'],
            'control_description' => ['header' => 'Existing Control', 'required' => false, 'width' => 34, 'rule' => 'Pengendalian yang sudah ada.', 'example' => 'Review hak akses per kuartal'],
            'likelihood' => ['header' => 'Likelihood', 'required' => true, 'width' => 12, 'rule' => 'Angka 1–5 (1 = Rare, 5 = Almost Certain).', 'example' => '3'],
            'impact' => ['header' => 'Impact', 'required' => true, 'width' => 10, 'rule' => 'Angka 1–5 (1 = Insignificant, 5 = Severe).', 'example' => '5'],
            'mitigation' => ['header' => 'Mitigasi', 'required' => false, 'width' => 34, 'rule' => 'Rencana mitigasi.', 'example' => 'Otomasi pencabutan akses saat mutasi'],
            'action_plan' => ['header' => 'Action Plan', 'required' => false, 'width' => 34, 'rule' => 'Langkah pelaksanaan mitigasi.', 'example' => 'Integrasi sistem HR dengan manajemen akses'],
            'pic' => ['header' => 'PIC', 'required' => false, 'width' => 22, 'rule' => 'Penanggung jawab mitigasi.', 'example' => 'IT Security Manager'],
            'target_date' => ['header' => 'Target', 'required' => false, 'width' => 14, 'rule' => 'Target penyelesaian, format '.self::DATE_FORMAT_LABEL.'.', 'example' => '31-12-'.now()->year],
            'status' => ['header' => 'Status', 'required' => false, 'width' => 14, 'rule' => 'Salah satu dari: '.$statuses.'. Kosong = '.RiskAssessment::STATUSES[0].'.', 'example' => 'Open'],
            'notes' => ['header' => 'Catatan', 'required' => false, 'width' => 30, 'rule' => 'Catatan tambahan.', 'example' => ''],
        ];
    }

    /** Header seperti tertulis di template: kolom wajib diberi tanda *. */
    public static function headerLabel(array $column): string
    {
        return $column['header'].($column['required'] ? ' *' : '');
    }

    /** Bentuk pembanding header: tanpa tanda *, tanpa spasi berlebih, huruf kecil. */
    public static function normalizeHeader(mixed $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', rtrim(trim((string) $value), '*'))));
    }
}
