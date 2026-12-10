<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Tanda "sedang ditinjau": dicatat saat Ketua Tim / Penyelia pertama kali membuka DTS (Lihat DTS / View temuan)
 *   pada tahap gilirannya; bar temuan menampilkan "Ditinjau Ketua Tim" / "Ditinjau Penyelia".
 * - Langkah Penyelia digabung (review lanjutan sekaligus setujui): tahap "Persetujuan DTS" tidak dipakai lagi;
 *   temuan yang masih di tahap itu dikembalikan ke tahap DTS (menunggu persetujuan Penyelia).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->timestamp('ketua_review_started_at')->nullable()->after('ketua_validated_at');
            $table->timestamp('penyelia_review_started_at')->nullable()->after('penyelia_approved_at');
        });

        DB::table('findings')->where('dts_stage', 'Persetujuan DTS')->whereNull('penyelia_approved_at')->update(['dts_stage' => 'DTS']);
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->dropColumn(['ketua_review_started_at', 'penyelia_review_started_at']);
        });
    }
};
