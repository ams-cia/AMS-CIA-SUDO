<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur "Ringkasan Otomatis" KKP dihapus seluruhnya: kolom ringkasan per Judul KKP ikut dibuang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('working_paper_sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_summary_by');
            $table->dropColumn(['ai_summary', 'ai_summary_hash', 'ai_summary_at']);
        });
    }

    public function down(): void
    {
        Schema::table('working_paper_sections', function (Blueprint $table) {
            $table->json('ai_summary')->nullable();
            $table->string('ai_summary_hash', 64)->nullable();
            $table->timestamp('ai_summary_at')->nullable();
            $table->foreignId('ai_summary_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }
};
