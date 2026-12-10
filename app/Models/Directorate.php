<?php

namespace App\Models;

use App\Models\Concerns\HasChangeHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Direktorat PT Citilink Indonesia (BOD, DZ, DN, DF, DI, DO, ...), di atas Group Divisi.
 * Group Divisi menunjuk direktoratnya saat ini; laporan selalu mengikuti direktorat terkini.
 */
class Directorate extends Model
{
    use HasChangeHistory;
    use SoftDeletes;

    public const STATUSES = ['ACTIVE' => 'Aktif', 'INACTIVE' => 'Nonaktif'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public static function historyFields(): array
    {
        return [
            'sort_order' => 'No',
            'code' => 'Kode Direktorat',
            'name' => 'Direktorat',
            'position' => 'Pejabat',
            'status' => 'Status',
            'description' => 'Keterangan',
        ];
    }

    public static function historyActions(): array
    {
        return [
            'directorate.created' => 'Dibuat',
            'directorate.updated' => 'Diubah',
            'directorate.deleted' => 'Dihapus',
        ];
    }

    protected function historyValue(string $field): mixed
    {
        return match ($field) {
            'sort_order' => (int) $this->sort_order >= 999 ? null : $this->sort_order,
            'status' => self::STATUSES[$this->status] ?? $this->status,
            default => $this->{$field},
        };
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'ACTIVE');
    }

    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    /** "DZ — Direktur Utama". */
    public function getLabelAttribute(): string
    {
        return "{$this->code} — {$this->name}";
    }

    /**
     * Pilihan dropdown: direktorat aktif, ditambah direktorat yang sedang dipakai walau sudah nonaktif.
     *
     * @param  int|array<int, int|string>|null  $keepIds
     */
    public static function options(int|array|null $keepIds = null)
    {
        $keepIds = array_filter((array) $keepIds);

        return static::query()->where(fn (Builder $query) => $query->where('status', 'ACTIVE')->when($keepIds, fn ($q) => $q->orWhereIn('id', $keepIds)))
            ->ordered()->get();
    }

    /** Jumlah data yang memakai direktorat ini. */
    public function usageCounts(): array
    {
        return [
            'Group Divisi' => $this->departments()->count(),
            // Temuan dapat menunjuk beberapa direktorat (checklist Direktorat pada DTS)
            'Temuan' => $this->findings()->count() + $this->checkedFindings()->where('findings.directorate_id', '!=', $this->id)->count(),
        ];
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /** Temuan yang menunjuk direktorat ini (pilihan Direktorat pada Daftar Temuan Sementara). */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /** Temuan yang mencentang direktorat ini (Direktorat pada DTS boleh lebih dari satu). */
    public function checkedFindings(): BelongsToMany
    {
        return $this->belongsToMany(Finding::class, 'directorate_finding');
    }
}
