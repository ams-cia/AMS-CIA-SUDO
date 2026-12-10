<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Langkah "Validasi DTS (Ketua Tim)" dihapus: review Ketua Tim (Draft DTS → DTS) sekaligus validasi.
 * Temuan yang sudah melewati Draft DTS tetapi belum tercatat divalidasi dianggap sudah divalidasi saat ditinjau.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('findings')
            ->where('dts_stage', '!=', 'Draft DTS')
            ->whereNull('ketua_validated_at')
            ->update(['ketua_validated_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        // Tanda validasi yang terisi tidak dikosongkan kembali.
    }
};
