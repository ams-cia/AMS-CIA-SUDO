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
        if (! Schema::hasTable('lhps')) {
            Schema::create('lhps', function (Blueprint $table) {
                $table->id();
                $table->string('nomor_lhp')->unique();
                $table->date('tanggal_lhp');
                $table->foreignId('spt_id')->constrained('spts')->onDelete('cascade');
                $table->string('judul_lhp');
                $table->text('ringkasan_eksekutif')->nullable();
                $table->text('kesimpulan')->nullable();
                $table->enum('status', ['DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'FINAL'])->default('DRAFT');
                $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
                $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lhps');
    }
};
