<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Status Annual Audit disederhanakan menjadi Planned, In Progress, Completed.
     * Draft / Proposed / Approved (tahap sebelum pelaksanaan) menjadi Planned.
     */
    public function up(): void
    {
        DB::table('audit_plans')->whereIn('status', ['Draft', 'Proposed', 'Approved'])->update(['status' => 'Planned']);
    }

    public function down(): void
    {
        // Status asal tidak dapat dipulihkan
    }
};
