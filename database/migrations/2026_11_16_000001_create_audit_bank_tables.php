<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit Bank — repositori dokumen audit historis per SPT.
     * Prefix bank_ karena nama audit_programs (Audit Program) & audit_documents (menu Documents) sudah dipakai.
     * Tabel spts tidak diubah; deskripsi & arsip SPT di bank_spt_profiles. Activity log memakai audit_logs.
     */
    public function up(): void
    {
        Schema::create('bank_document_categories', function (Blueprint $table) {
            $table->id();
            $table->string('group', 20)->index();                 // audit / supporting (Data Pendukung)
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->boolean('is_required')->default(false);       // dihitung pada kelengkapan dokumen
            $table->boolean('is_core')->default(false);           // KKP, DTS, LHP, Exsum, MTL, BATL: nama tidak dapat diubah
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['group', 'code']);
        });

        Schema::create('bank_spt_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spt_id')->unique()->constrained('spts')->cascadeOnDelete();
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bank_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spt_id')->constrained('spts')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('bank_document_categories')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('current_version_id')->nullable();   // versi aktif (FK ditambahkan di bawah)
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['spt_id', 'category_id']);
        });

        Schema::create('bank_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_document_id')->constrained('bank_documents')->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('file_path');
            $table->string('file_name');
            $table->string('extension', 10);
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->string('note', 500)->nullable();               // catatan perubahan versi
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['bank_document_id', 'version_no']);
        });

        Schema::table('bank_documents', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('bank_document_versions')->nullOnDelete();
        });

        $now = now();
        $categories = [
            ['audit', 'KKP', 'KKP', 'Kertas Kerja Pemeriksaan', true],
            ['audit', 'DTS', 'DTS', 'Daftar Temuan Sementara', true],
            ['audit', 'LHP', 'LHP', 'Laporan Hasil Pemeriksaan', true],
            ['audit', 'EXSUM', 'Exsum', 'Executive Summary', true],
            ['audit', 'MTL', 'MTL', 'Monitoring Tindak Lanjut', true],
            ['audit', 'BATL', 'BATL', 'Berita Acara Tindak Lanjut', true],
            ['supporting', 'SOP', 'SOP', 'Standard Operating Procedure', false],
            ['supporting', 'MANUAL', 'Manual', 'Manual / pedoman kerja', false],
        ];

        DB::table('bank_document_categories')->insert(collect($categories)->values()->map(fn ($c, $i) => [
            'group' => $c[0], 'code' => $c[1], 'name' => $c[2], 'description' => $c[3],
            'is_required' => $c[4], 'is_core' => $c[0] === 'audit', 'is_active' => true,
            'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        Schema::table('bank_documents', function (Blueprint $table) {
            $table->dropForeign(['current_version_id']);
        });
        Schema::dropIfExists('bank_document_versions');
        Schema::dropIfExists('bank_documents');
        Schema::dropIfExists('bank_spt_profiles');
        Schema::dropIfExists('bank_document_categories');
    }
};
