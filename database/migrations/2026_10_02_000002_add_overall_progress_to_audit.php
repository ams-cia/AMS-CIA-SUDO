<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Overall Progress Audit Plan dihitung sistem dari penilaian tahapan audit
     * (bobot tahap × penilaian), bukan diisi manual.
     */
    public function up(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->renameColumn('progress', 'overall_progress');
        });

        Schema::table('audit_engagements', function (Blueprint $table) {
            $table->json('stage_scores')->nullable()->after('stage_history'); // {tahap: persen penilaian Admin}
        });
    }

    public function down(): void
    {
        Schema::table('audit_engagements', function (Blueprint $table) {
            $table->dropColumn('stage_scores');
        });

        Schema::table('audit_plans', function (Blueprint $table) {
            $table->renameColumn('overall_progress', 'progress');
        });
    }
};
