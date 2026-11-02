<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penilaian tahapan (SPT, Audit Program, KKP, DTS, LHP, Executive Summary, BATL) disimpan
     * per Audit Plan. Progress Keseluruhan = Σ (bobot × penilaian ÷ 100).
     */
    public function up(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->json('stage_scores')->nullable()->after('overall_progress'); // {tahap: penilaian 0–100}
        });

        // Penilaian per tahap engagement (percobaan sebelumnya) tidak dipakai lagi
        if (Schema::hasColumn('audit_engagements', 'stage_scores')) {
            Schema::table('audit_engagements', function (Blueprint $table) {
                $table->dropColumn('stage_scores');
            });
        }

        // Progress yang sudah ada dijabarkan ke penilaian tahap secara berurutan agar angkanya tetap sama,
        // mis. 13% = Surat Perintah Tugas 100 (10%) + Audit Program 15 (3%).
        $stages = (require config_path('audit.php'))['stages'];

        foreach (DB::table('audit_plans')->where('overall_progress', '>', 0)->get(['id', 'overall_progress']) as $plan) {
            $remaining = min(100, (int) $plan->overall_progress);
            $scores = [];

            foreach ($stages as $key => $stage) {
                $score = $stage['weight'] > 0 ? (int) min(100, round($remaining / $stage['weight'] * 100)) : 0;
                $scores[$key] = max(0, $score);
                $remaining = max(0, $remaining - $stage['weight'] * $scores[$key] / 100);
            }

            DB::table('audit_plans')->where('id', $plan->id)->update(['stage_scores' => json_encode($scores)]);
        }
    }

    public function down(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->dropColumn('stage_scores');
        });

        Schema::table('audit_engagements', function (Blueprint $table) {
            $table->json('stage_scores')->nullable()->after('stage_history');
        });
    }
};
