<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * LHP II.B Uraian Hasil Pemeriksaan per temuan: satu uraian (rich text) untuk setiap temuan DTS yang sudah
     * disetujui Penyelia. Kolom lhps.uraian_hasil tetap dipakai sebagai pengantar uraian (opsional).
     */
    public function up(): void
    {
        Schema::create('lhp_finding_narratives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lhp_id')->constrained('lhps')->cascadeOnDelete();
            $table->foreignId('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->longText('uraian')->nullable();
            $table->timestamps();

            $table->unique(['lhp_id', 'finding_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lhp_finding_narratives');
    }
};
