<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('audit_programs')) {
            Schema::create('audit_programs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('spt_id')->constrained('spts')->onDelete('cascade');
                $table->string('judul_program');
                $table->text('tujuan_audit')->nullable();
                $table->text('ruang_lingkup')->nullable();
                $table->integer('alokasi_hari')->default(1);
                $table->foreignId('auditor_id')->nullable()->constrained('users')->onDelete('set null');
                $table->string('status', 50)->default('DRAFT'); // DRAFT, IN_PROGRESS, APPROVED
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_program_procedures')) {
            Schema::create('audit_program_procedures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('audit_program_id')->constrained('audit_programs')->onDelete('cascade');
                $table->text('langkah_kerja');
                $table->string('ref_sop')->nullable();
                $table->foreignId('pelaksana_id')->nullable()->constrained('users')->onDelete('set null');
                $table->enum('status', ['BELUM', 'PROSES', 'SELESAI'])->default('BELUM');
                $table->text('catatan_pemeriksaan')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_program_procedures');
        Schema::dropIfExists('audit_programs');
    }
};
