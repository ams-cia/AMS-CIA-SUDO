<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LHP mengikuti format resmi: sampul, daftar isi, surat pengantar (Kesimpulan & Rekomendasi),
 * Hasil Pemeriksaan (Pendahuluan, Uraian Hasil Pemeriksaan), Lampiran (SPT, Surat Kuasa, Matriks Tindak Lanjut).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lhps', function (Blueprint $table) {
            // Surat pengantar
            $table->string('kepada')->nullable();
            $table->string('tembusan')->nullable();
            $table->string('dari')->nullable();
            $table->text('lampiran_surat')->nullable();
            $table->longText('pembuka')->nullable();
            $table->longText('rekomendasi')->nullable();
            $table->text('penutup')->nullable();
            $table->string('signer_title')->nullable();
            $table->string('signer_name')->nullable();
            // II.A Pendahuluan
            $table->longText('dasar_pemeriksaan')->nullable();
            $table->longText('latar_belakang')->nullable();
            $table->longText('tujuan_pemeriksaan')->nullable();
            $table->longText('ruang_lingkup')->nullable();
            $table->longText('metodologi')->nullable();
            // II.B Uraian Hasil Pemeriksaan (teks, tabel, gambar)
            $table->longText('uraian_hasil')->nullable();
            // II.C Lampiran 2: Surat Kuasa (unggahan)
            $table->string('surat_kuasa_path')->nullable();
            $table->string('surat_kuasa_name')->nullable();
        });

        Schema::table('lhps', function (Blueprint $table) {
            $table->longText('kesimpulan')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lhps', function (Blueprint $table) {
            $table->dropColumn([
                'kepada', 'tembusan', 'dari', 'lampiran_surat', 'pembuka', 'rekomendasi', 'penutup', 'signer_title', 'signer_name',
                'dasar_pemeriksaan', 'latar_belakang', 'tujuan_pemeriksaan', 'ruang_lingkup', 'metodologi', 'uraian_hasil',
                'surat_kuasa_path', 'surat_kuasa_name',
            ]);
        });
    }
};
