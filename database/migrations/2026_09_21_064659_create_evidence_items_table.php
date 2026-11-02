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
        Schema::create('evidence_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finding_id')->constrained('findings')->onDelete('cascade');
            $table->string('file_name', 255);
            $table->string('file_path', 512);
            $table->string('file_type', 50)->nullable();
            $table->bigInteger('file_size_bytes')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->string('file_hash', 64)->nullable();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamp('uploaded_at')->useCurrent();
            $table->string('access_level', 50)->default('RESTRICTED');
            $table->text('description')->nullable();
            $table->string('storage_location', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evidence_items');
    }
};
