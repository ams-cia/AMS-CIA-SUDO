<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Working Papers / Kertas Kerja Pemeriksaan (KKP) — format DA-005KKP.
     */
    public function up(): void
    {
        Schema::create('working_papers', function (Blueprint $table) {
            $table->id();
            $table->string('wp_code', 20)->unique();                          // Nomor KKP (WP-2026-001)
            $table->foreignId('audit_engagement_id')->constrained('audit_engagements')->cascadeOnDelete();
            $table->foreignId('audit_procedure_id')->nullable()->unique()->constrained('audit_procedures')->nullOnDelete();
            $table->foreignId('risk_assessment_id')->nullable()->constrained('risk_assessments')->nullOnDelete();
            $table->string('title');                                          // Judul KKP
            $table->string('area');

            // Identitas pemeriksaan
            $table->string('periode_pemeriksaan')->nullable();                // periode data yang diperiksa
            $table->text('sasaran_pemeriksaan')->nullable();
            $table->date('execution_start')->nullable();                      // Tanggal Pelaksanaan
            $table->date('execution_end')->nullable();
            $table->date('prepared_date');                                    // Tanggal / Tgl Penyusunan

            // Rencana pengujian
            $table->text('tujuan')->nullable();
            $table->text('ruang_lingkup')->nullable();
            $table->text('identifikasi_risiko')->nullable();
            $table->text('teknik')->nullable();                               // Teknik Pengumpulan dan Pengujian Data

            // Hasil analisis
            $table->text('pengolahan_data')->nullable();
            $table->text('proses_konfirmasi')->nullable();
            $table->text('kondisi')->nullable();
            $table->text('kriteria')->nullable();
            $table->text('sebab')->nullable();
            $table->text('akibat')->nullable();
            $table->text('rekomendasi')->nullable();

            // Lampiran kertas kerja (XLSX / DOCX / PDF ...)
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();

            // Alur reviu
            $table->string('status', 20)->default('In Progress')->index();   // In Progress / In Review / Reviewed
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            $table->foreignId('finding_id')->nullable()->constrained('findings')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('working_papers');
    }
};
