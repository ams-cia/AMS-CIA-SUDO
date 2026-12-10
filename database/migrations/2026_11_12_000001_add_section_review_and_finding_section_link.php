<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KKP disetujui per Judul KKP (temuan) dan DTS terbentuk otomatis dari KKP:
 * - working_paper_sections: status tinjauan per Judul KKP (draft / submitted / approved / returned).
 * - findings.working_paper_section_id: 1 Judul KKP = 1 temuan DTS.
 *
 * Data lama: status bagian mengikuti status KKP-nya, dan temuan yang sudah ditautkan ke KKP
 * dihubungkan ke Judul KKP berjudul sama (atau Judul KKP pertama).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('working_paper_sections', function (Blueprint $table) {
            $table->string('review_status', 20)->default('draft')->after('prepared_by');
            $table->timestamp('submitted_at')->nullable()->after('review_status');
            $table->foreignId('reviewed_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_note')->nullable()->after('reviewed_at');
        });

        Schema::table('findings', function (Blueprint $table) {
            $table->foreignId('working_paper_section_id')->nullable()->after('audit_engagement_id')
                ->unique()->constrained('working_paper_sections')->nullOnDelete();
        });

        foreach (DB::table('working_papers')->get(['id', 'status', 'reviewed_by', 'reviewed_at', 'submitted_at', 'finding_id']) as $paper) {
            $status = match ($paper->status) {
                'Reviewed' => 'approved',
                'In Review' => 'submitted',
                default => 'draft',
            };
            DB::table('working_paper_sections')->where('working_paper_id', $paper->id)->update([
                'review_status' => $status,
                'submitted_at' => $status === 'draft' ? null : $paper->submitted_at,
                'reviewed_by' => $status === 'approved' ? $paper->reviewed_by : null,
                'reviewed_at' => $status === 'approved' ? $paper->reviewed_at : null,
            ]);

            if (! $paper->finding_id) {
                continue;
            }
            $finding = DB::table('findings')->where('id', $paper->finding_id)->first(['id', 'title']);
            $sections = DB::table('working_paper_sections')->where('working_paper_id', $paper->id)->orderBy('position')->get(['id', 'title']);
            $section = $sections->first(fn ($s) => $finding && trim((string) $s->title) === trim((string) $finding->title)) ?? $sections->first();
            if ($finding && $section && ! DB::table('findings')->where('working_paper_section_id', $section->id)->exists()) {
                DB::table('findings')->where('id', $finding->id)->update(['working_paper_section_id' => $section->id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('working_paper_section_id');
        });
        Schema::table('working_paper_sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_status', 'submitted_at', 'reviewed_at', 'review_note']);
        });
    }
};
