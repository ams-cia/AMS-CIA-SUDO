<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit Documents — repositori dokumen audit yang diunggah (dengan versi).
     * Dokumen yang dihasilkan modul lain (SPT, KKP, DTS, LHP, ...) ditampilkan langsung dari modulnya.
     */
    public function up(): void
    {
        Schema::create('audit_documents', function (Blueprint $table) {
            $table->id();
            $table->string('doc_code', 20)->unique();                          // DOC-2026-001
            $table->string('title');
            $table->string('category', 40)->index();
            $table->text('description')->nullable();

            // Keterkaitan dengan modul lain (Related Audit)
            $table->foreignId('audit_engagement_id')->nullable()->constrained('audit_engagements')->nullOnDelete();
            $table->foreignId('audit_plan_id')->nullable()->constrained('audit_plans')->nullOnDelete();
            $table->foreignId('finding_id')->nullable()->constrained('findings')->nullOnDelete();
            $table->foreignId('recommendation_id')->nullable()->constrained('recommendations')->nullOnDelete();

            $table->string('version', 10)->default('v1.0');
            $table->string('status', 20)->default('Draft')->index();           // Draft / In Review / Reviewed / Final
            $table->date('document_date');

            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->default(0);

            // Riwayat versi: dokumen baru menggantikan versi sebelumnya
            $table->foreignId('replaces_id')->nullable()->constrained('audit_documents')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable()->index();

            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_documents');
    }
};
