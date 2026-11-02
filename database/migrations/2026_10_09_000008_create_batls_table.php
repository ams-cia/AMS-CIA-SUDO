<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Berita Acara Tindak Lanjut (BATL): Draft oleh Penyelia SPT, disetujui Penanggungjawab SPT. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batls', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_batl')->unique();
            $table->date('tanggal_batl');
            $table->foreignId('spt_id')->constrained('spts')->cascadeOnDelete();
            $table->string('judul_batl');
            $table->text('uraian')->nullable();
            $table->text('kesimpulan')->nullable();
            $table->string('status')->default('DRAFT');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batls');
    }
};
