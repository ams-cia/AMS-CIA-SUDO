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
        Schema::create('spts', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_surat')->unique();
            $table->string('perihal')->nullable();
            $table->date('tanggal_surat');
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->string('lokasi');
            $table->foreignId('department_id')->nullable()->constrained('departments')->onDelete('set null');

            // Roles assignments for this specific audit mandate
            $table->foreignId('penanggungjawab_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('penyelia_id')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('ketua_tim_id')->nullable()->constrained('users')->onDelete('set null');

            // Document texts
            $table->text('menimbang');
            $table->text('mengingat');
            $table->text('memutuskan');

            // Flow & Lifecycle
            $table->enum('status', ['DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'REJECTED'])->default('DRAFT');

            // Audit Trails
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('spts');
    }
};
