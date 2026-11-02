<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Panel review SPT juga mencatat aktivitas edit draft (kind = "edit") bersama komentar (kind = "comment").
     */
    public function up(): void
    {
        Schema::table('spt_comments', function (Blueprint $table) {
            $table->string('kind', 20)->default('comment')->after('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('spt_comments', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
