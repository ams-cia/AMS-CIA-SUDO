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
        Schema::table('spts', function (Blueprint $table) {
            if (! Schema::hasColumn('spts', 'tipe_spt')) {
                $table->string('tipe_spt')->default('DA-001SPT')->after('nomor_surat');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            if (Schema::hasColumn('spts', 'tipe_spt')) {
                $table->dropColumn('tipe_spt');
            }
        });
    }
};
