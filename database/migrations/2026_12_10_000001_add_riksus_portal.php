<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal Audit Khusus (Riksus): hak akses per akun dan penanda portal pada dokumen inti (data lama = reguler).
 */
return new class extends Migration
{
    private const PORTAL_TABLES = ['spts', 'audit_engagements', 'working_papers', 'findings', 'lhps'];

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'riksus_access')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('riksus_access')->default(false);
            });
        }

        foreach (self::PORTAL_TABLES as $name) {
            if (! Schema::hasColumn($name, 'portal')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->string('portal', 16)->default('reguler')->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::PORTAL_TABLES as $name) {
            if (Schema::hasColumn($name, 'portal')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropIndex(['portal']);
                    $table->dropColumn('portal');
                });
            }
        }

        if (Schema::hasColumn('users', 'riksus_access')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('riksus_access');
            });
        }
    }
};
