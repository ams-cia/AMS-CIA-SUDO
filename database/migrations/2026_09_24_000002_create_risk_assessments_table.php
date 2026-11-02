<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Register risiko audit (Risk Assessment) dengan matriks Likelihood × Impact 5×5.
     */
    public function up(): void
    {
        Schema::create('risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('risk_code', 20)->unique();              // RA-001
            $table->string('title');                                  // Risk Description
            $table->text('description')->nullable();                  // Keterangan (ditampilkan di View)
            $table->string('category', 50);
            $table->string('division_code', 10)->index();             // DAC / DAP / DAO
            $table->unsignedTinyInteger('likelihood');                 // 1–5
            $table->unsignedTinyInteger('impact');                     // 1–5
            $table->unsignedTinyInteger('risk_score');                 // likelihood × impact
            $table->string('risk_level', 10)->index();                 // Critical / High / Medium / Low
            $table->text('control_description')->nullable();
            $table->string('control_effectiveness', 30)->default('Not Assessed');
            $table->string('priority', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessments');
    }
};
