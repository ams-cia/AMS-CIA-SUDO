<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Temuan audit — Daftar Temuan Sementara (DTS, format DA-006DTS).
 *
 * Alur dokumen (dts_stage): Draft DTS → DTS → Persetujuan DTS → Persetujuan.
 * Status tindak lanjut (Open / In Progress / Overdue / Closed) diturunkan dari rekomendasi & target waktu.
 */
class Finding extends Model
{
    /** Tahapan dokumen DTS beserta tanggung jawab tiap peran. */
    public const STAGES = [
        'Draft DTS' => [
            'description' => 'Penyusunan Draft DTS dari hasil pelaksanaan audit.',
            'roles' => [
                'Anggota Tim' => 'Menyusun Draft DTS berdasarkan hasil pelaksanaan audit dan mengumpulkan data/bukti pendukung.',
                'Ketua Tim' => 'Melakukan review awal terhadap Draft DTS dan memastikan kelengkapan substansi.',
                'Penyelia' => 'Melakukan pemeriksaan dan memberikan arahan terhadap hasil penyusunan Draft DTS.',
                'Penanggungjawab' => '-',
            ],
        ],
        'DTS' => [
            'description' => 'Perbaikan dan validasi DTS berdasarkan hasil review.',
            'roles' => [
                'Anggota Tim' => 'Melakukan perbaikan dan melengkapi DTS berdasarkan hasil review.',
                'Ketua Tim' => 'Memeriksa dan memvalidasi isi DTS sebelum diteruskan.',
                'Penyelia' => 'Melakukan review lanjutan serta memastikan DTS telah sesuai dengan ketentuan.',
                'Penanggungjawab' => '-',
            ],
        ],
        'Persetujuan DTS' => [
            'description' => 'DTS final diajukan untuk persetujuan.',
            'roles' => [
                'Anggota Tim' => 'Menindaklanjuti hasil review apabila terdapat koreksi.',
                'Ketua Tim' => 'Memastikan DTS telah final dan siap diajukan untuk persetujuan.',
                'Penyelia' => 'Memberikan persetujuan/rekomendasi sesuai kewenangannya.',
                'Penanggungjawab' => 'Melakukan pemeriksaan akhir dan memberikan persetujuan sesuai kewenangan.',
            ],
        ],
        'Persetujuan' => [
            'description' => 'DTS disetujui; rekomendasi masuk pemantauan tindak lanjut.',
            'roles' => [
                'Anggota Tim' => 'Menindaklanjuti hasil persetujuan dan melakukan dokumentasi.',
                'Ketua Tim' => 'Memastikan seluruh catatan dan dokumen telah lengkap.',
                'Penyelia' => 'Memastikan proses persetujuan telah sesuai prosedur.',
                'Penanggungjawab' => 'Memberikan persetujuan akhir atas dokumen DTS.',
            ],
        ],
    ];

    public const ROLES = ['Anggota Tim', 'Ketua Tim', 'Penyelia', 'Penanggungjawab'];

