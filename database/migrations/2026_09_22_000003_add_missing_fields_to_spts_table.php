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
        Schema::table('spts', function (Blueprint $table) {
            if (! Schema::hasColumn('spts', 'tanggal_mulai')) {
                $table->date('tanggal_mulai')->nullable()->after('tanggal_surat');
            }
            if (! Schema::hasColumn('spts', 'tanggal_selesai')) {
                $table->date('tanggal_selesai')->nullable()->after('tanggal_mulai');
            }
            if (! Schema::hasColumn('spts', 'department_id')) {
                $table->foreignId('department_id')->nullable()->after('lokasi')->constrained('departments')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            if (Schema::hasColumn('spts', 'department_id')) {
                $table->dropForeign(['department_id']);
                $table->dropColumn('department_id');
            }
            if (Schema::hasColumn('spts', 'tanggal_selesai')) {
                $table->dropColumn('tanggal_selesai');
            }
            if (Schema::hasColumn('spts', 'tanggal_mulai')) {
                $table->dropColumn('tanggal_mulai');
            }
        });
    }
};
