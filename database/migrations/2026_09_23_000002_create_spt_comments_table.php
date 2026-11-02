<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Komentar review draft SPT (ala Google Docs): komentar utama menempel pada
     * potongan teks di satu bagian dokumen, balasan memakai parent_id.
     */
    public function up(): void
    {
        Schema::create('spt_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spt_id')->constrained('spts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('spt_comments')->cascadeOnDelete();

            // Posisi teks yang dikomentari (null = komentar umum / balasan)
            $table->string('section', 50)->nullable();
            $table->text('quote')->nullable();
            $table->unsignedInteger('start_offset')->nullable();
            $table->unsignedInteger('end_offset')->nullable();

            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['spt_id', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spt_comments');
    }
};
