<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tahap engagement lama (9 tahap) → alur baru 1 SPT, 2 Audit Program, 3 KKP, 4 DTS, 5 LHA,
     * 6 Executive Summary, 7 Monitoring Tindak Lanjut (+ Closed).
     */
    private const MAP = [
        'Planning' => 'SPT',
        'Opening Meeting' => 'SPT',
        'Fieldwork' => 'Audit Program',
        'Review' => 'KKP',
        'Draft Report' => 'DTS',
        'Management Response' => 'DTS',
        'Final Report' => 'LHA',
        'Follow Up' => 'Monitoring Tindak Lanjut',
        'Closed' => 'Closed',
    ];

    public function up(): void
    {
        Schema::table('audit_engagements', function (Blueprint $table) {
            $table->string('current_stage', 30)->default('SPT')->change();
        });
        $this->convert(self::MAP);
    }

    public function down(): void
    {
        Schema::table('audit_engagements', function (Blueprint $table) {
            $table->string('current_stage', 30)->default('Planning')->change();
        });
        $this->convert([
            'SPT' => 'Planning',
            'Audit Program' => 'Fieldwork',
            'KKP' => 'Review',
            'DTS' => 'Draft Report',
            'LHA' => 'Final Report',
            'Executive Summary' => 'Final Report',
            'Monitoring Tindak Lanjut' => 'Follow Up',
            'Closed' => 'Closed',
        ]);
    }

    private function convert(array $map): void
    {
        foreach (DB::table('audit_engagements')->get(['id', 'current_stage', 'stage_history']) as $row) {
            // Riwayat: ganti nama tahap, gabungkan entri berurutan yang menjadi tahap sama
            $history = [];
            foreach (json_decode($row->stage_history ?? '[]', true) ?: [] as $entry) {
                $entry['stage'] = $map[$entry['stage'] ?? ''] ?? ($entry['stage'] ?? null);
                if ($history !== [] && end($history)['stage'] === $entry['stage']) {
                    continue;
                }
                $history[] = $entry;
            }

            DB::table('audit_engagements')->where('id', $row->id)->update([
                'current_stage' => $map[$row->current_stage] ?? $row->current_stage,
                'stage_history' => json_encode($history),
            ]);
        }
    }
};
