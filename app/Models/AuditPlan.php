<?php

namespace App\Models;

use App\Support\AuditAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class AuditPlan extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    /** Lama rencana penugasan audit dalam hari kerja (tanggal selesai dihitung dari Kalender Kerja). */
    public const DURATION_WORK_DAYS = 90;

    /** Tipe Annual Audit = jenis SPT yang diterbitkan (template DA-00xSPT). */
    public const TYPES = [
        'PKPT' => ['spt_type' => 'DA-001SPT', 'description' => 'Pemeriksaan sesuai Program Kerja Pengawasan Tahunan'],
        'Desk Audit' => ['spt_type' => 'DA-002SPT', 'description' => 'Audit Tujuan Tertentu (desk review dokumen)'],
        'Special Audit' => ['spt_type' => 'DA-003SPT', 'description' => 'Pemeriksaan Khusus berdasarkan indikasi / bukti awal'],
    ];

    /** Status Annual Audit (pilihan pada form, tab daftar, dan panel detail). */
    public const STATUSES = ['Planned', 'In Progress', 'Completed'];

    /** Relasi anggota tim pada SPT. */
    public const TEAM_RELATIONS = ['penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim'];

    /** Priority (kolom risk_level) => label. */
    public const PRIORITIES = ['CRITICAL' => 'Critical', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'];

    /** Awalan Audit ID, mis. AA-2026-001 (AA = Annual Audit). */
    public const CODE_PREFIX = 'AA';

    /** Tahun paling awal yang dapat dipilih pada form (data historis Internal Audit mulai 2017). */
    public const FIRST_YEAR = 2015;

    /** Pilihan Tahun pada form Annual Audit: lima tahun ke depan sampai FIRST_YEAR, terbaru di atas. */
    public static function yearOptions(): array
    {
        return range((int) date('Y') + 5, self::FIRST_YEAR);
    }

    /**
     * Jenis SPT untuk draft dari rencana ini. Tipe lama (Operational, Financial, IT Audit, dst.)
     * adalah rencana tahunan sehingga dipetakan ke PKPT.
     */
    public function sptType(): string
    {
        return self::TYPES[$this->type]['spt_type'] ?? 'DA-001SPT';
    }

    public function typeLabel(): string
    {
        return array_key_exists($this->type, self::TYPES) ? $this->type : 'PKPT';
    }

    protected function casts(): array
    {
        return [
            'objectives' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
            'actual_start_date' => 'date',
            'actual_end_date' => 'date',
            'overall_progress' => 'integer',
            'stage_scores' => 'array',
            'fiscal_year' => 'integer',
        ];
    }

    /* ------------------------------------------------------------------ Progress Keseluruhan */

    /**
     * Tahapan audit dan bobotnya (config/audit.php). Total bobot wajib 100.
     *
     * @return array<string, array{label: string, weight: int|float}>
     */
    public static function stages(): array
    {
        $stages = config('audit.stages', []);
        $total = array_sum(array_column($stages, 'weight'));

        if (abs($total - 100) > 0.001) {
            throw new LogicException("Total bobot tahapan audit harus 100, saat ini {$total}. Periksa config/audit.php.");
        }

        return $stages;
    }

    /**
     * Rincian per tahap: bobot, penilaian (0–100), dan Hasil Progress = bobot × penilaian ÷ 100.
     *
     * @param  array<string, mixed>|null  $scores  penilaian pengganti (untuk menghitung sebelum disimpan)
     * @return array<int, array{key: string, label: string, weight: int|float, score: int, progress: float}>
     */
    public function assessment(?array $scores = null): array
    {
        $scores ??= $this->stage_scores ?? [];
        $rows = [];

        foreach (static::stages() as $key => $stage) {
            $score = max(0, min(100, (int) ($scores[$key] ?? 0)));

            $rows[] = [
                'key' => $key,
                'label' => $stage['label'],
                'weight' => $stage['weight'],
                'score' => $score,
                'progress' => round($stage['weight'] * $score / 100, 2),
            ];
        }

        return $rows;
    }

    /** Progress Keseluruhan = Σ (bobot × penilaian ÷ 100), dibulatkan ke persen terdekat. */
    public function calculateOverallProgress(?array $scores = null): int
    {
        return (int) round(array_sum(array_column($this->assessment($scores), 'progress')));
    }

    /**
     * Progress yang ditampilkan pada daftar & panel Annual Audit: angka tertinggi antara penilaian tahapan
     * (overall_progress, diisi Admin) dan progress Audit Engagement-nya (posisi tahap engagement), sehingga
     * persentase pada kartu Audit Engagement sama dengan yang tampil di daftar.
     */
    public function getDisplayProgressAttribute(): int
    {
        $engagement = (int) ($this->engagements->sortByDesc('id')->first()?->progress ?? 0);

        return max(0, min(100, max((int) $this->overall_progress, $engagement)));
    }

    /** Tahap yang sedang dikerjakan: tahap pertama yang penilaiannya belum 100. */
    public function currentStage(): ?string
    {
        if ($this->overall_progress <= 0) {
            return null;
        }

        foreach ($this->assessment() as $row) {
            if ($row['score'] < 100) {
                return $row['label'];
            }
        }

        return 'Selesai';
    }

    /**
     * Simpan penilaian tahapan, hitung ulang Progress Keseluruhan, lalu sesuaikan status.
     *
     * @param  array<string, mixed>  $scores
     */
    public function applyAssessment(array $scores): void
    {
        $clean = [];
        foreach (array_keys(static::stages()) as $key) {
            $clean[$key] = max(0, min(100, (int) ($scores[$key] ?? 0)));
        }

        $this->stage_scores = $clean;
        $this->overall_progress = $this->calculateOverallProgress($clean);
        $this->refreshStatus();
    }

    /**
     * Status mengikuti progress: 100% = Completed, di atas 0% (atau engagement sudah berjalan) = In Progress.
     * Selama 0% dan belum dimulai, status = Planned.
     */
    public function refreshStatus(): void
    {
        // Data lama berstatus Cancelled (status ini sudah tidak dipakai) tidak diubah otomatis
        if ($this->status === 'Cancelled') {
            $this->save();

            return;
        }

        // Progres mengikuti engagement (engagement Closed = 100% = Completed); penilaian manual lama tetap dihormati
        $engagements = $this->engagements()->get();
        $progress = max((int) $this->overall_progress, (int) ($engagements->sortByDesc('id')->first()?->progress ?? 0));
        $started = $progress > 0 || $engagements->contains(fn (AuditEngagement $engagement) => $engagement->status !== 'Planned');

        $this->status = match (true) {
            $progress >= 100 => 'Completed',
            $started => 'In Progress',
            default => 'Planned',
        };

        // Tanggal realisasi yang sudah terisi (termasuk yang diisi manual) tidak ditimpa
        $this->actual_start_date ??= $started ? today() : null;
        $this->actual_end_date ??= $progress >= 100 ? today() : null;

        $this->save();
    }

    /** Nomor Audit ID berikutnya untuk tahun tertentu, mis. AA-2026-011 (termasuk memperhitungkan data terhapus). */
    public static function nextCode(int $year): string
    {
        $prefix = self::CODE_PREFIX."-{$year}-";
        $last = static::withTrashed()->where('nomor_pkpt', 'like', $prefix.'%')->pluck('nomor_pkpt')
            ->map(fn ($code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /* ------------------------------------------------------------------ Scope */

    /**
     * Annual Audit yang melibatkan user: namanya ada di salah satu SPT-nya. Selama SPT belum dibuat, yang dipakai adalah
     * nama pada Annual Audit-nya (Penanggungjawab, Penyelia, Lead Auditor). Super Admin: semua.
     */
    public function scopeInvolving(Builder $query, User $user): Builder
    {
        if (AuditAccess::seesAll($user)) {
            return $query;
        }

        return $query->where(fn (Builder $query) => $query
            ->whereHas('spts', fn (Builder $spts) => $spts->whereIn('spts.id', AuditAccess::sptIds($user)))
            ->orWhere(fn (Builder $query) => $query->whereDoesntHave('spts')->where(fn (Builder $query) => $query
                ->where('penanggungjawab_id', $user->id)
                ->orWhere('penyelia_id', $user->id)
                ->orWhere('auditor_id', $user->id))));
    }

    /**
     * Pencarian daftar Annual Audit: Audit ID, judul, tipe, status, priority, area/lingkup audit,
     * divisi, dan lead auditor. Tidak membedakan huruf besar/kecil; setiap kata harus cocok.
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $terms = array_values(array_filter(explode(' ', mb_strtolower(trim((string) $search)))));

        foreach ($terms as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';

            $query->where(function (Builder $match) use ($like) {
                foreach (['nomor_pkpt', 'title', 'type', 'status', 'risk_level', 'scope_description', 'objective'] as $column) {
                    $match->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                }

                $match->orWhereHas('division', fn (Builder $division) => $division
                    ->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like]));

                $byName = fn (Builder $user) => $user->where(fn (Builder $name) => $name
                    ->whereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]));

                $match->orWhereHas('auditor', $byName);

                // Tim audit pada SPT rencana ini (yang tampil di kolom Tim Audit)
                foreach (self::TEAM_RELATIONS as $relation) {
                    $match->orWhereHas("spts.{$relation}", $byName);
                }
            });
        }

        return $query;
    }

    /* ------------------------------------------------------------------ Relasi */

    /** Divisi yang diaudit (master unit kerja). */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'division_id');
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auditor_id');
    }

    /** Penyelia yang ditetapkan untuk Annual Audit ini; hanya ia yang dapat membuat SPT-nya. */
    public function penyelia(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penyelia_id');
    }

    /** Penanggungjawab Annual Audit ini (dipilih dari daftar Penanggungjawab saat Annual Audit dibuat). */
    public function penanggungjawab(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penanggungjawab_id');
    }

    /** Membuat Annual Audit: Administrator dan akun di daftar Penanggungjawab. */
    public static function canCreate(User $user): bool
    {
        return $user->isAdministrator() || $user->isPenanggungjawab();
    }

    /** Mengubah Annual Audit (termasuk menetapkan Penyelia): Administrator dan Penanggungjawab Annual Audit ini. */
    public function canEdit(User $user): bool
    {
        return $user->isAdministrator() || ($this->penanggungjawab_id !== null && (int) $this->penanggungjawab_id === (int) $user->id);
    }

    /** Draft SPT dari Annual Audit ini hanya dapat dibuat oleh Penyelia yang ditetapkan. */
    public function canCreateSpt(User $user): bool
    {
        return $this->penyelia_id !== null && (int) $this->penyelia_id === (int) $user->id;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function spts(): HasMany
    {
        return $this->hasMany(Spt::class, 'audit_plan_id');
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(AuditEngagement::class);
    }

    /** SPT terbaru dari rencana ini: sumber susunan tim audit. */
    public function latestSpt(): HasOne
    {
        return $this->hasOne(Spt::class, 'audit_plan_id')->latestOfMany();
    }

    /* ------------------------------------------------------------------ Tim audit */

    /**
     * Susunan tim audit, urut Penanggung Jawab → Penyelia → Ketua Tim → Anggota Tim.
     * Diambil dari SPT terbaru; sebelum SPT dibuat, hanya Ketua Tim (Lead Auditor rencana) yang diketahui.
     *
     * @return array<int, array{role: string, members: array<int, string>}>
     */
    public function auditTeam(): array
    {
        $this->loadMissing(array_merge(['auditor', 'penanggungjawab', 'penyelia'], array_map(fn ($relation) => "latestSpt.{$relation}", self::TEAM_RELATIONS)));
        $spt = $this->latestSpt;

        $names = fn ($users) => collect($users)->filter()->map(fn (User $user) => $user->name)->unique()->values()->all();

        // Sebelum SPT dibuat: Penanggungjawab & Penyelia dari Annual Audit
        return [
            ['role' => 'Penanggung Jawab', 'members' => $names([$spt?->penanggungjawab ?? $this->penanggungjawab])],
            ['role' => 'Penyelia', 'members' => $names([$spt?->penyelia ?? $this->penyelia])],
            ['role' => 'Ketua Tim', 'members' => $names([$spt?->ketuaTim ?? $this->auditor])],
            ['role' => 'Anggota Tim', 'members' => $names($spt?->anggotaTim ?? [])],
        ];
    }

    /* ------------------------------------------------------------------ Tampilan */

    public function getPriorityLabelAttribute(): string
    {
        return self::PRIORITIES[$this->risk_level] ?? (string) $this->risk_level;
    }

    /**
     * Data lengkap untuk side panel detail (JSON). Nilai kosong dikirim sebagai null,
     * tampilan yang menentukan teks penggantinya.
     *
     * @return array<string, mixed>
     */
    public function detailPayload(): array
    {
        $this->loadMissing(['division', 'auditor', 'penanggungjawab', 'penyelia', 'engagements']);

        $date = fn ($value) => $value ? ['value' => $value->toDateString(), 'label' => $value->locale('id')->translatedFormat('d M Y')] : null;
        $engagements = $this->engagements->sortByDesc('id')->values();
        $viewer = auth()->user();

        return [
            'id' => $this->id,
            // Tombol Edit Plan: Administrator & Penanggungjawab Annual Audit ini; Penanggungjawab hanya diganti Administrator
            'can_edit' => $viewer !== null && $this->canEdit($viewer),
            'can_change_penanggungjawab' => $viewer?->isAdministrator() ?? false,
            'penanggungjawab' => $this->penanggungjawab?->formatted_name,
            'penanggungjawab_id' => $this->penanggungjawab_id,
            'audit_id' => $this->nomor_pkpt,
            'title' => $this->title,
            'status' => $this->status,
            'priority' => $this->risk_level,
            'priority_label' => $this->priority_label,
            // Dihitung sistem dari bobot × penilaian tahapan; tidak diisi manual
            'overall_progress' => max(0, min(100, (int) $this->overall_progress)),
            // Angka yang ditampilkan: tertinggi antara penilaian tahapan dan progress Audit Engagement
            'display_progress' => $this->display_progress,
            'current_stage' => $this->currentStage(),
            'assessment' => $this->assessment(),
            'division' => $this->division ? ['id' => $this->division->id, 'name' => $this->division->name, 'code' => $this->division->code] : null,
            'division_id' => $this->division_id,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'lead_auditor' => $this->auditor?->name,
            'penyelia' => $this->penyelia?->formatted_name,
            'penyelia_id' => $this->penyelia_id,
            'team' => $this->auditTeam(),
            'team_source' => $this->latestSpt?->nomor_surat,
            'auditor_id' => $this->auditor_id,
            'planned_start' => $date($this->start_date),
            'planned_end' => $date($this->end_date),
            'actual_start' => $date($this->actual_start_date),
            'actual_end' => $date($this->actual_end_date),
            'objective' => filled($this->objective) ? $this->objective : null,
            'scope' => filled($this->scope_description) ? $this->scope_description : null,
            'remarks' => filled($this->remarks) ? $this->remarks : null,
            'fiscal_year' => $this->fiscal_year,
            'engagements' => $engagements->map(fn (AuditEngagement $engagement) => [
                'code' => $engagement->engagement_code,
                'title' => $engagement->title,
                'stage' => $engagement->current_stage,
                'status' => $engagement->status,
                'progress' => $engagement->progress,
            ])->all(),
            'urls' => [
                'detail' => route('audit-plans.show', $this),
                'update' => route('audit-plans.update', $this),
                'destroy' => route('audit-plans.destroy', $this),
                'assessment' => route('audit-plans.assessment', $this),
                'engagement' => $engagements->isNotEmpty() ? route('audit-engagements.show', $engagements->first()) : null,
                'create_engagement' => route('audit-engagements.create', ['audit_plan' => $this->id]),
            ],
        ];
    }
}
