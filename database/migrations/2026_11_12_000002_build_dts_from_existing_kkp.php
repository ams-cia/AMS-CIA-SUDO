<?php

use App\Models\Finding;
use App\Models\WorkingPaper;
use App\Support\KkpDtsSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DTS dari KKP yang sudah ada (1 Judul KKP bertemuan = 1 temuan):
 * - temuan yang sudah ditautkan ke Judul KKP diberi Kode Temuan baru, mis. DTS-2025-010 → DTS-2025-010-01;
 * - Judul KKP lain yang memuat unsur temuan dibentukkan Draft DTS-nya (isi temuan yang sudah ada tidak ditimpa).
 */
return new class extends Migration
{
    public function up(): void
    {
        $linked = DB::table('findings')
            ->join('working_paper_sections', 'working_paper_sections.id', '=', 'findings.working_paper_section_id')
            ->join('working_papers', 'working_papers.id', '=', 'working_paper_sections.working_paper_id')
            ->get(['findings.id', 'findings.nomor_dts', 'working_paper_sections.position', 'working_papers.wp_code']);
        foreach ($linked as $row) {
            $code = Finding::numberFromKkp($row->wp_code).'-'.str_pad((string) $row->position, 2, '0', STR_PAD_LEFT);
            if ($row->nomor_dts !== $code && ! DB::table('findings')->where('nomor_dts', $code)->exists()) {
                DB::table('findings')->where('id', $row->id)->update(['nomor_dts' => $code]);
            }
        }

        WorkingPaper::with('engagement')->orderBy('id')->get()
            ->each(fn (WorkingPaper $paper) => KkpDtsSync::syncPaper($paper, null, updateExisting: false));
    }

    public function down(): void
    {
        // Temuan yang terbentuk tetap dipertahankan.
    }
};
