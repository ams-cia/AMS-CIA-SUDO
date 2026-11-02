<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit Plan memakai Divisi (division_id → master unit kerja) menggantikan Department,
     * dan menyimpan tujuan audit, catatan, serta tanggal realisasi.
     */
    public function up(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
        });

        Schema::table('audit_plans', function (Blueprint $table) {
            $table->renameColumn('department_id', 'division_id');
        });

        Schema::table('audit_plans', function (Blueprint $table) {
            $table->foreign('division_id')->references('id')->on('departments')->nullOnDelete();
            $table->text('objective')->nullable()->after('scope_description');   // Audit Objective
            $table->text('remarks')->nullable()->after('objective');
            $table->date('actual_start_date')->nullable()->after('end_date');
            $table->date('actual_end_date')->nullable()->after('actual_start_date');
        });
    }

    public function down(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->dropForeign(['division_id']);
            $table->dropColumn(['objective', 'remarks', 'actual_start_date', 'actual_end_date']);
        });

        Schema::table('audit_plans', function (Blueprint $table) {
            $table->renameColumn('division_id', 'department_id');
        });

        Schema::table('audit_plans', function (Blueprint $table) {
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
        });
    }
};
