<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit Engagement: siklus hidup penugasan audit dari Planning sampai Closed,
     * terhubung ke Audit Plan dan SPT.
     */
    public function up(): void
    {
        Schema::create('audit_engagements', function (Blueprint $table) {
            $table->id();
            $table->string('engagement_code', 20)->unique();               // AE-2026-001
            $table->foreignId('audit_plan_id')->nullable()->constrained('audit_plans')->nullOnDelete();
            $table->foreignId('spt_id')->nullable()->constrained('spts')->nullOnDelete();
            $table->string('title');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete(); // Auditee
            $table->foreignId('lead_auditor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('current_stage', 30)->default('Planning')->index();
            $table->json('stage_history')->nullable();                      // [{stage, at, by}]
            $table->text('objective')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_engagements');
    }
};
