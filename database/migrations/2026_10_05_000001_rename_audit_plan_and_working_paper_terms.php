<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Istilah baru: "Audit Plan" → "Annual Audit", "Working Paper" → "Kertas Kerja Pemeriksaan",
 * dan nomor kertas kerja "WP-YYYY-NNN" → "KKP-YYYY-NNN".
 */
return new class extends Migration
{
    private const CATEGORIES = [
        'Audit Plan' => 'Annual Audit',
        'Working Paper' => 'Kertas Kerja Pemeriksaan',
    ];

    public function up(): void
    {
        $this->renameCategories(self::CATEGORIES);
        $this->renameCodePrefix('WP-', 'KKP-');
    }

    public function down(): void
    {
        $this->renameCategories(array_flip(self::CATEGORIES));
        $this->renameCodePrefix('KKP-', 'WP-');
    }

    private function renameCategories(array $map): void
    {
        if (! Schema::hasTable('audit_documents')) {
            return;
        }

        foreach ($map as $from => $to) {
            DB::table('audit_documents')->where('category', $from)->update(['category' => $to]);
        }
    }

    /** Ganti awalan nomor kertas kerja pada tabel KKP dan prosedur Audit Program. */
    private function renameCodePrefix(string $from, string $to): void
    {
        foreach (['working_papers' => 'wp_code', 'audit_procedures' => 'working_paper_code'] as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)->where($column, 'like', $from.'%')->orderBy('id')->each(function ($row) use ($table, $column, $from, $to) {
                DB::table($table)->where('id', $row->id)->update([$column => $to.substr($row->{$column}, strlen($from))]);
            });
        }
    }
};
