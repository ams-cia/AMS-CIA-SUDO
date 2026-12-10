<?php

namespace App\Models;

use App\Models\Concerns\SyncsEngagementStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Rekomendasi audit atas temuan (DTS) dan pemantauan tindak lanjutnya.
 * Department & Risk mengikuti temuan terkait; status Overdue diturunkan dari target.
 */
class Recommendation extends Model
{
    use SyncsEngagementStage;

    /** Status tersimpan. */
    public const STATUSES = [
        'Open' => 'Belum ditindaklanjuti',
        'In Progress' => 'Sedang ditindaklanjuti',
        'Closed' => 'Selesai & terverifikasi',
    ];

    /** Status tampilan (termasuk Overdue). */
    public const DISPLAY_STATUSES = ['Open', 'In Progress', 'Overdue', 'Closed'];

    public const LEVELS = ['Extreme', 'High', 'Medium', 'Low'];

    /** Severity temuan (DTS) → tingkat risiko / prioritas rekomendasi. */
    public const SEVERITY_MAP = ['CRITICAL' => 'Extreme', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'];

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
            $recommendation->rec_code ??= static::nextCode((int) now()->year, $recommendation->finding_id);
            $recommendation->status ??= 'Open';
        });

        // Temuan ditutup otomatis bila seluruh rekomendasinya Closed
        static::saved(function (Recommendation $recommendation) {
            $recommendation->syncFinding();
        });
    }

    /**
     * Nomor rekomendasi REC-YYYY-NNN-NN: NNN = nomor audit (satu per engagement / DTS, berurutan per tahun pembuatan),
     * NN = urutan rekomendasi dalam audit itu. Rekomendasi berikutnya atas audit yang sama melanjutkan NN-nya.
     */
    public static function nextCode(int $year, ?int $findingId = null): string
    {
        $group = static::groupCodeFor($findingId);
        if ($group) {
            $last = static::where('rec_code', 'like', $group.'-%')->pluck('rec_code')
                ->map(fn ($code) => (int) substr($code, strlen($group) + 1))->max() ?? 0;

            return $group.'-'.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT);
        }

        return static::nextGroupCode($year).'-01';
    }

    /** "REC-2026-001" — nomor audit dari kode rekomendasi (REC-2026-001-01). */
    public static function groupCode(?string $code): ?string
    {
        return preg_match('/^(REC-\d{4}-\d{3})(?:-\d+)?$/', (string) $code, $m) ? $m[1] : ($code ?: null);
    }

    /** Nomor audit yang sudah dipakai rekomendasi lain atas engagement (atau temuan tanpa engagement) yang sama. */
    private static function groupCodeFor(?int $findingId): ?string
    {
        $finding = $findingId ? Finding::find($findingId) : null;
        if (! $finding) {
            return null;
        }
        $siblings = $finding->audit_engagement_id
            ? Finding::where('audit_engagement_id', $finding->audit_engagement_id)->pluck('id')
            : collect([$finding->id]);
        $code = static::whereIn('finding_id', $siblings)->where('rec_code', 'like', 'REC-____-___-%')->orderBy('rec_code')->value('rec_code');

        return $code ? static::groupCode($code) : null;
    }

    private static function nextGroupCode(int $year): string
    {
        $prefix = "REC-{$year}-";
        $last = static::where('rec_code', 'like', $prefix.'%')->pluck('rec_code')
            ->map(fn ($code) => (int) substr($code, strlen($prefix), 3))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Cadangan (mis. BATL disetujui sementara temuan belum punya rekomendasi): isi dari Matriks Tindak Lanjut
     * Laporan bila sudah diisi, lalu Kesimpulan "Rekomendasi" DTS, selain itu isi "Rekomendasi" temuan (DTS).
     */
    public static function createFromFinding(Finding $finding): ?self
    {
        $mtl = LhpMtlItem::where('finding_id', $finding->id)->whereNotNull('rekomendasi')->latest('updated_at')->first();
        $text = filled($mtl?->rekomendasi) ? $mtl->rekomendasi
            : (filled($finding->kesimpulan_rekomendasi) ? $finding->kesimpulan_rekomendasi : $finding->plainText('rekomendasi'));
        if (blank($text) || $finding->recommendations()->exists()) {
            return null;
        }

        return static::create([
            'finding_id' => $finding->id,
            'recommendation' => $text,
            'temuan' => filled($mtl?->temuan) ? $mtl->temuan : ($finding->kesimpulan_temuan ?: null),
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

    /** Engagement yang tahapnya disinkronkan saat rekomendasi disimpan (seluruh rekomendasi Closed → engagement Closed). */
    public function stageEngagements(): Collection
    {
        return $this->finding()->first()?->stageEngagements() ?? collect();
    }
}
