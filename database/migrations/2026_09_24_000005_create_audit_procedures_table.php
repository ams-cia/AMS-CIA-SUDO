<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prosedur Audit Program per engagement: pengujian, auditor pelaksana,
     * status penyelesaian, dan referensi kertas kerja (WP).
     */
    public function up(): void
    {
        Schema::create('audit_procedures', function (Blueprint $table) {
            $table->id();
            $table->string('procedure_code', 20)->unique();          // APR-2026-001
            $table->string('working_paper_code', 20)->unique();      // WP-2026-001
            $table->foreignId('audit_engagement_id')->constrained('audit_engagements')->cascadeOnDelete();
            $table->string('area');                                   // Area Audit
            $table->text('objective');                                // Tujuan
            $table->text('steps')->nullable();                        // Langkah kerja / prosedur pengujian
            $table->string('method', 60);                             // Metode
            $table->string('sample_type', 20)->default('Sample');     // Sample / Population
            $table->unsignedInteger('sample_size')->nullable();       // n=...
            $table->string('criteria')->nullable();                   // Kriteria / referensi SOP
            $table->foreignId('auditor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('Not Started')->index();
            $table->text('result')->nullable();                       // Hasil pengujian / kesimpulan
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_procedures');
    }
};
