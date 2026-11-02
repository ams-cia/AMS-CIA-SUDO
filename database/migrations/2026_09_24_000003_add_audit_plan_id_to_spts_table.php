<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPT yang dibuat dari draft Audit Plan menyimpan asal rencananya.
     */
    public function up(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            if (! Schema::hasColumn('spts', 'audit_plan_id')) {
                $table->foreignId('audit_plan_id')->nullable()->after('tipe_spt')->constrained('audit_plans')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            if (Schema::hasColumn('spts', 'audit_plan_id')) {
                $table->dropConstrainedForeignId('audit_plan_id');
            }
        });
    }
};
