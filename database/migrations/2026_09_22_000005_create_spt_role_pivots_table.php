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
        if (! Schema::hasTable('spt_penyelia')) {
            Schema::create('spt_penyelia', function (Blueprint $table) {
                $table->id();
                $table->foreignId('spt_id')->constrained('spts')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->timestamps();
                $table->unique(['spt_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('spt_ketua_tim')) {
            Schema::create('spt_ketua_tim', function (Blueprint $table) {
                $table->id();
                $table->foreignId('spt_id')->constrained('spts')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->timestamps();
                $table->unique(['spt_id', 'user_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('spt_penyelia');
        Schema::dropIfExists('spt_ketua_tim');
    }
};
