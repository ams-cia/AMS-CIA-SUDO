<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Auditor pelaksana prosedur (multi-pilih dari tim SPT). Kolom audit_procedures.auditor_id
     * tetap menyimpan auditor utama (pilihan pertama).
     */
    public function up(): void
    {
        Schema::create('audit_procedure_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_procedure_id')->constrained('audit_procedures')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['audit_procedure_id', 'user_id']);
        });

        foreach (DB::table('audit_procedures')->whereNotNull('auditor_id')->get(['id', 'auditor_id']) as $procedure) {
            DB::table('audit_procedure_user')->insert([
                'audit_procedure_id' => $procedure->id,
                'user_id' => $procedure->auditor_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_procedure_user');
    }
};
