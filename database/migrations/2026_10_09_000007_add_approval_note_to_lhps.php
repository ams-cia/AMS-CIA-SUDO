<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alur LHP: Draft (Penyelia) → Menunggu Persetujuan → Disetujui (Penanggungjawab), dengan catatan pengembalian. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lhps', function (Blueprint $table) {
            $table->text('approval_note')->nullable()->after('approved_at');
            $table->timestamp('submitted_at')->nullable()->after('approval_note');
        });
    }

    public function down(): void
    {
        Schema::table('lhps', function (Blueprint $table) {
            $table->dropColumn(['approval_note', 'submitted_at']);
        });
    }
};
