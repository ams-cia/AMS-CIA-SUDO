<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Matriks Tindak Lanjut diisi bebas di Laporan (Temuan & Rekomendasi per temuan DTS), Laporan bertanda tangan basah
 * (diunggah Penyelia setelah disetujui → isi MTL masuk menu Recommendations), dan teks Temuan MTL pada rekomendasi.
 * Hanya menambah tabel / kolom; data lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lhp_mtl_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lhp_id')->constrained('lhps')->cascadeOnDelete();
            $table->foreignId('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->text('temuan')->nullable();
            $table->text('rekomendasi')->nullable();
            $table->timestamps();
            $table->unique(['lhp_id', 'finding_id']);
        });

        Schema::table('lhps', function (Blueprint $table) {
            $table->string('signed_file_path')->nullable();
            $table->string('signed_file_name')->nullable();
            $table->foreignId('signed_uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_uploaded_at')->nullable();
        });

        Schema::table('recommendations', function (Blueprint $table) {
            $table->text('temuan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recommendations', fn (Blueprint $table) => $table->dropColumn('temuan'));
        Schema::table('lhps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_uploaded_by');
            $table->dropColumn(['signed_file_path', 'signed_file_name', 'signed_uploaded_at']);
        });
        Schema::dropIfExists('lhp_mtl_items');
    }
};
