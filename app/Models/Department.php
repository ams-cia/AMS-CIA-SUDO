<?php

namespace App\Models;

use App\Models\Concerns\HasChangeHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Group Divisi PT Citilink Indonesia (tabel departments), di bawah Direktorat.
 * code = kode organisasi (JKTDAQG, ...), position = pejabat (default PIC auditee).
 *
 * Satu baris per kode: kode lama tidak ditimpa, melainkan dinonaktifkan dan ditautkan ke penggantinya
 * lewat Perubahan Struktur (ganti kode, pemekaran, peleburan, pindah direktorat, nonaktif, aktif kembali).
 * Data audit lama tetap menunjuk kode yang berlaku saat itu; form baru hanya menawarkan Group Divisi aktif.
 */
class Department extends Model
{
    use HasChangeHistory;
    use SoftDeletes;

    public const MANUAL_TYPES = ['Soft Copy', 'Hard Copy'];

    public const STATUSES = ['ACTIVE' => 'Aktif', 'INACTIVE' => 'Nonaktif'];

    /** Kode organisasi Internal Audit Group (satu-satunya Group Divisi untuk akun Administrator). */
    public const INTERNAL_AUDIT_CODE = 'JKTDAQG';

    public static function internalAuditId(): ?int
    {
        return static::where('code', self::INTERNAL_AUDIT_CODE)->value('id');
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'active_from' => 'date',
            'active_until' => 'date',
        ];
    }

    /** Urutan resmi daftar unit Citilink. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** Group Divisi aktif (yang ditawarkan pada form). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'ACTIVE');
    }

    public function isActive(): bool
    {
        return ($this->status ?? 'ACTIVE') === 'ACTIVE';
    }

    /**
     * Pilihan dropdown Group Divisi: yang aktif, ditambah Group Divisi yang sedang dipakai data
     * walau sudah nonaktif (agar data lama tetap dapat disimpan tanpa harus diganti).
     *
     * @param  int|array<int, int>|null  $keep
     * @return Collection<int, Department>
     */
    public static function options(int|array|null $keep = null, array $columns = ['*']): Collection
    {
        $keep = array_values(array_filter((array) $keep));

        return static::query()
            ->where(fn (Builder $query) => $query->where('status', 'ACTIVE')->when($keep, fn ($q) => $q->orWhereIn('id', $keep)))
            ->ordered()->get($columns);
    }

    /**
     * Aturan validasi Group Divisi: harus terdaftar dan aktif, kecuali nilai yang sudah tersimpan sebelumnya.
     *
     * @param  int|array<int, int>|null  $keep
     */
    public static function selectableRule(int|array|null $keep = null): Exists
    {
        $keep = array_values(array_filter((array) $keep));

        return Rule::exists('departments', 'id')->whereNull('deleted_at')
            ->where(fn ($query) => $query->where('status', 'ACTIVE')->when($keep, fn ($q) => $q->orWhereIn('id', $keep)));
    }

    /** "Internal Audit Group (JKTDAQG)". */
    public function getLabelAttribute(): string
    {
        return $this->code ? "{$this->name} ({$this->code})" : $this->name;
    }

    /** Label dropdown: nama + kode, diberi tanda bila sudah nonaktif. */
    public function getOptionLabelAttribute(): string
    {
        return $this->label.($this->isActive() ? '' : ' — Nonaktif');
    }

    /** Jumlah data modul lain yang memakai Group Divisi ini. */
    public function usageCounts(): array
    {
        return [
            'Annual Audit' => $this->auditPlans()->count(),
            'SPT' => $this->spts()->count(),
            'Engagement' => $this->engagements()->count(),
            'Temuan' => $this->findings()->count() + $this->divisionFindings()->count(),
            'User' => $this->users()->count(),
        ];
    }

    /* ------------------------------------------------------------------ Riwayat perubahan */

    public static function historyFields(): array
    {
        return [
            'sort_order' => 'No',
            'code' => 'Code',
            'directorate_id' => 'Direktorat',
            'name' => 'Group Divisi',
            'position' => 'Position (Pejabat)',
            'manual_type' => 'Manual Type',
            'status' => 'Status',
            'active_from' => 'Aktif Sejak',
            'active_until' => 'Aktif Sampai',
            'description' => 'Keterangan',
        ];
    }

    public static function historyActions(): array
    {
        return [
            'department.created' => 'Dibuat',
            'department.updated' => 'Diubah',
            'department.deleted' => 'Dihapus',
            'department.structure_changed' => 'Perubahan Struktur',
        ];
    }

    /** No 999 (tanpa nomor urut) dicatat kosong; direktorat, status, dan tanggal dicatat sebagai teks. */
    protected function historyValue(string $field): mixed
    {
        return match ($field) {
            'sort_order' => (int) $this->sort_order >= 999 ? null : $this->sort_order,
            'directorate_id' => $this->directorate_id ? (Directorate::withTrashed()->find($this->directorate_id)?->label) : null,
            'status' => self::STATUSES[$this->status ?? 'ACTIVE'] ?? $this->status,
            'active_from', 'active_until' => $this->{$field}?->locale('id')->translatedFormat('d M Y'),
            default => $this->{$field},
        };
    }

    /* ------------------------------------------------------------------ Lineage (perubahan struktur) */

    /**
     * Peta pendahulu & penerus seluruh Group Divisi dari peristiwa Perubahan Struktur:
     * [department_id => ['predecessors' => [id...], 'successors' => [id...]]].
     *
     * @return array<int, array{predecessors: array<int, int>, successors: array<int, int>}>
     */
    public static function lineageMap(): array
    {
        $map = [];
        $items = GroupDivisionChangeItem::query()->get(['group_division_change_id', 'department_id', 'role'])->groupBy('group_division_change_id');

        foreach ($items as $changeItems) {
            $from = $changeItems->where('role', 'from')->pluck('department_id');
            $to = $changeItems->where('role', 'to')->pluck('department_id');

            foreach ($from as $source) {
                foreach ($to as $target) {
                    if ($source === $target) {
                        continue;
                    }
                    $map[$source]['successors'][] = $target;
                    $map[$target]['predecessors'][] = $source;
                }
            }
        }

        return collect($map)->map(fn (array $links) => [
            'predecessors' => array_values(array_unique($links['predecessors'] ?? [])),
            'successors' => array_values(array_unique($links['successors'] ?? [])),
        ])->all();
    }

    /**
     * Group Divisi aktif yang kini meneruskan Group Divisi nonaktif (menelusuri rantai penerus),
     * mis. JKTDHQG → JKTIDQG. Kosong bila tidak ada penerus.
     *
     * @param  array<int, array{predecessors: array<int, int>, successors: array<int, int>}>  $lineage
     * @param  array<int, string>  $statusById
     * @return array<int, int>
     */
    public static function currentSuccessorIds(int $id, array $lineage, array $statusById): array
    {
        $result = [];
        $queue = $lineage[$id]['successors'] ?? [];
        $seen = [$id => true];

        while ($queue) {
            $next = array_shift($queue);
            if (isset($seen[$next])) {
                continue;
            }
            $seen[$next] = true;

            if (($statusById[$next] ?? null) === 'ACTIVE') {
                $result[] = $next;
            } else {
                array_push($queue, ...($lineage[$next]['successors'] ?? []));
            }
        }

        return $result;
    }

    /* ------------------------------------------------------------------ Relasi */

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class)->withTrashed();
    }

    public function changeItems(): HasMany
    {
        return $this->hasMany(GroupDivisionChangeItem::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function auditPlans()
    {
        return $this->hasMany(AuditPlan::class, 'division_id');
    }

    public function spts()
    {
        return $this->hasMany(Spt::class);
    }

    public function engagements()
    {
        return $this->hasMany(AuditEngagement::class);
    }

    public function findings()
    {
        return $this->hasMany(Finding::class);
    }

    /** Temuan yang menunjuk Group Divisi ini sebagai salah satu Group Divisi Terkait. */
    public function divisionFindings()
    {
        return $this->belongsToMany(Finding::class, 'finding_division');
    }
}
