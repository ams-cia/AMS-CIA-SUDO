<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identifikasi Resiko diisi pada Audit Program; KKP mengambil Sasaran, Tujuan, Ruang Lingkup,
     * Identifikasi Resiko, dan Teknik langsung dari Audit Program (WorkingPaper::programFields).
     */
    public function up(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->text('risk_identification')->nullable()->after('scope');
        });
    }

    public function down(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->dropColumn('risk_identification');
        });
    }
};
