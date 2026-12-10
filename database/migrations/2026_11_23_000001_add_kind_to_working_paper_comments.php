<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Panel tinjauan KKP juga mencatat perubahan isi oleh Ketua Tim dari mode "Edit di Review" (kind = "edit"),
     * sama seperti log edit draft SPT (spt_comments.kind).
     */
    public function up(): void
    {
        Schema::table('working_paper_comments', function (Blueprint $table) {
            $table->string('kind', 20)->default('comment')->after('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('working_paper_comments', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
