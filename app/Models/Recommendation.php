<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rekomendasi audit atas temuan (DTS) dan pemantauan tindak lanjutnya.
 * Department & Risk mengikuti temuan terkait; status Overdue diturunkan dari target.
 */
class Recommendation extends Model
{
    /** Status tersimpan. */
    public const STATUSES = [
        'Open' => 'Belum ditindaklanjuti',
        'In Progress' => 'Sedang ditindaklanjuti',
        'Closed' => 'Selesai & terverifikasi',
    ];

    /** Status tampilan (termasuk Overdue). */
    public const DISPLAY_STATUSES = ['Open', 'In Progress', 'Overdue', 'Closed'];

    public const LEVELS = ['Critical', 'High', 'Medium', 'Low'];

    /** Severity temuan (DTS) → tingkat risiko / prioritas rekomendasi. */
    public const SEVERITY_MAP = ['CRITICAL' => 'Critical', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'started_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Recommendation $recommendation) {
            $recommendation->rec_code ??= static::nextCode((int) now()->year);
            $recommendation->status ??= 'Open';
        });

        // Temuan ditutup otomatis bila seluruh rekomendasinya Closed
        static::saved(function (Recommendation $recommendation) {
            $recommendation->syncFinding();
        });
    }

    public static function nextCode(int $year): string
    {
        $prefix = "REC-{$year}-";
        $last = static::where('rec_code', 'like', $prefix.'%')->pluck('rec_code')
            ->map(fn ($code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Buat rekomendasi otomatis dari isi "Rekomendasi" temuan (DTS). */
    public static function createFromFinding(Finding $finding): ?self
    {
        if (blank($finding->rekomendasi) || $finding->recommendations()->exists()) {
            return null;
        }

        return static::create([
            'finding_id' => $finding->id,
            'recommendation' => $finding->rekomendasi,
            'priority' => self::SEVERITY_MAP[$finding->severity] ?? 'Medium',
            'pic' => $finding->pic ?: ($finding->department->position ?? 'Pimpinan '.($finding->department->name ?? 'Group Divisi')),
            'target_date' => $finding->target_selesai ?? now()->addDays(30),
            'created_by' => $finding->created_by,
        ]);
    }

    /**
     * MTL disusun Penyelia SPT bersama Draft LHP: ia menambah / mengubah rekomendasi temuan SPT-nya
     * selama LHP SPT itu belum disetujui Penanggungjawab. Administrator kapan saja.
     */
    public static function canManageFor(?Finding $finding, User $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }
        $spt = $finding?->spt ?? $finding?->engagement?->spt;

        return $spt !== null && $spt->penyelia_id !== null && (int) $spt->penyelia_id === (int) $user->id
            && ! Lhp::where('spt_id', $spt->id)->whereIn('status', ['APPROVED', 'FINAL'])->exists();
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'Closed' && (bool) $this->target_date?->lt(today());
    }

    public function getDisplayStatusAttribute(): string
    {
        return $this->isOverdue() ? 'Overdue' : $this->status;
    }

    /** Tingkat risiko = severity temuan terkait. */
    public function getRiskLevelAttribute(): string
    {
        return self::SEVERITY_MAP[$this->finding?->severity] ?? 'Medium';
    }

    public function syncFinding(): void
    {
        $finding = $this->finding;

        if (! $finding) {
            return;
        }

        $allClosed = ! $finding->recommendations()->where('status', '!=', 'Closed')->exists();

        if ($allClosed && $finding->status !== 'CLOSED') {
            $finding->forceFill(['status' => 'CLOSED', 'closed_date' => now()])->save();
        } elseif (! $allClosed && $finding->status === 'CLOSED') {
            $finding->forceFill(['status' => 'LHP_FINAL', 'closed_date' => null])->save();
        }
    }

    /** Dokumen unggahan terkait (Audit Documents). */
    public function documents(): HasMany
    {
        return $this->hasMany(AuditDocument::class)->whereNull('superseded_at');
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
