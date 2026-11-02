<?php

namespace App\Models;

use App\Support\AuditTrail;
use App\Support\Risk\RiskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Register risiko per divisi/unit kerja. Risk Score = Likelihood × Impact (matriks 5×5),
 * Risk Level mengikuti master RiskLevel. Perhitungan ada di sini, sehingga input manual
 * dan import selalu menghasilkan nilai yang sama.
 */
class RiskAssessment extends Model
{
    use SoftDeletes;

    /** Divisi Internal Audit (data lama, kolom division_code). */
    public const DIVISIONS = [
        'DAC' => 'Commercial Technology and IT Audit Division',
        'DAP' => 'Planning and Special Audit Division',
        'DAO' => 'Operation Organization and Financial Audit Division',
    ];

    /** Jenis risiko. */
    public const CATEGORIES = [
        'IT Risk',
        'Financial Risk',
        'Operational Risk',
        'Compliance Risk',
        'Strategic Risk',
        'Fraud Risk',
        'Safety Risk',
        'Reputational Risk',
    ];

    public const LIKELIHOOD = [
        1 => ['label' => 'Rare', 'description' => 'Hampir tidak mungkin terjadi; hanya dalam keadaan luar biasa (< 5%).'],
        2 => ['label' => 'Unlikely', 'description' => 'Kecil kemungkinan terjadi dalam periode audit (5–25%).'],
        3 => ['label' => 'Possible', 'description' => 'Dapat terjadi sewaktu-waktu (25–50%).'],
        4 => ['label' => 'Likely', 'description' => 'Kemungkinan besar terjadi pada sebagian besar keadaan (50–90%).'],
        5 => ['label' => 'Almost Certain', 'description' => 'Diperkirakan terjadi pada hampir semua keadaan (> 90%).'],
    ];

    public const IMPACT = [
        1 => ['label' => 'Insignificant', 'description' => 'Dampak dapat diabaikan; tidak mengganggu operasi maupun keuangan.'],
        2 => ['label' => 'Minor', 'description' => 'Dampak kecil; tertangani oleh prosedur rutin unit terkait.'],
        3 => ['label' => 'Moderate', 'description' => 'Dampak sedang; memerlukan perhatian manajemen dan tindakan korektif.'],
        4 => ['label' => 'Major', 'description' => 'Dampak besar terhadap keuangan, operasi, kepatuhan, atau reputasi.'],
        5 => ['label' => 'Severe', 'description' => 'Dampak sangat serius; mengancam kelangsungan operasi atau keselamatan.'],
    ];

    public const CONTROL_EFFECTIVENESS = [
        'Effective' => 'Kontrol dirancang dan berjalan dengan baik.',
        'Partially Effective' => 'Kontrol ada, namun belum sepenuhnya memitigasi risiko.',
        'Ineffective' => 'Kontrol tidak berjalan atau tidak memadai.',
        'Not Assessed' => 'Efektivitas kontrol belum dinilai.',
    ];

    /** Status mitigasi. */
    public const STATUSES = ['Open', 'In Progress', 'Closed'];

    /** Kolom yang nilainya dicatat pada audit trail (sebelum/sesudah). */
    private const AUDITED = [
        'year', 'department_id', 'unit_name', 'risk_owner', 'process', 'category', 'title', 'description', 'cause',
        'impact_description', 'control_description', 'control_effectiveness', 'likelihood', 'impact', 'risk_score',
        'risk_level', 'mitigation', 'action_plan', 'pic', 'target_date', 'status', 'notes',
    ];

