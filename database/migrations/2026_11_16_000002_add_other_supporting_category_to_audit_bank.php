<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Data Pendukung Audit Bank: tambah kategori "Dokumen Pendukung Lainnya" (selain SOP & Manual).
     * Dokumen audit (KKP, DTS, LHP, Exsum, MTL, BATL) kini terhubung otomatis dari menu asalnya, tidak diunggah.
     */
    public function up(): void
    {
        if (DB::table('bank_document_categories')->where('group', 'supporting')->where('code', 'LAINNYA')->exists()) {
            return;
        }

        DB::table('bank_document_categories')->insert([
            'group' => 'supporting', 'code' => 'LAINNYA', 'name' => 'Dokumen Pendukung Lainnya',
            'description' => 'Dokumen referensi lain di luar SOP dan Manual', 'is_required' => false, 'is_core' => false,
            'is_active' => true, 'sort_order' => (int) DB::table('bank_document_categories')->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('bank_document_categories')->where('group', 'supporting')->where('code', 'LAINNYA')->value('id');
        if ($id && ! DB::table('bank_documents')->where('category_id', $id)->exists()) {
            DB::table('bank_document_categories')->where('id', $id)->delete();
        }
    }
};
