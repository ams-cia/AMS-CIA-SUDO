<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Bagian KKP (KKP 1, KKP 2, ...): Judul KKP, Disiapkan oleh, dan Hasil Analisis.
 * Setiap bagian dicetak pada halaman tersendiri dalam dokumen DA-005KKP.
 */
class WorkingPaperSection extends Model
{
    /**
     * Status tinjauan per Judul KKP (temuan): penyusun mengajukan, Ketua Tim menyetujui / mengembalikan.
     * KKP berstatus Reviewed bila seluruh Judul KKP-nya disetujui (WorkingPaper::refreshStatus).
     */
    public const REVIEW_STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Menunggu approval Ketua Tim',
        'approved' => 'Disetujui Ketua Tim',
        'returned' => 'Dikembalikan',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function getReviewStatusLabelAttribute(): string
    {
        return self::REVIEW_STATUSES[$this->review_status ?? 'draft'] ?? 'Draft';
    }

    public function isApproved(): bool
    {
        return $this->review_status === 'approved';
    }

    /** Masih dapat diisi / diubah penyusunnya: Draft atau Dikembalikan (setelah diajukan menunggu keputusan Ketua Tim). */
    /**
     * Posisi tahap Alur KKP (WorkingPaper::STEPS) untuk Judul KKP ini: draft / dikembalikan → In Progress;
     * diajukan → In Review (In Progress & Already Submitted tercentang); disetujui Ketua Tim → semua tahap tercentang.
     */
    public function stepIndex(): int
    {
        return match ($this->review_status) {
            'submitted' => 2,
            'approved' => count(WorkingPaper::STEPS),
            default => 0,
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->review_status ?? 'draft', ['draft', 'returned'], true);
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(WorkingPaper::class, 'working_paper_id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Temuan DTS yang terbentuk otomatis dari Judul KKP ini (1 Judul KKP = 1 temuan). */
    public function finding(): HasOne
    {
        return $this->hasOne(Finding::class, 'working_paper_section_id');
    }

    /**
     * Bagian KKP hanya dapat diubah / dihapus oleh penyusunnya (user yang mengisi dan menyimpannya), selama
     * masih Draft / Dikembalikan (yang sudah diajukan atau disetujui terkunci sampai dikembalikan Ketua Tim);
     * Administrator dapat mengubah semua bagian. Bagian tanpa penyusun menjadi milik yang menyimpannya.
     */
    public function canEdit(User $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        return $this->isOpen() && ($this->prepared_by === null || (int) $this->prepared_by === (int) $user->id);
    }

    /** Penyusun (atau Administrator) mengajukan Judul KKP-nya untuk disetujui Ketua Tim. */
    public function canSubmit(User $user): bool
    {
        return $this->isOpen() && ($user->isAdministrator() || (int) $this->prepared_by === (int) $user->id);
    }

    public function hasFindingElements(): bool
    {
        return filled($this->kondisi) && filled($this->kriteria) && filled($this->rekomendasi);
    }
}
