<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Executive Summary (EXSUM, template DA-010): satu per Laporan Audit PKPT yang sudah disetujui, disusun Penanggungjawab.
 * exsum_items = poin hasil pemeriksaan per temuan beserta rating High / Moderate / Low (dicetak) dan rekomendasi UIC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exsums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lhp_id')->unique()->constrained('lhps')->cascadeOnDelete();
            $table->foreignId('spt_id')->nullable()->constrained('spts')->nullOnDelete();
            $table->string('nomor', 100)->unique();
            $table->date('tanggal');
            $table->string('kepada')->nullable();
            $table->string('tembusan')->nullable();
            $table->string('dari')->nullable();
            $table->string('perihal');
            $table->text('pembuka')->nullable();
            $table->text('penutup')->nullable();
            $table->string('signer_title')->nullable();
            $table->string('signer_name')->nullable();
            $table->text('lesson_learned')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signed_file_path')->nullable();
            $table->string('signed_file_name')->nullable();
            $table->timestamp('signed_uploaded_at')->nullable();
            $table->foreignId('signed_uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('exsum_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exsum_id')->constrained('exsums')->cascadeOnDelete();
            $table->foreignId('finding_id')->nullable()->constrained('findings')->nullOnDelete();
            $table->unsignedInteger('urutan')->default(0);
            $table->text('poin')->nullable();
            $table->string('rating', 20)->nullable();
            $table->string('uic')->nullable();
            $table->text('rekomendasi')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exsum_items');
        Schema::dropIfExists('exsums');
    }
};
