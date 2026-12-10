<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Template DTS revisi (DTS_Template_Revisi):
 * - Potensi Exposure (Rp) dan Rencana Tindak Lanjut (kesepakatan exit meeting) per temuan.
 * - Direktorat dapat dipilih lebih dari satu (checklist seperti Group Divisi) → directorate_finding.
 *   findings.directorate_id tetap diisi direktorat pertama agar tampilan lama tetap berjalan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->decimal('potensi_exposure', 18, 2)->nullable()->after('pic');
            $table->text('rencana_tindak_lanjut')->nullable()->after('tanggapan_auditee');
        });

        Schema::create('directorate_finding', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->foreignId('directorate_id')->constrained('directorates')->cascadeOnDelete();
            $table->unique(['finding_id', 'directorate_id']);
        });

        $rows = DB::table('findings')->whereNotNull('directorate_id')->get(['id', 'directorate_id'])
            ->map(fn ($row) => ['finding_id' => $row->id, 'directorate_id' => $row->directorate_id])->all();
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('directorate_finding')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('directorate_finding');

        Schema::table('findings', function (Blueprint $table) {
            $table->dropColumn(['potensi_exposure', 'rencana_tindak_lanjut']);
        });
    }
};
