<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Audit Program bertanda tangan basah (Penyelia & Penanggungjawab), diunggah Ketua Tim — tahap Completed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->string('signed_file_path')->nullable();
            $table->string('signed_file_name')->nullable();
            $table->foreignId('signed_uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_uploaded_by');
            $table->dropColumn(['signed_file_path', 'signed_file_name', 'signed_uploaded_at']);
        });
    }
};
