<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penyelia Annual Audit: ditetapkan saat Annual Audit diubah (Administrator / Penanggungjawab);
     * hanya Penyelia ini yang dapat membuat SPT dari Annual Audit tersebut.
     */
    public function up(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->foreignId('penyelia_id')->nullable()->after('auditor_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('penyelia_id');
        });
    }
};
