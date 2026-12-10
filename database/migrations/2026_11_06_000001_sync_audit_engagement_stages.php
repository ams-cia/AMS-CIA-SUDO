<?php

use App\Models\AuditEngagement;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Tahap Audit Engagement kini berjalan otomatis (tanpa tombol "Lanjut ke tahap"). Engagement yang sudah ada
     * disesuaikan sekali dengan dokumen modulnya, mis. Audit Program yang sudah Completed langsung masuk tahap KKP.
     * Tahap hanya maju, tidak pernah mundur.
     */
    public function up(): void
    {
        // Tanpa nilai kembali: each() berhenti bila callback mengembalikan false (engagement yang tahapnya tetap)
        AuditEngagement::query()->orderBy('id')->each(function (AuditEngagement $engagement): void {
            $engagement->syncStage();
        });
    }

    public function down(): void
    {
        // Perubahan tahap tercatat di riwayat tahap; tidak dikembalikan.
    }
};
