<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu KKP (satu Nomor KKP) memuat satu atau lebih bagian: Judul KKP, Disiapkan oleh, dan Hasil Analisis.
     * Bagian 1 dicerminkan ke kolom working_papers (title, kondisi, ...) untuk daftar, pencarian, dan DTS.
     */
    public function up(): void
    {
        Schema::create('working_paper_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained('working_papers')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);          // KKP 1, KKP 2, ...
            $table->string('title');                                       // Judul KKP
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete(); // Disiapkan oleh
            $table->text('pengolahan_data')->nullable();
            $table->text('proses_konfirmasi')->nullable();
            $table->text('kondisi')->nullable();
            $table->text('kriteria')->nullable();
            $table->text('sebab')->nullable();
            $table->text('akibat')->nullable();
            $table->text('rekomendasi')->nullable();
            $table->timestamps();
            $table->index(['working_paper_id', 'position']);
        });

        // KKP lama → bagian 1
        $now = now();
        foreach (DB::table('working_papers')->get() as $paper) {
            DB::table('working_paper_sections')->insert([
                'working_paper_id' => $paper->id,
                'position' => 1,
                'title' => $paper->title,
                'prepared_by' => $paper->prepared_by,
                'pengolahan_data' => $paper->pengolahan_data,
                'proses_konfirmasi' => $paper->proses_konfirmasi,
                'kondisi' => $paper->kondisi,
                'kriteria' => $paper->kriteria,
                'sebab' => $paper->sebab,
                'akibat' => $paper->akibat,
                'rekomendasi' => $paper->rekomendasi,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('working_paper_sections');
    }
};
