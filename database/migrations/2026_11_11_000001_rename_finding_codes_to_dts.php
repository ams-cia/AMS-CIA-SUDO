<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nomor DTS berganti format: FND-YYYY-NNN → DTS-YYYY-NNN (urutan nomor tetap sama).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->swapPrefix('FND-', 'DTS-');
    }

    public function down(): void
    {
        $this->swapPrefix('DTS-', 'FND-');
    }

    private function swapPrefix(string $from, string $to): void
    {
        DB::table('findings')->where('nomor_dts', 'like', $from.'%')->orderBy('id')
            ->get(['id', 'nomor_dts'])
            ->each(fn ($row) => DB::table('findings')->where('id', $row->id)
                ->update(['nomor_dts' => $to.substr($row->nomor_dts, strlen($from))]));
    }
};
