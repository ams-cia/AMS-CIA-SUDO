<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tolak Temuan (DTS): ditolak Ketua Tim → diteruskan ke Penyelia; ditolak Penyelia → tahap "Ditolak" (final,
 * tidak masuk Laporan & Matriks Tindak Lanjut). Hanya menambah kolom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->foreignId('ketua_rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ketua_rejected_at')->nullable();
            $table->foreignId('penyelia_rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('penyelia_rejected_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ketua_rejected_by');
            $table->dropConstrainedForeignId('penyelia_rejected_by');
            $table->dropColumn(['ketua_rejected_at', 'penyelia_rejected_at']);
        });
    }
};
