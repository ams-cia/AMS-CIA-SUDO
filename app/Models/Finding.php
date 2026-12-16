<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPortal;
use App\Models\Concerns\RestrictedToSpt;
use App\Models\Concerns\SyncsEngagementStage;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Collection;

/**
 * Temuan audit — Daftar Temuan Sementara (DTS, format DA-006DTS).
 *
 * Alur dokumen (dts_stage): Draft DTS —(Ketua Tim: review)→ DTS —(Penyelia: setujui)→ Persetujuan.
 * Penanggungjawab hanya melihat DTS.
 * Status tindak lanjut (Open / In Progress / Overdue / Closed) diturunkan dari rekomendasi & target waktu.
 */
class Finding extends Model
{
    use BelongsToPortal;
    use RestrictedToSpt;
    use SyncsEngagementStage;

    /** Tahapan dokumen DTS beserta tanggung jawab tiap peran. */
    public const STAGES = [
        'Draft DTS' => [
            'description' => 'Penyusunan Draft DTS dari hasil pelaksanaan audit.',
            'roles' => [
                'Anggota Tim' => 'Menyusun Draft DTS berdasarkan hasil pelaksanaan audit dan mengumpulkan data/bukti pendukung.',
                'Ketua Tim' => 'Meninjau Draft DTS dan memastikan kelengkapan substansi (review sekaligus validasi).',
                'Penyelia' => 'Melakukan pemeriksaan dan memberikan arahan terhadap hasil penyusunan Draft DTS.',
                'Penanggungjawab' => '-',
            ],
        ],
        'DTS' => [
            'description' => 'DTS telah Disetujui Ketua Tim; menunggu Ditinjau & Disetujui Penyelia.',
            'roles' => [
                'Anggota Tim' => 'Melakukan perbaikan dan melengkapi DTS berdasarkan hasil review.',
                'Ketua Tim' => 'Memastikan perbaikan atas hasil review telah dilakukan.',
                'Penyelia' => 'Meninjau dan menyetujui DTS (persetujuan akhir).',
                'Penanggungjawab' => '-',
            ],
        ],
        'Persetujuan' => [
            'description' => 'DTS disetujui; temuan dituangkan ke Laporan & Matriks Tindak Lanjut (rekomendasi masuk pemantauan setelah Laporan bertanda tangan diunggah).',
            'roles' => [
                'Anggota Tim' => 'Menindaklanjuti hasil persetujuan dan melakukan dokumentasi.',
                'Ketua Tim' => 'Memastikan seluruh catatan dan dokumen telah lengkap.',
                'Penyelia' => 'Memberikan persetujuan akhir atas dokumen DTS.',
                'Penanggungjawab' => '-',
            ],
        ],
        // Tahap akhir untuk temuan yang ditolak Penyelia (bukan langkah pada bar tahapan): tidak masuk Laporan & MTL
        'Ditolak' => [
            'description' => 'Temuan ditolak Penyelia; tidak dituangkan ke Laporan maupun Matriks Tindak Lanjut. Dapat dikembalikan ke Draft DTS bila perlu.',
            'roles' => [
                'Anggota Tim' => 'Mencatat alasan penolakan; memperbaiki bila temuan dikembalikan ke Draft DTS.',
                'Ketua Tim' => 'Mengembalikan ke Draft DTS bila temuan perlu diperbaiki dan diajukan ulang.',
                'Penyelia' => 'Menolak temuan (keputusan akhir) atau mengembalikannya ke Draft DTS.',
                'Penanggungjawab' => '-',
            ],
        ],
    ];

    /** Tahap yang menjadi langkah pada bar tahapan dokumen DTS ("Ditolak" ditampilkan pada langkah Penyelia). */
    public const STEP_STAGES = ['Draft DTS', 'DTS', 'Persetujuan'];

    /** Label tiap langkah pada bar tahapan dokumen DTS (urutan sama dengan STAGES). */
    public const STEP_LABELS = ['Draft DTS', 'Persetujuan oleh Ketua Tim', 'Persetujuan oleh Penyelia'];

    public const ROLES = ['Anggota Tim', 'Ketua Tim', 'Penyelia', 'Penanggungjawab'];

