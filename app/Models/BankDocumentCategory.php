<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori dokumen Audit Bank: kategori audit (KKP, DTS, LHP, Exsum, MTL, BATL) dan
 * kategori Data Pendukung (SOP, Manual, ... dapat ditambah Administrator).
 */
class BankDocumentCategory extends Model
{
    public const GROUP_AUDIT = 'audit';

    public const GROUP_SUPPORTING = 'supporting';

    public const GROUPS = [
        self::GROUP_AUDIT => 'Dokumen Audit',
        self::GROUP_SUPPORTING => 'Data Pendukung',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_core' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeAudit(Builder $query): Builder
    {
        return $query->where('group', self::GROUP_AUDIT);
    }

    public function scopeSupporting(Builder $query): Builder
    {
        return $query->where('group', self::GROUP_SUPPORTING);
    }

    public function isAudit(): bool
    {
        return $this->group === self::GROUP_AUDIT;
    }

    public function documents(): HasMany
    {
        return $this->hasMany(BankDocument::class, 'category_id');
    }
}
