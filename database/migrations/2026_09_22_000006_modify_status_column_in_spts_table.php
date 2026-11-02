<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Modify status column in spts table to VARCHAR(50)
        // (Schema builder keeps this portable across MySQL and the SQLite test database)
        Schema::table('spts', function (Blueprint $table) {
            $table->string('status', 50)->default('REVIEW')->change();
        });

        // PostgreSQL menyimpan enum sebagai CHECK constraint yang tidak ikut terhapus oleh change();
        // tanpa ini status baru (mis. REVIEW) ditolak database
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table spts drop constraint if exists spts_status_check');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spts', function (Blueprint $table) {
            $table->enum('status', ['DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'REJECTED'])->default('DRAFT')->change();
        });
    }
};