    /**
     * Risk Rating temuan: Extreme / High / Medium / Low (tertinggi lebih dulu).
     * Extreme disimpan dengan nilai kolom CRITICAL (nilai yang sudah tersedia pada kolom severity), ditampilkan "Extreme".
     */
    public const SEVERITIES = ['CRITICAL' => 'Extreme', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'];

    /** Risk Rating beserta keterangannya (form & dokumen DTS): nilai => [label, keterangan]. */
    public const RISK_RATINGS = [
        'CRITICAL' => ['Extreme', 'Berdampak sangat signifikan / kritis & perlu penanganan segera oleh manajemen'],
        'HIGH' => ['High', 'Berdampak signifikan & perlu tindakan segera'],
        'MEDIUM' => ['Medium', 'Berdampak sedang'],
        'LOW' => ['Low', 'Berdampak minor'],
    ];

    /** Bagian form yang menerima lampiran: field => [label, kategori Audit Documents]. */
    public const ATTACHMENT_SECTIONS = [
        'kondisi' => ['label' => 'Kondisi', 'category' => 'Audit Evidence'],
        'kriteria' => ['label' => 'Kriteria', 'category' => 'Audit Evidence'],
        'sebab' => ['label' => 'Sebab', 'category' => 'Audit Evidence'],
        'tanggapan_auditee' => ['label' => 'Tanggapan Auditee', 'category' => 'Management Response'],
    ];

    /**
     * Isian DTS yang memakai editor rich text (seperti KKP): HTML aman (tabel, gambar/chart, jenis & ukuran huruf
     * pilihan penyusun) — teks polos lama tetap berlaku. Kesimpulan Temuan/Rekomendasi tetap teks polos (sumber MTL).
     */
    public const RICH_FIELDS = ['kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi', 'tanggapan_auditee', 'rencana_tindak_lanjut'];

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
            'ketua_review_started_at' => 'datetime',
            'penyelia_review_started_at' => 'datetime',
            'ketua_rejected_at' => 'datetime',
            'penyelia_rejected_at' => 'datetime',
            'final_approved_at' => 'datetime',
            'potensi_exposure' => 'decimal:2',
        ];
    }

    /** "Rp 120.000.000" (tanpa desimal bila bulat). */
    public function getExposureLabelAttribute(): ?string
    {
        if ($this->potensi_exposure === null) {
            return null;
        }
        $value = (float) $this->potensi_exposure;

        return 'Rp '.number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
    }

    /**
     * No. Dokumen DTS = nomor KKP engagement (1 KKP = 1 DTS): KKP-2025-010 → DTS-2025-010.
     * Engagement tanpa KKP (data lama) memakai kode engagement: AE-2025-003 → DTS-2025-003.
     */
    public static function documentNumber(?AuditEngagement $engagement): string
    {
        return static::numberFromKkp(static::kkpOf($engagement)?->wp_code)
            ?? 'DTS-'.($engagement ? preg_replace('/^AE-/', '', $engagement->engagement_code) : '');
    }

    /** KKP engagement (satu engagement hanya memiliki satu KKP). */
    public static function kkpOf(?AuditEngagement $engagement): ?WorkingPaper
    {
        return $engagement?->id ? WorkingPaper::where('audit_engagement_id', $engagement->id)->orderBy('wp_code')->first() : null;
    }

    /** Nomor DTS mengikuti nomor KKP: KKP-2025-010 → DTS-2025-010. */
    public static function numberFromKkp(?string $wpCode): ?string
    {
        if (! $wpCode) {
            return null;
        }

        return str_starts_with(strtoupper($wpCode), 'KKP-') ? 'DTS-'.substr($wpCode, 4) : 'DTS-'.$wpCode;
    }

    protected static function booted(): void
    {
        static::creating(function (Finding $finding) {
            $finding->nomor_dts ??= static::numberFromKkp(static::kkpOf($finding->engagement)?->wp_code)
                ?? static::nextCode((int) ($finding->engagement?->start_date?->year ?? now()->year));
            $finding->dts_stage ??= 'Draft DTS';
        });
    }

    /** Nomor DTS cadangan (engagement tanpa KKP): DTS-YYYY-NNN. */
    public static function nextCode(int $year): string
    {
        $prefix = "DTS-{$year}-";
        $last = static::withoutGlobalScope(self::PORTAL_SCOPE)->where('nomor_dts', 'like', $prefix.'%')->pluck('nomor_dts')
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
     * Temuan hanya terbentuk dari KKP (App\Support\KkpDtsSync): tidak ada pencatatan manual.
     * Judul KKP sumber sudah disetujui Ketua Tim? Temuan lama tanpa Judul KKP dianggap sudah disetujui.
     */
    public function isKkpApproved(): bool
    {
        $section = $this->relationLoaded('section') ? $this->section : $this->section()->first();

        return ! $this->working_paper_section_id || ! $section || $section->isApproved();
    }

    /**
     * Posisi persetujuan temuan (kolom "Status Persetujuan" mode DTS): [label, selesai?].
     * KKP disetujui → menunggu / sedang ditinjau Ketua Tim → disetujui Ketua Tim
     * → menunggu / sedang ditinjau Penyelia → disetujui Penyelia (DTS final; Penanggungjawab hanya melihat).
     */
    public function approvalStatus(): array
    {
        return match (true) {
            ! $this->isKkpApproved() => ['KKP belum disetujui', false],
            (bool) $this->penyelia_approved_at => ['Sudah Disetujui oleh Penyelia', true],
            // Ditolak: elemen ketiga = true (ditampilkan merah)
            $this->isRejected() => ['Ditolak oleh Penyelia', false, true],
            $this->isKetuaRejected() => [$this->penyelia_review_started_at ? 'Ditolak Ketua Tim · ditinjau Penyelia' : 'Ditolak Ketua Tim · menunggu Penyelia', false, true],
            $this->dts_stage === 'DTS' => [$this->penyelia_review_started_at ? 'Ditinjau Penyelia' : 'Menunggu Ditinjau oleh Penyelia', false],
            default => [$this->ketua_review_started_at ? 'Ditinjau oleh Ketua Tim' : 'Menunggu Ditinjau oleh Ketua Tim', false],
        };
    }

    /**
     * Ketua Tim / Penyelia membuka DTS (Lihat DTS / View temuan) pada tahap gilirannya: dicatat "sedang ditinjau"
     * sekali (riwayat DTS + tanda waktu). Hanya pemegang peran pada SPT (bukan Administrator).
     */
    public function markReviewStarted(User $user): void
    {
        $holders = $this->roleHolders();
        if (! $this->isKkpApproved()) {
            return;
        }
        [$column, $label] = match (true) {
            $this->dts_stage === 'Draft DTS' && (int) $holders['Ketua Tim'] === (int) $user->id => ['ketua_review_started_at', 'Ditinjau oleh Ketua Tim'],
            $this->dts_stage === 'DTS' && ! $this->penyelia_approved_at && (int) $holders['Penyelia'] === (int) $user->id => ['penyelia_review_started_at', 'Sedang ditinjau Penyelia'],
            default => [null, null],
        };
        if (! $column || $this->{$column}) {
            return;
        }
        $this->{$column} = now();
        $this->logHistory($label, $user);
        $this->saveQuietly();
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
        // Ditolak Penyelia = langkah Penyelia (terakhir) pada bar tahapan
        return $this->dts_stage === 'Ditolak' ? 2 : (int) array_search($this->dts_stage, self::STEP_STAGES, true);
    }

    /** Ditolak Penyelia (keputusan akhir): tidak masuk Laporan & Matriks Tindak Lanjut. */
    public function isRejected(): bool
    {
        return $this->dts_stage === 'Ditolak';
    }

    /** Ditolak Ketua Tim dan diteruskan ke Penyelia (Penyelia dapat menolak atau tetap menyetujui). */
    public function isKetuaRejected(): bool
    {
        return $this->ketua_rejected_at !== null && $this->dts_stage !== 'Draft DTS';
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

    /** Direktorat utama temuan (direktorat pertama yang dicentang). */
    public function directorate()
    {
        return $this->belongsTo(Directorate::class)->withTrashed();
    }

    /** Direktorat terkait temuan (checklist, boleh lebih dari satu). */
    public function directorates()
    {
        return $this->belongsToMany(Directorate::class, 'directorate_finding')->withTrashed()->orderBy('sort_order')->orderBy('code');
    }

    /** "DZ — Direktur Utama, DF — Direktur Keuangan". */
    public function getDirectorateNamesAttribute(): string
    {
        return $this->directorates->pluck('label')->implode(', ');
    }

    /**
     * Kode UIC (Group Divisi) temuan, mis. "JKTIXQG": Group Divisi yang dicentang di DTS, lalu Group Divisi temuan,
     * lalu PIC. Dipakai MTL Laporan & daftar Rekomendasi (muat relasi divisions & department lebih dulu).
     */
    public function uicCodes(): string
    {
        return static::codeList($this->divisions) ?: ($this->department?->code ?: ($this->pic ?: ''));
    }

    /**
     * Kode Direktorat temuan, mis. "DT": Direktorat yang dicentang di DTS; bila kosong Direktorat induk Group Divisi-nya.
     * Muat relasi directorates, directorate, divisions.directorate & department.directorate lebih dulu.
     */
    public function directorateCodes(): string
    {
        return static::codeList($this->directorates) ?: ($this->directorate?->code
            ?: (static::codeList($this->divisions->pluck('directorate')->filter()) ?: ($this->department?->directorate?->code ?: '')));
    }

    /** Nama Direktorat lengkap untuk keterangan (tooltip / detail). */
    public function directorateLabels(): string
    {
        $items = $this->directorates->isNotEmpty() ? $this->directorates
            : collect([$this->directorate])->filter()->whenEmpty(fn () => $this->divisions->pluck('directorate')->filter())
                ->whenEmpty(fn () => collect([$this->department?->directorate])->filter());

        return $items->map(fn ($item) => $item->label ?? $item->name)->filter()->unique()->implode(', ');
    }

    private static function codeList(Collection $items): string
    {
        return $items->map(fn ($item) => $item->code ?: $item->name)->filter()->unique()->implode(', ');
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

    public function ketuaRejecter()
    {
        return $this->belongsTo(User::class, 'ketua_rejected_by');
    }

    public function penyeliaRejecter()
    {
        return $this->belongsTo(User::class, 'penyelia_rejected_by');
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

    /** Kertas kerja (KKP) sumber temuan (tautan lama: working_papers.finding_id). */
    public function workingPaper()
    {
        return $this->hasOne(WorkingPaper::class);
    }

    /** Judul KKP sumber temuan (1 Judul KKP = 1 temuan). */
    public function section()
    {
        return $this->belongsTo(WorkingPaperSection::class, 'working_paper_section_id');
    }

    /** Engagement yang tahapnya disinkronkan saat temuan disimpan (seluruh DTS Persetujuan → tahap LHA). */
    public function stageEngagements(): Collection
    {
        return AuditEngagement::query()
            ->where(fn ($query) => $query->whereKey($this->audit_engagement_id)
                ->when($this->spt_id, fn ($query) => $query->orWhere('spt_id', $this->spt_id)))
            ->get();
    }

    /** Isian siap tampil di dokumen DTS: HTML editor dibungkus .dtsr-rich; teks polos lama di-escape (baris baru oleh CSS). */
    public function documentHtml(string $field): HtmlString
    {
        $value = $this->{$field};
        if (! RichText::isHtml($value)) {
            return new HtmlString(e((string) $value));
        }

        return new HtmlString('<div class="dtsr-rich">'.RichText::render(RichText::templateFont($value), null, true).'</div>');
    }

    /** Teks polos isian (tanpa tag HTML), untuk ringkasan, MTL, rekomendasi, ekspor. */
    public function plainText(string $field): string
    {
        return RichText::plain($this->{$field});
    }

    /** Temuan yang memuat gambar editor $file (gambar ditempel di isian DTS). */
    public static function containingImage(string $file): Builder
    {
        $like = '%'.addcslashes($file, '%_\\').'%';

        return static::query()->where(function (Builder $query) use ($like) {
            foreach (self::RICH_FIELDS as $field) {
                $query->orWhere($field, 'like', $like);
            }
        });
    }
}
