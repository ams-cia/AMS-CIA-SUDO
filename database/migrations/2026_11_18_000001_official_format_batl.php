<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BATL format resmi (acuan BATL 00007-2026): para pihak, tempat, LHP rujukan, penandatangan,
 * dan baris Matriks Tindak Lanjut (temuan DTS disetujui + rekomendasi LHP + status & keterangan manual).
 * Kolom lama uraian & kesimpulan dibiarkan (tidak dipakai lagi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batls', function (Blueprint $table) {
            $table->string('tempat')->nullable();
            $table->string('pihak_auditee')->nullable();
            $table->string('kode_auditee', 50)->nullable();
            $table->string('pihak_ia')->nullable();
            $table->string('kode_ia', 50)->nullable();
            $table->foreignId('lhp_id')->nullable()->constrained('lhps')->nullOnDelete();
            $table->string('diajukan_jabatan')->nullable();
            $table->string('diajukan_nama')->nullable();
            $table->string('ia_jabatan')->nullable();
            $table->string('ia_nama')->nullable();
            $table->string('auditee_jabatan')->nullable();
            $table->string('auditee_nama')->nullable();
        });

        Schema::create('batl_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batl_id')->constrained('batls')->cascadeOnDelete();
            $table->foreignId('finding_id')->nullable()->constrained('findings')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('temuan')->nullable();
            $table->text('rekomendasi')->nullable();
            $table->string('uic')->nullable();
            $table->string('direktorat')->nullable();
            $table->string('status', 20)->nullable();
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batl_items');
        Schema::table('batls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lhp_id');
            $table->dropColumn(['tempat', 'pihak_auditee', 'kode_auditee', 'pihak_ia', 'kode_ia', 'diajukan_jabatan', 'diajukan_nama',
                'ia_jabatan', 'ia_nama', 'auditee_jabatan', 'auditee_nama']);
        });
    }
};
