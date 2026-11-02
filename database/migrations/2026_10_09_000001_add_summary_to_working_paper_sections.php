<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ringkasan otomatis per bagian KKP (KKP 1, KKP 2, ...): rangkuman uraian hasil analisis dan isi lampiran.
     * ai_summary_hash = sidik isi yang dirangkum, agar ringkasan hanya dibuat ulang bila isi / lampiran berubah.
     */
    public function up(): void
    {
        Schema::table('working_paper_sections', function (Blueprint $table) {
            $table->json('ai_summary')->nullable();
            $table->string('ai_summary_hash', 64)->nullable();
            $table->timestamp('ai_summary_at')->nullable();
            $table->foreignId('ai_summary_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('working_paper_sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_summary_by');
            $table->dropColumn(['ai_summary', 'ai_summary_hash', 'ai_summary_at']);
        });
    }
};