    /** Dimatikan sementara saat import massal: satu entri audit trail per import, bukan per baris. */
    private static bool $auditTrailEnabled = true;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'likelihood' => 'integer',
            'impact' => 'integer',
            'risk_score' => 'integer',
            'target_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (RiskAssessment $risk) {
            $risk->risk_code ??= static::nextCode();
            $risk->year ??= (int) now()->year;
            $risk->status ??= self::STATUSES[0];
            $risk->control_effectiveness ??= 'Not Assessed';
            $risk->created_by ??= Auth::id();
        });

        // Skor & tingkat risiko selalu dihitung dari Likelihood × Impact
        static::saving(function (RiskAssessment $risk) {
            $risk->risk_score = (int) $risk->likelihood * (int) $risk->impact;
            $risk->risk_level = static::levelForScore($risk->risk_score);
        });

        static::updating(function (RiskAssessment $risk) {
            $risk->updated_by = Auth::id() ?? $risk->updated_by;
        });

        static::created(fn (RiskAssessment $risk) => $risk->audit('risk.created', ['after' => $risk->auditSnapshot()]));

        static::updated(function (RiskAssessment $risk) {
            $changed = array_intersect(array_keys($risk->getChanges()), self::AUDITED);

            if ($changed === []) {
                return;
            }

            $before = $after = [];
            foreach ($changed as $field) {
                $before[$field] = static::auditValue($risk->getOriginal($field));
                $after[$field] = static::auditValue($risk->getAttribute($field));
            }

            $risk->audit('risk.updated', ['before' => $before, 'after' => $after]);
        });

        static::deleting(function (RiskAssessment $risk) {
            if (! $risk->isForceDeleting() && Auth::id()) {
                $risk->forceFill(['deleted_by' => Auth::id()])->saveQuietly();
            }
        });

        static::deleted(fn (RiskAssessment $risk) => $risk->audit('risk.deleted', ['before' => $risk->auditSnapshot()]));
    }

    /* ------------------------------------------------------------------ Perhitungan */

    public static function levelForScore(int $score): string
    {
        return RiskLevel::nameForScore($score);
    }

    public static function nextCode(): string
    {
        $last = static::withTrashed()->where('risk_code', 'like', 'RA-%')->pluck('risk_code')
            ->map(fn ($code) => (int) substr($code, 3))
            ->max() ?? 0;

        return sprintf('RA-%03d', $last + 1);
    }

    /**
     * Risiko lain dengan kombinasi Tahun + Divisi + Proses + Risiko yang sama (aturan duplikasi).
     */
    public static function duplicateOf(int $year, ?int $departmentId, string $process, string $title, ?int $ignoreId = null): ?self
    {
        return static::query()
            ->where('year', $year)
            ->where('department_id', $departmentId)
            ->whereRaw('LOWER(TRIM(process)) = ?', [static::normalize($process)])
            ->whereRaw('LOWER(TRIM(title)) = ?', [static::normalize($title)])
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->first();
    }

    public static function normalize(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /** Jalankan $callback tanpa mencatat audit trail per baris (dipakai import massal). */
    public static function withoutAuditTrail(callable $callback): mixed
    {
        $previous = self::$auditTrailEnabled;
        self::$auditTrailEnabled = false;

        try {
            return $callback();
        } finally {
            self::$auditTrailEnabled = $previous;
        }
    }

    /* ------------------------------------------------------------------ Scope */

    /** Batasi ke divisi user bila kelompok aksesnya hanya boleh melihat divisi sendiri. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $departmentId = RiskAccess::scopedDepartmentId($user);

        return $departmentId === null ? $query : $query->where('department_id', $departmentId);
    }

    /**
     * Filter daftar & dashboard: q, year, department, level, status, category.
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['q'] ?? ''));

        return $query
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

                // whereLike: tidak peka huruf besar/kecil di MySQL maupun PostgreSQL (ILIKE)
                $query->where(fn (Builder $inner) => $inner
                    ->whereLike('risk_code', $like)
                    ->orWhereLike('title', $like)
                    ->orWhereLike('process', $like)
                    ->orWhereLike('mitigation', $like)
                    ->orWhereLike('pic', $like)
                    ->orWhereLike('risk_owner', $like)
                    ->orWhereLike('unit_name', $like)
                    ->orWhereHas('department', fn (Builder $department) => $department->whereLike('name', $like)->orWhereLike('code', $like)));
            })
            ->when($filters['year'] ?? null, fn (Builder $query, $year) => $query->where('year', (int) $year))
            ->when($filters['department'] ?? null, fn (Builder $query, $department) => $department === 'none'
                ? $query->whereNull('department_id')
                : $query->where('department_id', (int) $department))
            ->when($filters['level'] ?? null, fn (Builder $query, $level) => $query->where('risk_level', $level))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn (Builder $query, $category) => $query->where('category', $category));
    }

    /* ------------------------------------------------------------------ Relasi */

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    /* ------------------------------------------------------------------ Accessor */

    /** Nama divisi pemilik risiko; data lama tanpa divisi memakai nama divisi audit. */
    public function getDivisionNameAttribute(): string
    {
        return $this->department?->name
            ?? self::DIVISIONS[$this->division_code]
            ?? 'Belum ditetapkan';
    }

    public function getLikelihoodLabelAttribute(): string
    {
        return self::LIKELIHOOD[$this->likelihood]['label'] ?? '-';
    }

    public function getImpactLabelAttribute(): string
    {
        return self::IMPACT[$this->impact]['label'] ?? '-';
    }

    /** Target mitigasi sudah lewat tetapi belum selesai. */
    public function getIsOverdueAttribute(): bool
    {
        return $this->target_date !== null && $this->status !== 'Closed' && $this->target_date->isBefore(today());
    }

    /* ------------------------------------------------------------------ Audit trail */

    /**
     * @param  array<string, mixed>  $changes
     */
    private function audit(string $action, array $changes): void
    {
        if (self::$auditTrailEnabled) {
            AuditTrail::record($action, $this, ['risk_code' => $this->risk_code] + $changes);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(): array
    {
        $snapshot = [];
        foreach (self::AUDITED as $field) {
            $snapshot[$field] = static::auditValue($this->getAttribute($field));
        }

        return $snapshot;
    }

    private static function auditValue(mixed $value): mixed
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
    }
}
