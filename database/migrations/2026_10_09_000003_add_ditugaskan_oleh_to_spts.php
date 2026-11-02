<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Ditugaskan Oleh": nama pejabat pemberi tugas (teks bebas pada form SPT), tampil sebagai
     * nama penanda tangan pada dokumen SPT, di daftar SPT, dan pada informasi SPT di modul lain.
     */
    public function up(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            $table->string('ditugaskan_oleh')->nullable()->after('lokasi');
        });
    }

    public function down(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            $table->dropColumn('ditugaskan_oleh');
        });
    }
};
