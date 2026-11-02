<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit Program mengikuti template DA-004AP dan alur reviu dua tingkat:
 * Completed → Direview oleh Penyelia (Penyelia Reviewed) → Direview oleh Penanggungjawab (Reviewed),
 * dengan komentar reviu ala Google Docs (sama seperti SPT & KKP).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->string('audit_period')->nullable();        // Periode Pemeriksaan
            $table->text('preliminary_steps')->nullable();     // III. Langkah Kerja Pendahuluan
            $table->json('program_rows')->nullable();          // Pelaksana / Waktu / Keterangan per baris I–V
            $table->foreignId('penyelia_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('penyelia_reviewed_at')->nullable();
        });

        Schema::create('audit_procedure_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_procedure_id')->constrained('audit_procedures')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('audit_procedure_comments')->cascadeOnDelete();

            // Posisi teks yang dikomentari (null = komentar umum / balasan), mis. "objective"
            $table->string('section', 50)->nullable();
            $table->text('quote')->nullable();
            $table->unsignedInteger('start_offset')->nullable();
            $table->unsignedInteger('end_offset')->nullable();

            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['audit_procedure_id', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_procedure_comments');
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('penyelia_reviewed_by');
            $table->dropColumn(['audit_period', 'preliminary_steps', 'program_rows', 'penyelia_reviewed_at']);
        });
    }
};
