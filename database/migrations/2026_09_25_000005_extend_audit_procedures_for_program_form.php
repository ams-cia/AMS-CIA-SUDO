<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Form Prosedur Pengujian (Audit Program):
     * - Ruang Lingkup (baru)
     * - Metode multi-pilih (methods JSON; kolom method menyimpan gabungan untuk tampilan)
     * - Dokumen / File Pendukung per AP → audit_documents.audit_procedure_id
     */
    public function up(): void
    {
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->text('scope')->nullable()->after('objective');               // Ruang Lingkup
            $table->json('methods')->nullable()->after('steps');                 // Metode (multi-pilih)
            $table->string('method', 255)->change();
        });

        foreach (DB::table('audit_procedures')->whereNull('methods')->get(['id', 'method']) as $procedure) {
            DB::table('audit_procedures')->where('id', $procedure->id)->update(['methods' => json_encode([$procedure->method])]);
        }

        Schema::table('audit_documents', function (Blueprint $table) {
            $table->foreignId('audit_procedure_id')->nullable()->after('recommendation_id')->constrained('audit_procedures')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('audit_procedure_id');
        });
        Schema::table('audit_procedures', function (Blueprint $table) {
            $table->dropColumn(['scope', 'methods']);
        });
    }
};
