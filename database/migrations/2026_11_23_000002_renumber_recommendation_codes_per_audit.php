<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nomor rekomendasi per audit: REC-YYYY-NNN-NN (NNN = audit/engagement, NN = urutan rekomendasi di audit itu,
 * mengikuti urutan nomor temuan DTS). Tahun tetap tahun pada kode lama. Rekomendasi tidak dihapus / diubah isinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('recommendations')
            ->leftJoin('findings', 'findings.id', '=', 'recommendations.finding_id')
            ->where('recommendations.rec_code', 'not like', 'REC-____-___-%')
            ->orderBy('recommendations.id')
            ->get(['recommendations.id', 'recommendations.rec_code', 'recommendations.finding_id', 'findings.audit_engagement_id', 'findings.nomor_dts']);
        if ($rows->isEmpty()) {
            return;
        }

        $yearOf = fn ($row) => preg_match('/^REC-(\d{4})-/', (string) $row->rec_code, $m) ? $m[1] : now()->format('Y');
        $groupOf = fn ($row) => $row->audit_engagement_id ? 'e'.$row->audit_engagement_id : ($row->finding_id ? 'f'.$row->finding_id : 'r'.$row->id);
        $next = [];

        // Audit diberi nomor sesuai urutan rekomendasi pertamanya; rekomendasi di dalamnya mengikuti nomor temuan DTS
        foreach ($rows->groupBy(fn ($row) => $yearOf($row).'|'.$groupOf($row)) as $key => $group) {
            $year = explode('|', $key)[0];
            $next[$year] = ($next[$year] ?? $this->lastGroup($year)) + 1;
            $base = sprintf('REC-%s-%03d', $year, $next[$year]);
            $group->sortBy(fn ($row) => sprintf('%s|%010d', $row->nomor_dts, $row->id))->values()
                ->each(fn ($row, $index) => DB::table('recommendations')->where('id', $row->id)
                    ->update(['rec_code' => sprintf('%s-%02d', $base, $index + 1)]));
        }
    }

    public function down(): void
    {
        // Kembali ke REC-YYYY-NNN berurutan per tahun (urutan kode baru)
        $counter = [];
        DB::table('recommendations')->where('rec_code', 'like', 'REC-____-___-%')->orderBy('rec_code')->get(['id', 'rec_code'])
            ->each(function ($row) use (&$counter) {
                $year = substr($row->rec_code, 4, 4);
                $counter[$year] = ($counter[$year] ?? 0) + 1;
                DB::table('recommendations')->where('id', $row->id)->update(['rec_code' => sprintf('REC-%s-%03d', $year, $counter[$year])]);
            });
    }

    /** Nomor audit terbesar yang sudah memakai format baru pada tahun itu. */
    private function lastGroup(string $year): int
    {
        return (int) DB::table('recommendations')->where('rec_code', 'like', "REC-{$year}-___-%")->pluck('rec_code')
            ->map(fn ($code) => (int) substr($code, 9, 3))->max();
    }
};
