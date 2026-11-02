<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Komentar reviu KKP oleh Ketua Tim (ala Google Docs, sama seperti spt_comments):
     * komentar utama menempel pada potongan teks di satu bagian dokumen, balasan memakai parent_id.
     */
    public function up(): void
    {
        Schema::create('working_paper_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained('working_papers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('working_paper_comments')->cascadeOnDelete();

            // Posisi teks yang dikomentari (null = komentar umum / balasan), mis. "paper.tujuan" atau "s12.kondisi"
            $table->string('section', 50)->nullable();
            $table->text('quote')->nullable();
            $table->unsignedInteger('start_offset')->nullable();
            $table->unsignedInteger('end_offset')->nullable();

            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['working_paper_id', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('working_paper_comments');
    }
};
