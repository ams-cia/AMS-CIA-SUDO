<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /** Isian KKP yang diisi dengan editor rich text (HTML). */
    private const RICH_COLUMNS = [
        'working_papers' => [
            'sasaran_pemeriksaan', 'tujuan', 'ruang_lingkup', 'identifikasi_risiko', 'teknik',
            'pengolahan_data', 'proses_konfirmasi', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi',
        ],
        'working_paper_sections' => ['pengolahan_data', 'proses_konfirmasi', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi'],
    ];

    /**
     * Satu KKP dapat memiliki banyak lampiran (gambar, PDF, Excel, Word, dll.); lampiran tunggal lama
     * (working_papers.file_path) dipindahkan ke tabel ini. Kolom isian rich text diperbesar untuk HTML.
     */
    public function up(): void
    {
        Schema::create('working_paper_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained('working_papers')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        $disk = Storage::disk('local');
        foreach (DB::table('working_papers')->whereNotNull('file_path')->get() as $paper) {
            DB::table('working_paper_attachments')->insert([
                'working_paper_id' => $paper->id,
                'file_path' => $paper->file_path,
                'file_name' => $paper->file_name ?? basename($paper->file_path),
                'file_size' => $disk->exists($paper->file_path) ? $disk->size($paper->file_path) : 0,
                'uploaded_by' => $paper->prepared_by,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        DB::table('working_papers')->whereNotNull('file_path')->update(['file_path' => null, 'file_name' => null]);

        foreach (self::RICH_COLUMNS as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->mediumText($column)->nullable()->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (DB::table('working_paper_attachments')->orderBy('id')->get()->unique('working_paper_id') as $attachment) {
            DB::table('working_papers')->where('id', $attachment->working_paper_id)
                ->update(['file_path' => $attachment->file_path, 'file_name' => $attachment->file_name]);
        }

        Schema::dropIfExists('working_paper_attachments');
    }
};
