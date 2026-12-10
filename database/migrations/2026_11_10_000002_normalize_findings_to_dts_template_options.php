<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data lama mengikuti pilihan template DTS revisi:
 * - Risk Rating Critical → High (template hanya High / Medium / Low), termasuk prioritas rekomendasi turunannya.
 * - Klasifikasi Temuan lama → Compliance / Process / Technology / People.
 */
return new class extends Migration
{
    /** Klasifikasi lama => klasifikasi template DTS revisi. Nilai lain yang tidak dikenal → Process. */
    private const CLASSIFICATIONS = [
        'Ketidakpatuhan terhadap Ketentuan / SOP' => 'Compliance',
        'Administrasi' => 'Compliance',
        'Kelemahan Sistem Pengendalian Intern' => 'Process',
        'Kerugian Perusahaan' => 'Process',
        'Potensi Kerugian Perusahaan' => 'Process',
        'Kekurangan Penerimaan / Pendapatan' => 'Process',
        'Ketidakhematan / Pemborosan' => 'Process',
        'Ketidakefisienan' => 'Process',
        'Ketidakefektifan' => 'Process',
    ];

    private const TEMPLATE = ['Compliance', 'Process', 'Technology', 'People'];

    public function up(): void
    {
        DB::table('findings')->where('severity', 'CRITICAL')->update(['severity' => 'HIGH']);
        DB::table('recommendations')->where('priority', 'Critical')->update(['priority' => 'High']);

        foreach (self::CLASSIFICATIONS as $old => $new) {
            DB::table('findings')->where('classification', $old)->update(['classification' => $new]);
        }
        DB::table('findings')->whereNotNull('classification')->whereNotIn('classification', self::TEMPLATE)
            ->update(['classification' => 'Process']);
    }

    /** Pemetaan tidak dapat dibalik (nilai asal tidak tersimpan). */
    public function down(): void {}
};
