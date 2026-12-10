<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1 KKP = 1 DTS: nomor DTS mengikuti nomor KKP engagement (KKP-2025-010 → DTS-2025-010).
 * Hanya engagement yang memiliki KKP dan tepat satu DTS yang dinomori ulang; KKP-nya juga ditautkan ke DTS tersebut.
 * Engagement dengan lebih dari satu DTS (data lama) dibiarkan agar tidak menghasilkan nomor ganda.
 */
return new class extends Migration
{
    public function up(): void
    {
        $single = DB::table('findings')->whereNotNull('audit_engagement_id')
            ->select('audit_engagement_id')->groupBy('audit_engagement_id')->havingRaw('count(*) = 1')
            ->pluck('audit_engagement_id');

        foreach ($single as $engagementId) {
            $kkp = DB::table('working_papers')->where('audit_engagement_id', $engagementId)->orderBy('wp_code')->first(['id', 'wp_code']);
            if (! $kkp) {
                continue;
            }
            $finding = DB::table('findings')->where('audit_engagement_id', $engagementId)->first(['id', 'nomor_dts']);
            $number = str_starts_with(strtoupper($kkp->wp_code), 'KKP-') ? 'DTS-'.substr($kkp->wp_code, 4) : 'DTS-'.$kkp->wp_code;
            $taken = DB::table('findings')->where('nomor_dts', $number)->where('id', '!=', $finding->id)->exists();
            if (! $taken) {
                DB::table('findings')->where('id', $finding->id)->update(['nomor_dts' => $number]);
            }
            DB::table('working_papers')->where('id', $kkp->id)->whereNull('finding_id')->update(['finding_id' => $finding->id]);
        }
    }

    public function down(): void
    {
        // Nomor lama tidak disimpan; penomoran mengikuti KKP tetap berlaku.
    }
};
