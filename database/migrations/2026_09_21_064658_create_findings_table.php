<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_dts')->nullable();
            $table->foreignId('spt_id')->nullable()->constrained('spts')->onDelete('cascade');
            $table->foreignId('audit_id')->nullable()->constrained('audits')->onDelete('cascade');
            $table->foreignId('audit_item_id')->nullable()->constrained('audit_items')->onDelete('set null');

            $table->string('title', 255);
            $table->text('description')->nullable(); // general overview
            $table->text('kondisi')->nullable(); // Kondisi temuan
            $table->text('kriteria')->nullable(); // Kriteria / Acuan SOP
            $table->text('sebab')->nullable(); // Akar Penyebab / Root Cause
            $table->text('akibat')->nullable(); // Akibat / Dampak Risiko
            $table->text('rekomendasi')->nullable(); // Rekomendasi Audit
            $table->text('tanggapan_auditee')->nullable(); // Tanggapan Manajemen/Auditee
            $table->date('target_selesai')->nullable();

            $table->enum('severity', ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'])->default('MEDIUM');
            $table->string('area_affected', 255)->nullable();
            $table->string('regulation_reference', 255)->nullable();
            $table->foreignId('department_id')->constrained('departments');
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->timestamp('reported_date')->useCurrent();
            $table->string('status', 50)->default('DTS_DRAFT');
            $table->timestamp('closed_date')->nullable();
            $table->integer('evidence_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('findings');
    }
};
