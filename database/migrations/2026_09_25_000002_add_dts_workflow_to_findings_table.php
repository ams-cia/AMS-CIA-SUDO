<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit Findings mengikuti format DTS (DA-006DTS) dan alur
     * Draft DTS → DTS → Persetujuan DTS → Persetujuan.
     */
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->foreignId('audit_engagement_id')->nullable()->after('spt_id')->constrained('audit_engagements')->nullOnDelete();
            $table->string('process')->nullable()->after('title');              // proses / area yang diaudit
            $table->string('pic')->nullable()->after('assigned_to');            // PIC auditee (jabatan)
            $table->string('dts_stage', 30)->default('Draft DTS')->index()->after('status');
            $table->json('dts_history')->nullable()->after('dts_stage');
            $table->foreignId('ketua_validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ketua_validated_at')->nullable();
            $table->foreignId('penyelia_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('penyelia_approved_at')->nullable();
            $table->foreignId('final_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('final_approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('audit_engagement_id');
            $table->dropConstrainedForeignId('ketua_validated_by');
            $table->dropConstrainedForeignId('penyelia_approved_by');
            $table->dropConstrainedForeignId('final_approved_by');
            $table->dropIndex(['dts_stage']);
            $table->dropColumn(['process', 'pic', 'dts_stage', 'dts_history', 'ketua_validated_at', 'penyelia_approved_at', 'final_approved_at']);
        });
    }
};