    public const SEVERITIES = ['CRITICAL' => 'Critical', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'];

    /** Bagian form yang menerima lampiran: field => [label, kategori Audit Documents]. */
    public const ATTACHMENT_SECTIONS = [
        'kondisi' => ['label' => 'Kondisi', 'category' => 'Audit Evidence'],
        'kriteria' => ['label' => 'Kriteria', 'category' => 'Audit Evidence'],
        'sebab' => ['label' => 'Sebab', 'category' => 'Audit Evidence'],
        'tanggapan_auditee' => ['label' => 'Komentar Pejabat', 'category' => 'Management Response'],
    ];

    /** Status tindak lanjut (tampilan Daftar Temuan Sementara). */
    public const FOLLOW_UP_STATUSES = ['Open', 'In Progress', 'Overdue', 'Closed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reported_date' => 'datetime',
            'closed_date' => 'datetime',
            'target_selesai' => 'date',
            'dts_history' => 'array',
            'ketua_validated_at' => 'datetime',
            'penyelia_approved_at' => 'datetime',
            'final_approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Finding $finding) {
            $finding->nomor_dts ??= static::nextCode((int) ($finding->engagement?->start_date?->year ?? now()->year));
            $finding->dts_stage ??= 'Draft DTS';
        });
    }

    /** Nomor temuan FND-YYYY-NNN. */
    public static function nextCode(int $year): string
    {
        $prefix = "FND-{$year}-";
        $last = static::where('nomor_dts', 'like', $prefix.'%')->pluck('nomor_dts')
            ->map(fn ($code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    public function getRiskLevelAttribute(): string
    {
        return self::SEVERITIES[$this->severity] ?? 'Medium';
    }

    /** Open / In Progress / Overdue / Closed. */
    public function getFollowUpStatusAttribute(): string
    {
        if ($this->status === 'CLOSED') {
            return 'Closed';
        }
        if ($this->status === 'OVERDUE' || ($this->target_selesai && $this->target_selesai->lt(today()))) {
            return 'Overdue';
        }
        $recommendations = $this->relationLoaded('recommendations') ? $this->recommendations : $this->recommendations()->get();

        return $recommendations->contains(fn ($r) => $r->status !== 'Open') ? 'In Progress' : 'Open';
    }

    /** Nomor urut temuan dalam DTS engagement (kolom NO). */
    public function getSequenceAttribute(): int
    {
        if (! $this->audit_engagement_id) {
            return 1;
        }

        return static::where('audit_engagement_id', $this->audit_engagement_id)->where('id', '<=', $this->id)->count();
    }

    /** Pemegang peran DTS (dari SPT engagement; Ketua Tim jatuh ke Lead Auditor). */
    public function roleHolders(): array
    {
        $spt = $this->engagement?->spt ?? $this->spt;

        return [
            'Ketua Tim' => $spt?->ketua_tim_id ?? $this->engagement?->lead_auditor_id,
            'Penyelia' => $spt?->penyelia_id,
            'Penanggungjawab' => $spt?->penanggungjawab_id,
        ];
    }

    /** Peran user pada temuan ini (Admin dianggap memegang semua peran). */
    public function rolesOf(User $user): array
    {
        if ($user->isAdministrator()) {
            return self::ROLES;
        }

        $roles = [];
        foreach ($this->roleHolders() as $role => $userId) {
            if ($userId && (int) $userId === (int) $user->id) {
                $roles[] = $role;
            }
        }

        $spt = $this->engagement?->spt ?? $this->spt;
        if ((int) $this->assigned_to === (int) $user->id || (int) $this->created_by === (int) $user->id
            || ($spt && $spt->anggotaTim()->whereKey($user->id)->exists())) {
            $roles[] = 'Anggota Tim';
        }

        return array_values(array_unique($roles));
    }

    /**
     * Draft DTS disusun oleh Anggota Tim atau Ketua Tim pada SPT engagement (peran di SPT, bukan role akun);
     * Administrator tetap dapat mencatat.
     */
    public static function canCreateFor(AuditEngagement $engagement, User $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }
        $ketuaTimId = $engagement->spt?->ketua_tim_id ?? $engagement->lead_auditor_id;

        return ($ketuaTimId && (int) $ketuaTimId === (int) $user->id) || $engagement->hasAnggotaTim($user);
    }

    /** Engagement tempat user boleh menyusun Draft DTS. */
    public static function creatableEngagements(User $user): Collection
    {
        return AuditEngagement::with('spt.anggotaTim')->get()
            ->filter(fn (AuditEngagement $engagement) => static::canCreateFor($engagement, $user))->values();
    }

    public function isEditable(): bool
    {
        return in_array($this->dts_stage, ['Draft DTS', 'DTS'], true);
    }

    /**
     * Isi DTS diubah oleh Ketua Tim dan Anggota Tim selama masih Draft DTS / DTS (persetujuan tetap
     * mengikuti alur: Ketua Tim, Penyelia, Penanggungjawab); Administrator pada tahap apa pun.
     */
    public function canEdit(User $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        return $this->isEditable() && array_intersect($this->rolesOf($user), ['Ketua Tim', 'Anggota Tim']) !== [];
    }

    public function stageIndex(): int
    {
        return (int) array_search($this->dts_stage, array_keys(self::STAGES), true);
    }

    public function logHistory(string $action, ?User $user, ?string $note = null): void
    {
        $history = $this->dts_history ?? [];
        $history[] = [
            'stage' => $this->dts_stage,
            'action' => $action,
            'by' => $user?->name,
            'note' => $note,
            'at' => now()->toDateTimeString(),
        ];
        $this->dts_history = $history;
    }

    public function spt()
    {
        return $this->belongsTo(Spt::class, 'spt_id');
    }

    public function engagement()
    {
        return $this->belongsTo(AuditEngagement::class, 'audit_engagement_id');
    }

    public function audit()
    {
        return $this->belongsTo(Audit::class);
    }

    public function auditItem()
    {
        return $this->belongsTo(AuditItem::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /** Direktorat temuan (master Direktorat). */
    public function directorate()
    {
        return $this->belongsTo(Directorate::class)->withTrashed();
    }

    /** Group Divisi terkait temuan (boleh lebih dari satu). */
    public function divisions()
    {
        return $this->belongsToMany(Department::class, 'finding_division')->orderBy('sort_order')->orderBy('name');
    }

    /** "Finance, IT, Human Capital". */
    public function getDivisionNamesAttribute(): string
    {
        return $this->divisions->pluck('name')->implode(', ');
    }

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ketuaValidator()
    {
        return $this->belongsTo(User::class, 'ketua_validated_by');
    }

    public function penyeliaApprover()
    {
        return $this->belongsTo(User::class, 'penyelia_approved_by');
    }

    public function finalApprover()
    {
        return $this->belongsTo(User::class, 'final_approved_by');
    }

    public function evidenceItems()
    {
        return $this->hasMany(EvidenceItem::class);
    }

    public function correctiveActions()
    {
        return $this->hasMany(CorrectiveAction::class);
    }

    public function recommendations()
    {
        return $this->hasMany(Recommendation::class);
    }

    /** Dokumen unggahan terkait (Audit Documents) di luar lampiran form. */
    public function documents()
    {
        return $this->hasMany(AuditDocument::class)->whereNull('superseded_at')->whereNull('finding_section');
    }

    /** Lampiran form per bagian (Kondisi / Kriteria / Sebab / Komentar Pejabat). */
    public function attachments()
    {
        return $this->hasMany(AuditDocument::class)->whereNull('superseded_at')->whereNotNull('finding_section')->orderBy('id');
    }

    /** Kertas kerja (KKP) sumber temuan. */
    public function workingPaper()
    {
        return $this->hasOne(WorkingPaper::class);
    }
}
