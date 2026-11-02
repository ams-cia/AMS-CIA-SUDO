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
            if (! Schema::hasColumn('spts', 'perihal')) {
                $table->string('perihal')->nullable()->after('nomor_surat');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            if (Schema::hasColumn('spts', 'perihal')) {
                $table->dropColumn('perihal');
            }
        });
    }
};
