<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kolom notifications.data bertipe text (bawaan Laravel). MySQL & SQLite tetap bisa membaca JSON dari text,
     * tetapi PostgreSQL (Supabase) butuh tipe JSON agar query seperti where('data->important', true) berjalan.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table notifications alter column data type jsonb using data::jsonb');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table notifications alter column data type text using data::text');
        }
    }
};
