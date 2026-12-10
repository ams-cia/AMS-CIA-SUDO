<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kesimpulan per temuan DTS (teks bebas): Temuan & Rekomendasi — sumber Matriks Tindak Lanjut di Laporan Audit.
 * Hanya menambah kolom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->text('kesimpulan_temuan')->nullable();
            $table->text('kesimpulan_rekomendasi')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('findings', fn (Blueprint $table) => $table->dropColumn(['kesimpulan_temuan', 'kesimpulan_rekomendasi']));
    }
};
