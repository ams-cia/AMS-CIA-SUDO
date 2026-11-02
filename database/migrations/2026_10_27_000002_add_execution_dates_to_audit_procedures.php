<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal Pelaksanaan Audit Program sendiri (tidak harus sama dengan periode SPT):
 * bawaan PKPT 90 hari kerja dan Desk Audit 30 hari kerja dari tanggal mulai SPT (Kalender Kerja).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->date('execution_start')->nullable()->after('audit_period');
            $table->date('execution_end')->nullable()->after('execution_start');
        });
    }

    public function down(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->dropColumn(['execution_start', 'execution_end']);
        });
    }
};
