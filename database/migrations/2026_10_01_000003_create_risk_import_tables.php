<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catatan aktivitas import Risk Assessment beserta kesalahan per baris.
     */
    public function up(): void
    {
        Schema::create('risk_import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->string('stored_path')->nullable();          // berkas sementara, menunggu konfirmasi import
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->string('status', 20)->index();              // Failed / Validated / Imported / Cancelled
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamp('uploaded_at')->useCurrent();
            $table->timestamp('imported_at')->nullable();
        });

        Schema::create('risk_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_log_id')->constrained('risk_import_logs')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('field_name', 100);
            $table->string('error_type', 30);                   // Empty / Invalid / Invalid Format / Duplicate / Structure
            $table->string('error_message', 500);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_import_errors');
        Schema::dropIfExists('risk_import_logs');
    }
};
