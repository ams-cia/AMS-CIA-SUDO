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
        if (Schema::hasTable('audit_plans')) {
            Schema::dropIfExists('audit_plans');
        }

        Schema::create('audit_plans', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_pkpt')->unique(); // e.g. AP-2026-001 or PKPT/IA/2026/001
            $table->string('title');
            $table->string('type', 100)->default('Operational'); // Financial, IT Audit, Compliance, Operational, Safety
            $table->foreignId('department_id')->nullable()->constrained('departments')->onDelete('set null');
            $table->enum('risk_level', ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'])->default('MEDIUM');
            $table->foreignId('auditor_id')->nullable()->constrained('users')->onDelete('set null'); // Lead Auditor
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->integer('progress')->default(0); // 0-100%
            $table->string('status', 50)->default('Planned'); // Draft, Proposed, Approved, In Progress, Completed, Cancelled
            $table->integer('fiscal_year')->default(2026);
            $table->text('scope_description')->nullable();
            $table->json('objectives')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_plans');
    }
};
