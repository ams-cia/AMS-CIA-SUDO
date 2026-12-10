<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menu Documents sebagai ruang file: folder, bintang, terakhir dibuka, trash (soft delete),
     * kunci edit, dan riwayat simpan editor Word / Spreadsheet.
     */
    public function up(): void
    {
        Schema::create('document_folders', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('parent_id')->nullable()->constrained('document_folders')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('audit_documents', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->constrained('document_folders')->nullOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            // Kunci edit: satu orang mengedit pada satu waktu (diperbarui berkala selama editor terbuka)
            $table->foreignId('lock_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lock_token', 40)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->string('saved_token', 40)->nullable();                     // sesi edit yang terakhir menyimpan
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Isi file sebelum sebuah sesi edit (dapat diunduh / dipulihkan)
        Schema::create('document_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_document_id')->constrained('audit_documents')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('saved_at')->nullable();
            $table->timestamps();
            $table->unique(['audit_document_id', 'revision']);
        });

        // item_key = key DocumentCatalog (doc-12, spt-3, ...): dokumen modul lain juga dapat diberi bintang
        Schema::create('document_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('item_key', 60);
            $table->boolean('starred')->default(false);
            $table->timestamp('opened_at')->nullable();
            $table->unique(['user_id', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_marks');
        Schema::dropIfExists('document_revisions');
        Schema::table('audit_documents', function (Blueprint $table) {
            foreach (['folder_id', 'edited_by', 'lock_user_id', 'deleted_by'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['revision', 'edited_at', 'lock_token', 'locked_at', 'saved_token', 'deleted_at']);
        });
        Schema::dropIfExists('document_folders');
    }
};
