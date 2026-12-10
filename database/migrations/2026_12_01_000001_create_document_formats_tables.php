<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perubahan Format Surat (backend Super Admin): format kertas SPT, Audit Program, KKP, DTS, dan Laporan.
 * Riwayat aktivasi dipakai agar dokumen yang sudah disetujui tetap memakai format yang berlaku saat disetujui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_formats', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();
            $table->unsignedInteger('version')->nullable(); // terisi saat pertama kali diaktifkan
            $table->string('name', 150);
            $table->string('status', 20)->default('draft'); // draft | published
            $table->json('settings');
            $table->json('content');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_format_activations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();
            // null = kembali ke format bawaan AMS
            $table->foreignId('document_format_id')->nullable()->constrained('document_formats')->restrictOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_format_activations');
        Schema::dropIfExists('document_formats');
    }
};
