<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KKP mencatat Ketua Tim (reviewer) dan peran pembuat untuk audit trail.
     * Ketua Tim = pembuat bila ia Ketua Tim, selain itu Ketua Tim SPT engagement (atau Lead Auditor).
     */
    public function up(): void
    {
        Schema::table('working_papers', function (Blueprint $table) {
            $table->foreignId('ketua_tim_id')->nullable()->after('prepared_by')->constrained('users')->nullOnDelete();
            $table->string('creator_role', 30)->nullable()->after('created_by');      // Ketua Tim / Penyelia / Anggota Tim
        });

        // Data lama: Ketua Tim dari SPT engagement (atau Lead Auditor); reviewer mengikuti Ketua Tim
        $papers = DB::table('working_papers')
            ->join('audit_engagements', 'audit_engagements.id', '=', 'working_papers.audit_engagement_id')
            ->leftJoin('spts', 'spts.id', '=', 'audit_engagements.spt_id')
            ->select('working_papers.id', 'working_papers.prepared_by', 'working_papers.reviewed_by', 'audit_engagements.spt_id',
                'audit_engagements.lead_auditor_id', 'spts.ketua_tim_id', 'spts.penyelia_id')
            ->get();

        foreach ($papers as $paper) {
            $leader = $paper->ketua_tim_id ?? $paper->lead_auditor_id;
            $role = match (true) {
                $paper->prepared_by === null => null,
                (int) $paper->prepared_by === (int) $leader => 'Ketua Tim',
                (int) $paper->prepared_by === (int) $paper->penyelia_id => 'Penyelia',
                default => 'Anggota Tim',
            };

            DB::table('working_papers')->where('id', $paper->id)->update([
                'ketua_tim_id' => $leader,
                'reviewed_by' => $paper->reviewed_by ?? $leader,
                'creator_role' => $role,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('working_papers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ketua_tim_id');
            $table->dropColumn('creator_role');
        });
    }
};
