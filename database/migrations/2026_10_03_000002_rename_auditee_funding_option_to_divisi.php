<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pilihan Audit Funding "RKAP Unit Auditee" berganti nama menjadi "RKAP Divisi"
     * (config/findings.php). Temuan yang sudah memakai pilihan lama ikut disesuaikan.
     */
    public function up(): void
    {
        DB::table('findings')->where('audit_funding', 'RKAP Unit Auditee')->update(['audit_funding' => 'RKAP Divisi']);
    }

    public function down(): void
    {
        DB::table('findings')->where('audit_funding', 'RKAP Divisi')->update(['audit_funding' => 'RKAP Unit Auditee']);
    }
};
