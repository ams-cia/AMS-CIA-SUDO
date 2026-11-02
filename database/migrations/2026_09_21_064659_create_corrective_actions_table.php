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
        Schema::create('corrective_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finding_id')->constrained('findings')->onDelete('cascade');
            $table->text('action_description');
            $table->text('root_cause_analysis');
            $table->foreignId('responsible_party_id')->constrained('users');
            $table->date('target_completion_date');
            $table->string('status', 50)->default('PENDING');
            $table->string('priority', 50)->default('MEDIUM');
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->decimal('actual_cost', 10, 2)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approval_date')->nullable();
            $table->timestamp('implementation_start_date')->nullable();
            $table->timestamp('actual_completion_date')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verification_date')->nullable();
            $table->text('verification_notes')->nullable();
            $table->integer('retry_count')->default(0);
            $table->integer('max_retries')->default(3);
            $table->timestamp('escalation_date')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('corrective_actions');
    }
};
