<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Peristiwa perubahan struktur Group Divisi (dengan No. SK, tanggal efektif, dan catatan wajib).
 * Item "from" = Group Divisi asal, "to" = Group Divisi tujuan; keduanya membentuk lineage pendahulu → penerus.
 */
class GroupDivisionChange extends Model
{
    /**
     * Jenis perubahan => label, penjelasan, jumlah asal (from) & tujuan (to) yang diizinkan.
     * min/max null = tidak dibatasi.
     */
    public const TYPES = [
        'rename' => [
            'label' => 'Ganti Kode',
            'hint' => 'Kode lama dinonaktifkan dan diganti kode baru (mis. JKTDFQG → JKTWFQG). Data lama tetap memakai kode lama.',
            'from' => [1, 1], 'to' => [1, 1],
        ],
        'split' => [
            'label' => 'Pemekaran',
            'hint' => 'Satu Group Divisi dipecah menjadi beberapa Group Divisi.',
            'from' => [1, 1], 'to' => [2, null],
        ],
        'merge' => [
            'label' => 'Peleburan / Penyatuan',
            'hint' => 'Beberapa Group Divisi disatukan menjadi satu Group Divisi.',
            'from' => [2, null], 'to' => [1, 1],
        ],
        'move' => [
            'label' => 'Pindah Direktorat',
            'hint' => 'Kode tetap; Group Divisi pindah ke direktorat lain.',
            'from' => [1, 1], 'to' => [0, 0],
        ],
        'deactivate' => [
            'label' => 'Dihapus / Dinonaktifkan',
            'hint' => 'Group Divisi tidak berlaku lagi (mis. pindah ke induk perusahaan). Data lama tetap ada.',
            'from' => [1, null], 'to' => [0, 0],
        ],
        'reactivate' => [
            'label' => 'Diaktifkan Kembali',
            'hint' => 'Group Divisi yang pernah nonaktif berlaku kembali dengan kode yang sama.',
            'from' => [0, 0], 'to' => [1, 1],
        ],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_date' => 'date'];
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }

    /** "No. SK 012/2026 · efektif 01 Nov 2026" untuk riwayat. */
    public function getReferenceAttribute(): string
    {
        return collect([
            $this->decree_number ? "No. SK {$this->decree_number}" : null,
            'efektif '.$this->effective_date->locale('id')->translatedFormat('d M Y'),
        ])->filter()->implode(' · ');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GroupDivisionChangeItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
