<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Revisi form temuan:
     * - Audit Funding, Direktorat (single), Divisi (multi → finding_division), Klasifikasi Temuan (pengganti Proses), field tambahan.
     * - Lampiran per bagian (Kondisi / Kriteria / Sebab / Komentar Pejabat) → audit_documents.finding_section.
     */
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->string('audit_funding')->nullable()->after('audit_engagement_id');
            $table->foreignId('directorate_id')->nullable()->after('department_id')->constrained('departments')->nullOnDelete();
            $table->string('classification')->nullable()->after('process');
            $table->text('additional_field')->nullable()->after('classification');
        });

        Schema::create('finding_division', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->unique(['finding_id', 'department_id']);
        });

        Schema::table('audit_documents', function (Blueprint $table) {
            $table->string('finding_section', 30)->nullable()->after('finding_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('audit_documents', function (Blueprint $table) {
            $table->dropIndex(['finding_section']);
            $table->dropColumn('finding_section');
        });

        Schema::dropIfExists('finding_division');

        Schema::table('findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('directorate_id');
            $table->dropColumn(['audit_funding', 'classification', 'additional_field']);
        });
    }
};
