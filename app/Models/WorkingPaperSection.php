<?php

namespace App\Models;

use App\Services\Summary\KkpSectionSummarizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bagian KKP (KKP 1, KKP 2, ...): Judul KKP, Disiapkan oleh, dan Hasil Analisis.
 * Setiap bagian dicetak pada halaman tersendiri dalam dokumen DA-005KKP.
 */
class WorkingPaperSection extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            // Ringkasan otomatis bagian ini (App\Services\Summary\KkpSectionSummarizer)
            'ai_summary' => 'array',
            'ai_summary_at' => 'datetime',
        ];
    }

    /** Ringkasan otomatis + keterangannya untuk panel di form KKP. */
    public function summaryData(): array
    {
        // Ringkasan dengan susunan lama dianggap belum ada (dibuat ulang saat disimpan / lewat tombol)
        $current = ($this->ai_summary['version'] ?? null) === KkpSectionSummarizer::VERSION;

        return [
            'summary' => $current ? $this->ai_summary : null,
            'at' => $current ? $this->ai_summary_at?->locale('id')->translatedFormat('d M Y H:i') : null,
        ];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(WorkingPaper::class, 'working_paper_id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    /**
     * Bagian KKP hanya dapat diubah / dihapus oleh penyusunnya (user yang mengisi dan menyimpannya);
     * Administrator dapat mengubah semua bagian. Bagian tanpa penyusun menjadi milik yang menyimpannya.
     */
    public function canEdit(User $user): bool
    {
        return $user->isAdministrator() || $this->prepared_by === null || (int) $this->prepared_by === (int) $user->id;
    }

    public function hasFindingElements(): bool
    {
        return filled($this->kondisi) && filled($this->kriteria) && filled($this->rekomendasi);
    }
}
