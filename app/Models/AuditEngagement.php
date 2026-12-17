<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPortal;
use App\Notifications\AuditActivity;
use App\Support\AuditAccess;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class AuditEngagement extends Model
{
    use BelongsToPortal;

    /**
     * Alur engagement dari kiri ke kanan (urutan = urutan lifecycle):
     * 1 SPT → 2 Audit Program → 3 KKP → 4 DTS → 5 LHA → 6 Executive Summary → 7 Monitoring Tindak Lanjut.
     * Kunci = nilai current_stage; 'label' = nama lengkap, 'code' = singkatan, 'module' = fitur AMS keluaran tahap.
     */
    public const STAGES = [
        'SPT' => ['label' => 'Surat Perintah Tugas', 'code' => 'SPT', 'short' => 'SPT', 'description' => 'Surat Perintah Tugas diterbitkan dan tim audit ditetapkan.', 'module' => 'SPT'],
        'Audit Program' => ['label' => 'Audit Program', 'code' => 'AP', 'short' => 'Audit Program', 'description' => 'Penyusunan dan pelaksanaan prosedur Audit Program.', 'module' => 'Audit Program'],
        'KKP' => ['label' => 'Kertas Kerja Pemeriksaan', 'code' => 'KKP', 'short' => 'KKP', 'description' => 'Penyusunan Kertas Kerja Pemeriksaan dan peninjauan oleh Ketua Tim.', 'module' => 'Kertas Kerja Pemeriksaan'],
        'DTS' => ['label' => 'Daftar Temuan Sementara', 'code' => 'DTS', 'short' => 'DTS', 'description' => 'Penyusunan Daftar Temuan Sementara dan tanggapan Group Divisi.', 'module' => 'Daftar Temuan Sementara'],
        'LHA' => ['label' => 'Laporan Hasil Audit', 'code' => 'LHA', 'short' => 'LHA', 'description' => 'Penerbitan Laporan Hasil Audit.', 'module' => 'Laporan Audit'],
        'Executive Summary' => ['label' => 'Executive Summary', 'code' => 'EXSUM', 'short' => 'EXSUM', 'description' => 'Ringkasan eksekutif hasil audit PKPT untuk Direktur Utama (rating temuan & lesson learned).', 'module' => 'Laporan Audit'],
        'Monitoring Tindak Lanjut' => ['label' => 'Monitoring Tindak Lanjut', 'code' => 'MTL', 'short' => 'MTL', 'description' => 'Monitoring tindak lanjut rekomendasi oleh Group Divisi.', 'module' => 'Follow Up'],
    ];

    /** Penutupan engagement setelah tahap terakhir (bukan bagian dari 7 tahap alur). */
    public const CLOSED = 'Closed';

    public const STATUSES = ['Planned', 'In Progress', 'Closed'];

    protected $guarded = [];

    /** Perubahan tahap berikutnya dilakukan sistem (riwayat tahap mencatat "Otomatis"). */
    protected bool $stageChangedAutomatically = false;

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'stage_history' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AuditEngagement $engagement) {
            $engagement->engagement_code ??= static::nextCode((int) $engagement->start_date->year);
            $engagement->current_stage ??= array_key_first(self::STAGES);
        });

        // Catat riwayat setiap kali tahap berubah
        static::saving(function (AuditEngagement $engagement) {
            if ($engagement->isDirty('current_stage') || ! $engagement->exists) {
                $history = $engagement->stage_history ?? [];
                $history[] = [
                    'stage' => $engagement->current_stage,
                    'at' => now()->toDateTimeString(),
                    'by' => $engagement->stageChangedAutomatically ? 'Otomatis' : auth()->user()?->name,
                    'auto' => $engagement->stageChangedAutomatically,
                ];
                $engagement->stage_history = $history;
            }
        });

        // Sinkron status Annual Audit asal
        static::saved(function (AuditEngagement $engagement) {
            $engagement->syncAuditPlan();
        });

        // Engagement baru langsung menyesuaikan tahap dengan dokumen yang sudah ada (mis. SPT sudah disetujui)
        static::created(function (AuditEngagement $engagement) {
            $engagement->syncStage();
        });
    }

    /**
     * Tahap yang seharusnya dicapai berdasarkan keluaran tiap modul (tanpa tombol "lanjut tahap"):
     * 2 Audit Program  — SPT disetujui (atau Audit Program sudah disusun);
     * 3 KKP            — Audit Program Completed (approved Penanggung Jawab & AP bertanda tangan diunggah);
     * 4 DTS            — seluruh KKP engagement Reviewed;
     * 5 LHA            — seluruh temuan DTS sampai tahap Persetujuan, atau LHP sudah mulai disusun;
     * 6 EXSUM          — LHP PKPT disetujui, EXSUM belum Final (hanya PKPT; Desk Audit / Special Audit melewati tahap ini);
     * 7 MTL            — LHP disetujui (PKPT: dan EXSUM sudah Final);
     * Closed           — tahap 7 tercapai dan tidak ada rekomendasi yang masih terbuka.
     */
    public function automaticStage(): string
    {
        $spt = $this->spt()->first();
        $procedures = $this->procedures()->get();
        $papers = $this->workingPapers()->pluck('status');
        $findings = $this->stageFindings()->pluck('dts_stage');
        $lhps = $spt ? $spt->lhps()->get() : collect();
        $lhpApproved = $lhps->contains(fn (Lhp $lhp) => $lhp->isApproved());
        $openRecommendations = $lhpApproved && Recommendation::where('status', '!=', 'Closed')
            ->whereHas('finding', fn ($query) => $this->scopeStageFindings($query))->exists();
        // EXSUM hanya untuk PKPT: Laporan selesai bila EXSUM sudah Final; jenis audit lain melewati tahap EXSUM
        $reportDone = $lhpApproved && (! Exsum::appliesToSpt($spt) || Exsum::where('spt_id', $spt->id)->where('status', 'FINAL')->exists());

        return match (true) {
            $reportDone && ! $openRecommendations => self::CLOSED,
            $reportDone => 'Monitoring Tindak Lanjut',
            $lhpApproved => 'Executive Summary',
            $lhps->isNotEmpty() || ($findings->isNotEmpty() && $findings->every(fn ($stage) => in_array($stage, ['Persetujuan', 'Ditolak'], true)) && $findings->contains('Persetujuan')) => 'LHA',
            $papers->isNotEmpty() && $papers->every(fn ($status) => $status === 'Reviewed') => 'DTS',
            $procedures->isNotEmpty() && $procedures->every(fn (AuditProcedure $procedure) => $procedure->isSigned()) => 'KKP',
            $procedures->isNotEmpty() || $spt?->status === 'APPROVED' => 'Audit Program',
            default => array_key_first(self::STAGES),
        };
    }

    /**
     * Majukan tahap otomatis bila dokumen modul sudah memenuhi syarat. Tahap tidak pernah mundur
     * (mis. Audit Program dibuka kembali), sehingga riwayat dan engagement lama tetap utuh.
     */
    public function syncStage(): bool
    {
        $target = $this->automaticStage();
        if (array_search($target, self::stageOptions(), true) <= $this->stageIndex()) {
            return false;
        }

        $from = $this->current_stage;
        $this->stageChangedAutomatically = true;
        $this->current_stage = $target;
        $this->save();
        $this->stageChangedAutomatically = false;

        $this->loadMissing(['lead', 'spt.penyelia', 'spt.penanggungjawab']);
        (new AuditActivity(
            'engagement',
            "Engagement masuk tahap {$target}",
            "{$this->engagement_code} — {$this->title}: {$from} → {$target} (otomatis).",
            route('audit-engagements.show', $this),
            important: $target === self::CLOSED,
        ))->sendTo($this->lead, $this->spt?->penyelia, $this->spt?->penanggungjawab);

        return true;
    }

    /** Temuan (DTS) engagement, termasuk temuan lama yang hanya terhubung melalui SPT. */
    public function stageFindings(): Builder
    {
        return $this->scopeStageFindings(Finding::query());
    }

    private function scopeStageFindings(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('audit_engagement_id', $this->id)
            ->when($this->spt_id, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('audit_engagement_id')->where('spt_id', $this->spt_id))));
    }

    /**
     * Engagement sebuah SPT. Bila belum ada, dibuat otomatis dari isi SPT (judul, divisi, periode,
     * Ketua Tim sebagai Lead Auditor) — dipakai saat Ketua Tim mulai menyusun Audit Program dari SPT
     * yang sudah disetujui, sehingga tidak perlu menunggu engagement dibuat Administrator.
     */
    public static function ensureForSpt(Spt $spt, ?User $by = null): self
    {
        $start = $spt->tanggal_mulai ?? $spt->tanggal_surat ?? today();

        return static::where('spt_id', $spt->id)->orderBy('id')->first() ?? static::create([
            'audit_plan_id' => $spt->audit_plan_id,
            'spt_id' => $spt->id,
            'title' => $spt->perihal,
            'department_id' => $spt->department_id,
            'lead_auditor_id' => $spt->ketua_tim_id,
            'start_date' => $start,
            'end_date' => $spt->tanggal_selesai ?? $start,
            'current_stage' => 'Audit Program',
            'created_by' => $by?->id,
        ]);
    }

    /**
     * Audit Program engagement sudah Completed: ada prosedurnya dan seluruhnya disetujui Penanggung Jawab
     * serta AP bertanda tangan sudah diunggah Ketua Tim. Saat itu engagement masuk tahap KKP dan KKP dapat dibuat.
     */
    public function auditProgramCompleted(): bool
    {
        return $this->procedures->isNotEmpty() && $this->procedures->every(fn (AuditProcedure $procedure) => $procedure->isSigned());
    }

    /**
     * KKP sudah dapat dibuat: Audit Reguler setelah Audit Program Completed; Audit Khusus (Riksus, tanpa
     * Audit Program) setelah SPT-nya disetujui.
     */
    public function readyForKkp(): bool
    {
        return $this->isRiksus() ? $this->spt?->status === 'APPROVED' : $this->auditProgramCompleted();
    }

    /** Engagement yang dokumen auditnya boleh dilihat user: namanya ada di SPT-nya, atau Super Admin. */
    public function scopeOpenTo(Builder $query, User $user): Builder
    {
        return AuditAccess::seesAll($user) ? $query : $query->whereIn($this->qualifyColumn('id'), AuditAccess::engagementIds($user));
    }

    /** User tercatat sebagai Anggota Tim pada SPT engagement ini. */
    public function hasAnggotaTim(User $user): bool
    {
        return (bool) $this->spt?->anggotaTim->contains('id', $user->id);
    }

    public static function nextCode(int $year): string
    {
        $prefix = "AE-{$year}-";
        // Urutan nomor bersama seluruh portal (Reguler & Audit Khusus): kode unik di tabel
        $last = static::withoutGlobalScope(self::PORTAL_SCOPE)->where('engagement_code', 'like', $prefix.'%')->pluck('engagement_code')
            ->map(fn ($code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Pilihan current_stage: 7 tahap alur + Closed. */
    public static function stageOptions(): array
    {
        return [...array_keys(self::STAGES), self::CLOSED];
    }

    /** Info tahap (label, kode, deskripsi), termasuk Closed. */
    public static function stageMeta(string $stage): array
    {
        return self::STAGES[$stage] ?? [
            'label' => 'Engagement Ditutup', 'code' => 'Closed', 'short' => 'Closed',
            'description' => 'Seluruh tahap selesai dan engagement ditutup.', 'module' => '-',
        ];
    }

    /** Posisi tahap (0 = SPT); Closed berada setelah tahap terakhir. */
    public function stageIndex(): int
    {
        return (int) array_search($this->current_stage, self::stageOptions(), true);
    }

    /** SPT = Planned, Closed = Closed, selain itu In Progress. */
    public function getStatusAttribute(): string
    {
        return match ($this->current_stage) {
            array_key_first(self::STAGES) => 'Planned',
            self::CLOSED => 'Closed',
            default => 'In Progress',
        };
    }

    /** Penyelesaian siklus engagement (posisi tahap), terpisah dari Progress Keseluruhan Annual Audit. */
    public function getProgressAttribute(): int
    {
        return (int) round($this->stageIndex() / count(self::STAGES) * 100);
    }

    /** Tahap berikutnya; setelah Monitoring Tindak Lanjut adalah Closed. */
    public function nextStage(): ?string
    {
        return self::stageOptions()[$this->stageIndex() + 1] ?? null;
    }

    /** Waktu tahap dicapai terakhir kali (dari riwayat). */
    public function reachedAt(string $stage): ?string
    {
        $entries = array_values(array_filter($this->stage_history ?? [], fn ($h) => ($h['stage'] ?? null) === $stage));

        return $entries ? end($entries)['at'] : null;
    }

    /** Status Annual Audit asal ikut berubah saat engagement mulai berjalan (progress dihitung di Annual Audit). */
    public function syncAuditPlan(): void
    {
        $this->auditPlan?->refreshStatus();
    }

    public function auditPlan(): BelongsTo
    {
        return $this->belongsTo(AuditPlan::class);
    }

    public function spt(): BelongsTo
    {
        return $this->belongsTo(Spt::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Kertas Kerja Pemeriksaan. */
    public function workingPapers(): HasMany
    {
        return $this->hasMany(WorkingPaper::class);
    }

    /**
     * Tim audit engagement = tim SPT terkait (Penyelia, Ketua Tim, Anggota Tim) + Lead Auditor.
     * Tanpa SPT, hanya Lead Auditor.
     */
    public function auditTeam(): Collection
    {
        $team = $this->spt ? $this->spt->auditTeam() : collect();

        if ($this->lead && ! $team->contains('id', $this->lead->id)) {
            $team->push(['id' => $this->lead->id, 'name' => $this->lead->name, 'code' => $this->lead->employee_code, 'roles' => ['Lead Auditor']]);
        }

        return $team->values();
    }

    public function isTeamMember(?int $userId): bool
    {
        return $userId !== null && $this->auditTeam()->contains('id', $userId);
    }

    /** Temuan audit (DTS). */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class, 'audit_engagement_id');
    }

    /** Prosedur Audit Program (tahap 2). */
    public function procedures(): HasMany
    {
        return $this->hasMany(AuditProcedure::class);
    }

    /**
     * Judul Audit Program = Sasaran (kolom area) Audit Program engagement ini.
     * Dipakai sebagai judul pada tabel KKP dan DTS; null bila Audit Program belum dibuat/diisi.
     */
    public function getAuditProgramTitleAttribute(): ?string
    {
        $title = $this->procedures->sortBy('procedure_code')
            ->map(fn (AuditProcedure $procedure) => trim(RichText::plain($procedure->area)))
            ->first(fn (string $area) => $area !== '');

        return $title ?: null;
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_auditor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
