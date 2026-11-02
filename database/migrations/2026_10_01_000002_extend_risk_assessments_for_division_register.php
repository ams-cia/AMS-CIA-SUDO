<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Risk Assessment menjadi register risiko per divisi/unit kerja:
     * identitas (tahun, divisi, unit, risk owner, proses), identifikasi (penyebab, dampak),
     * dan mitigasi (rencana, action plan, PIC, target, status).
     */
    public function up(): void
    {
        Schema::table('risk_assessments', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->nullable()->after('risk_code')->index();
            $table->foreignId('department_id')->nullable()->after('year')->constrained('departments')->nullOnDelete(); // Divisi pemilik risiko
            $table->string('unit_name')->nullable()->after('department_id');          // Unit/Departemen di bawah divisi
            $table->string('risk_owner')->nullable()->after('unit_name');
            $table->string('process')->nullable()->after('risk_owner');               // Aktivitas/Proses
            $table->text('cause')->nullable()->after('description');                  // Penyebab risiko
            $table->text('impact_description')->nullable()->after('cause');           // Dampak risiko
            $table->text('mitigation')->nullable()->after('control_effectiveness');   // Rencana mitigasi
            $table->text('action_plan')->nullable()->after('mitigation');
            $table->string('pic')->nullable()->after('action_plan');
            $table->date('target_date')->nullable()->after('pic');
            $table->string('status', 20)->default('Open')->after('target_date')->index();
            $table->text('notes')->nullable()->after('status');
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->after('updated_by')->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });

        // Kolom lama kini opsional; nama Risk Level mengikuti master (bisa lebih panjang dari 10 karakter).
        Schema::table('risk_assessments', function (Blueprint $table) {
            $table->string('category', 50)->nullable()->change();
            $table->string('division_code', 10)->nullable()->change();
            $table->string('priority', 30)->nullable()->change();
            $table->string('risk_level', 30)->change();
        });

        // Data lama: tahun dari tanggal pencatatan, "Critical" menjadi "Extreme" sesuai master Risk Level.
        foreach (DB::table('risk_assessments')->whereNull('year')->get(['id', 'created_at']) as $risk) {
            DB::table('risk_assessments')->where('id', $risk->id)->update([
                'year' => $risk->created_at ? (int) substr($risk->created_at, 0, 4) : (int) date('Y'),
            ]);
        }
        DB::table('risk_assessments')->where('risk_level', 'Critical')->update(['risk_level' => 'Extreme']);
        DB::table('risk_assessments')->where('priority', 'Critical')->update(['priority' => 'Extreme']);
    }

    public function down(): void
    {
        DB::table('risk_assessments')->where('risk_level', 'Extreme')->update(['risk_level' => 'Critical']);
        DB::table('risk_assessments')->where('priority', 'Extreme')->update(['priority' => 'Critical']);

        Schema::table('risk_assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropIndex(['year']);
            $table->dropIndex(['status']);
            $table->dropSoftDeletes();
            $table->dropColumn(['year', 'unit_name', 'risk_owner', 'process', 'cause', 'impact_description',
                'mitigation', 'action_plan', 'pic', 'target_date', 'status', 'notes']);
        });
    }
};
