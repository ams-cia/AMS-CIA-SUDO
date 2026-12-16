<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPortal;
use App\Models\Concerns\RestrictedToSpt;
use App\Models\Concerns\SyncsEngagementStage;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Kertas Kerja Pemeriksaan (KKP) — mengikuti template resmi DA-005KKP.
 */
class WorkingPaper extends Model
{
    use BelongsToPortal;
    use RestrictedToSpt;
    use SyncsEngagementStage;

    public const STATUSES = [
        'In Progress' => 'Sedang disusun',
        'In Review' => 'Menunggu ditinjau',
        'Reviewed' => 'Telah ditinjau',
    ];

    /** Tahapan stepper pada halaman detail KKP (label => keterangan). */
    public const STEPS = [
        'In Progress' => 'Sedang disusun',
        'Already Submitted' => 'Diajukan untuk ditinjau',
        'In Review' => 'Menunggu ditinjau Ketua Tim',
        'Reviewed by Ketua Tim' => 'Telah ditinjau',
    ];

    /**
     * Posisi tahap aktif pada STEPS. Tahap sebelum indeks ini dicentang:
     * In Progress → 0; diajukan (In Review) → In Progress & Already Submitted tercentang;
     * Reviewed → semua tahap tercentang.
     */
    public function stepIndex(): int
    {
        return match ($this->status) {
            'In Review' => 2,
            'Reviewed' => count(self::STEPS),
            default => 0,
        };
    }

    /**
     * Bagian HASIL ANALISIS (urutan sesuai template). "Pengolahan DATA" sudah dihapus dari KKP
     * (form, dokumen, cetak); kolomnya tetap ada di database untuk isi KKP lama.
     */
    public const ANALYSIS_SECTIONS = [
        'proses_konfirmasi' => 'Proses KONFIRMASI',
        'kondisi' => 'Uraian KONDISI',
        'kriteria' => 'Uraian KRITERIA',
        'sebab' => 'Uraian SEBAB',
        'akibat' => 'Uraian AKIBAT',
        'rekomendasi' => 'Usulan REKOMENDASI',
    ];

    /** Isian halaman 1 yang diisi dengan editor rich text (selain HASIL ANALISIS tiap bagian). */
    public const RICH_FIELDS = ['sasaran_pemeriksaan', 'tujuan', 'ruang_lingkup', 'identifikasi_risiko', 'teknik'];

    /**
     * Isian halaman 1 KKP yang diambil langsung dari Audit Program engagement (tidak diisi di form KKP)
     * dan disalin ke KKP setiap kali KKP disimpan.
     */
    public const PROGRAM_FIELDS = [
        'sasaran_pemeriksaan' => 'Sasaran Pemeriksaan',
        'tujuan' => 'Tujuan Pemeriksaan',
        'ruang_lingkup' => 'Ruang Lingkup Pemeriksaan',
        'identifikasi_risiko' => 'Identifikasi Resiko',
        'teknik' => 'Teknik Pengumpulan dan Pengujian Data',
    ];

    /**
     * Nilai PROGRAM_FIELDS dari prosedur Audit Program: Sasaran = Area Audit, Tujuan = Tujuan Pemeriksaan,
     * Ruang Lingkup, Identifikasi Resiko, Teknik = Metode + Sampel. Bila prosedurnya lebih dari satu,
     * tiap baris diawali ID Prosedur.
     *
     * @param  iterable<int, AuditProcedure>  $procedures
     * @return array<string, string|null>
     */
    public static function programFields(iterable $procedures): array
    {
        $procedures = collect($procedures)->sortBy('procedure_code')->values();
        $sources = [
            'sasaran_pemeriksaan' => fn (AuditProcedure $p) => $p->area,
            'tujuan' => fn (AuditProcedure $p) => $p->objective,
            'ruang_lingkup' => fn (AuditProcedure $p) => $p->scope,
            'identifikasi_risiko' => fn (AuditProcedure $p) => $p->risk_identification,
            'teknik' => fn (AuditProcedure $p) => $p->method_list ? implode(', ', $p->method_list).' (sampel: '.$p->sample_label.')' : null,
        ];

        return collect($sources)->map(function (callable $value) use ($procedures) {
            $entries = $procedures
                ->map(fn (AuditProcedure $p) => ['code' => $p->procedure_code, 'text' => trim(str_replace("\r\n", "\n", (string) $value($p)))])
                ->filter(fn (array $entry) => RichText::plain($entry['text']) !== '');

            // Satu prosedur: isian (rich text) Audit Program apa adanya; beberapa prosedur: teks polos berawalan ID Prosedur
            return match (true) {
                $entries->isEmpty() => null,
                $procedures->count() === 1 => $entries->first()['text'],
                default => $entries->map(fn (array $entry) => "{$entry['code']} — ".RichText::plain($entry['text']))->implode("\n"),
            };
        })->all();
    }

    /** Prosedur Audit Program sumber PROGRAM_FIELDS: prosedur KKP ini bila ditautkan, selain itu seluruh prosedur engagement. */
    public function sourceProcedures(): Collection
    {
        return $this->procedure ? collect([$this->procedure]) : collect($this->engagement?->procedures);
    }

    /** Jenis lampiran kertas kerja yang diizinkan (dokumen & gambar). */
    public const FILE_TYPES = ['xlsx', 'xls', 'csv', 'docx', 'doc', 'pdf', 'pptx', 'ppt', 'txt', 'zip', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

    /** Ukuran maksimal per lampiran (KB) dan jumlah file per unggahan. */
    public const FILE_MAX_KB = 10240;

    public const FILES_PER_UPLOAD = 20;

    public const FILE_DISK = 'local';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'execution_start' => 'date',
            'execution_end' => 'date',
            'prepared_date' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // File lampiran ikut dihapus (baris tabelnya terhapus lewat cascade)
        static::deleting(function (WorkingPaper $paper) {
            $paper->attachments()->get()->each->delete();
        });
    }

    /**
     * Nomor KKP berikutnya (KKP-YYYY-NNN), tidak bentrok dengan nomor KKP yang
     * sudah dialokasikan ke prosedur Audit Program.
     */
    public static function nextCode(int $year): string
    {
        $prefix = "KKP-{$year}-";
        // Urutan nomor bersama seluruh portal (Reguler & Audit Khusus): kode unik di tabel
        $numbers = static::withoutGlobalScope(self::PORTAL_SCOPE)->where('wp_code', 'like', $prefix.'%')->pluck('wp_code')
            ->merge(AuditProcedure::where('working_paper_code', 'like', $prefix.'%')->pluck('working_paper_code'))
            ->map(fn ($code) => (int) substr($code, strlen($prefix)));

        return $prefix.str_pad((string) (($numbers->max() ?? 0) + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Ekstensi lampiran pertama (kolom "File" pada daftar KKP). */
    public function getFileExtensionAttribute(): ?string
    {
        $first = $this->attachments->first();

        return $first ? strtoupper($first->extension) : null;
    }

    /** Isian rich text siap tampil; mention lampiran mengikuti nama file terkini; ukuran huruf mengikuti template. */
    public function rich(?string $value): string
    {
        return RichText::render(RichText::templateFont($value), fn (string $ref) => $this->attachments->firstWhere('id', (int) $ref)?->viewerData());
    }

    public function getExecutionLabelAttribute(): ?string
    {
        if (! $this->execution_start) {
            return null;
        }

        $start = $this->execution_start->locale('id')->translatedFormat('d F Y');

        return $this->execution_end && ! $this->execution_end->equalTo($this->execution_start)
            ? $start.' s.d. '.$this->execution_end->locale('id')->translatedFormat('d F Y')
            : $start;
    }

    /** Hasil analisis sudah memuat unsur temuan (kondisi, kriteria, sebab, akibat, rekomendasi). */
    public function hasFindingElements(): bool
    {
        return filled($this->kondisi) && filled($this->kriteria) && filled($this->rekomendasi);
    }

    /** Peran tim pemeriksaan yang boleh mengisi dan mengubah KKP (membuat KKP baru: Anggota Tim & Ketua Tim, lihat canCreateFor). */
    public const CREATOR_ROLES = ['Ketua Tim', 'Penyelia', 'Anggota Tim'];

    /**
     * KKP baru dibuat oleh Anggota Tim atau Ketua Tim pada SPT engagement (Penyelia / Penanggungjawab tidak),
     * hanya setelah Audit Program engagement Completed (seluruh prosedur disetujui Penanggung Jawab dan AP
     * bertanda tangan diunggah), dan hanya satu KKP per engagement — Judul KKP berikutnya ditambahkan pada KKP itu.
     */
    public static function canCreateFor(AuditEngagement $engagement, User $user): bool
    {
        return static::isCreatorFor($engagement, $user)
            && $engagement->readyForKkp()
            && ! $engagement->workingPapers()->exists();
    }

    /** Peran yang boleh membuat KKP pada engagement: Anggota Tim atau Ketua Tim SPT-nya. */
    public static function isCreatorFor(AuditEngagement $engagement, User $user): bool
    {
        return $engagement->hasAnggotaTim($user) || (int) $user->id === static::teamLeaderId($engagement);
    }

    /** Ketua Tim kegiatan pemeriksaan: Ketua Tim SPT engagement, atau Lead Auditor bila SPT belum menetapkannya. */
    public static function teamLeaderId(AuditEngagement $engagement): ?int
    {
        $id = $engagement->spt?->ketua_tim_id ?? $engagement->lead_auditor_id;

        return $id ? (int) $id : null;
    }

    /** Peran user pada tim pemeriksaan engagement: Ketua Tim, Penyelia, Anggota Tim, atau null bila bukan anggota tim. */
    public static function teamRoleOf(AuditEngagement $engagement, User $user): ?string
    {
        return match (true) {
            (int) $user->id === static::teamLeaderId($engagement) => 'Ketua Tim',
            (int) $user->id === (int) $engagement->spt?->penyelia_id => 'Penyelia',
            $engagement->isTeamMember($user->id) => 'Anggota Tim',
            default => null,
        };
    }

    /**
     * Seluruh tim pemeriksaan (Ketua Tim, Penyelia, Anggota Tim) dapat mengisi, mengubah, dan menambah
     * bagian KKP selama belum Reviewed; Administrator kapan saja.
     */
    public function canEdit(User $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        return $this->status !== 'Reviewed'
            && ((int) $user->id === (int) $this->ketua_tim_id || ($this->engagement && static::teamRoleOf($this->engagement, $user) !== null));
    }

    /**
     * Penyelia hanya melihat KKP: form dapat dibuka, tetapi tidak dapat menyimpan / menambah Judul KKP.
     * Yang mengisi KKP hanya Anggota Tim dan Ketua Tim; Administrator tidak dibatasi.
     */
    public function isViewOnlyFor(User $user): bool
    {
        return ! $user->isAdministrator()
            && (int) $user->id !== (int) $this->ketua_tim_id
            && $this->engagement && static::teamRoleOf($this->engagement, $user) === 'Penyelia';
    }

    /** Isian KKP (halaman 1) yang dapat diberi komentar tinjauan, kunci = "paper.{kolom}". */
    public const COMMENTABLE_FIELDS = [
        'periode_pemeriksaan' => 'Periode Pemeriksaan',
        'sasaran_pemeriksaan' => 'Sasaran Pemeriksaan',
        'tujuan' => 'Tujuan Pemeriksaan',
        'ruang_lingkup' => 'Ruang Lingkup Pemeriksaan',
        'identifikasi_risiko' => 'Identifikasi Resiko',
        'teknik' => 'Teknik Pengumpulan dan Pengujian Data',
    ];

    /**
     * Bagian dokumen yang dapat dikomentari, berurutan sesuai dokumen:
     * "paper.{kolom}" untuk halaman 1, "s{id}.title" / "s{id}.{hasil analisis}" untuk tiap Judul KKP.
     *
     * @return array<string, string> kunci => label
     */
    public function commentableSections(): array
    {
        $keys = collect(self::COMMENTABLE_FIELDS)->mapWithKeys(fn ($label, $field) => ["paper.{$field}" => $label]);

        foreach ($this->sections as $section) {
            $keys["s{$section->id}.title"] = "KKP {$section->position} · Judul KKP";
            foreach (self::ANALYSIS_SECTIONS as $field => $label) {
                $keys["s{$section->id}.{$field}"] = "KKP {$section->position} · {$label}";
            }
        }

        return $keys->all();
    }

    /** Teks terkini suatu bagian dokumen (null bila bagian sudah tidak ada). */
    public function sectionText(string $key): ?string
    {
        // Isian rich text: teks seperti yang terbaca di dokumen (tanpa tag), agar posisi komentar cocok
        $text = fn (string $field, ?string $value) => in_array($field, self::RICH_FIELDS, true) || isset(self::ANALYSIS_SECTIONS[$field])
            ? RichText::text($this->rich($value))
            : (string) $value;

        if (preg_match('/^paper\.(\w+)$/', $key, $m) && isset(self::COMMENTABLE_FIELDS[$m[1]])) {
            return $text($m[1], $this->{$m[1]});
        }
        if (preg_match('/^s(\d+)\.(\w+)$/', $key, $m) && ($m[2] === 'title' || isset(self::ANALYSIS_SECTIONS[$m[2]]))) {
            $section = $this->sections->firstWhere('id', (int) $m[1]);

            return $section ? $text($m[2], $section->{$m[2]}) : null;
        }

        return null;
    }

    /** Sesuaikan ulang highlight komentar setelah isi KKP diubah (teks yang hilang → komentar "terlepas"). */
    public function reanchorComments(): void
    {
        $this->unsetRelation('sections');
        $this->comments()->whereNull('parent_id')->whereNotNull('section')->get()
            ->each(fn (WorkingPaperComment $comment) => $comment->reanchor($this->sectionText($comment->section) ?? ''));
    }

    /**
     * Komentar tinjauan: Ketua Tim dan tim pemeriksaan (untuk membalas / mengonfirmasi perbaikan)
     * selama KKP belum Reviewed.
     */
    public function canComment(User $user): bool
    {
        return $this->status !== 'Reviewed'
            && ($this->canReview($user) || ($this->engagement && static::teamRoleOf($this->engagement, $user) !== null));
    }

    /** Label peran user pada KKP ini (ditampilkan di kartu komentar). */
    public function roleLabelFor(User $user): string
    {
        return match (true) {
            $this->canReview($user) => 'Ketua Tim',
            $this->engagement && ($role = static::teamRoleOf($this->engagement, $user)) !== null => $role,
            $user->isAdministrator() => 'Admin',
            default => 'Pengguna',
        };
    }

    /** Hasil analisis salah satu bagian memuat unsur temuan. */
    public function hasAnyFindingElements(): bool
    {
        return $this->sections->contains(fn (WorkingPaperSection $section) => $section->hasFindingElements());
    }

    /**
     * Cerminkan bagian 1 ke kolom KKP (judul & hasil analisis) agar daftar KKP, pencarian,
     * dan pembuatan DTS dari KKP tetap memakai data yang sama.
     */
    public function syncFirstSection(): void
    {
        $first = $this->sections()->orderBy('position')->first();
        if (! $first) {
            return;
        }

        $this->forceFill(['title' => $first->title] + collect(array_keys(self::ANALYSIS_SECTIONS))
            ->mapWithKeys(fn ($field) => [$field => $first->{$field}])->all())->save();
    }

    /**
     * Status KKP diturunkan dari status tiap Judul KKP (disetujui per temuan):
     * seluruhnya disetujui → Reviewed; seluruhnya sudah diajukan / disetujui → In Review; selainnya In Progress.
     */
    public function refreshStatus(?User $reviewer = null): void
    {
        $statuses = $this->sections()->pluck('review_status');
        $status = match (true) {
            $statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === 'approved') => 'Reviewed',
            $statuses->isNotEmpty() && $statuses->every(fn ($s) => in_array($s, ['submitted', 'approved'], true)) => 'In Review',
            default => 'In Progress',
        };
        if ($status === $this->status) {
            return;
        }

        $this->forceFill(match ($status) {
            'Reviewed' => ['status' => 'Reviewed', 'reviewed_by' => $reviewer?->id ?? $this->reviewed_by ?? $this->ketua_tim_id, 'reviewed_at' => now()],
            'In Review' => ['status' => 'In Review', 'submitted_at' => $this->submitted_at ?? now(), 'reviewed_at' => null],
            default => ['status' => 'In Progress', 'reviewed_at' => null],
        })->save();
    }

    /**
     * Isian HASIL ANALISIS yang boleh diedit langsung di mode review ("Edit di Review"): hanya Ketua Tim KKP, untuk
     * Judul KKP yang belum disetujui (yang sudah disetujui terkunci agar isinya tetap sama dengan DTS-nya).
     *
     * @return array<int, string> kunci "s{section_id}.{field}"
     */
    public function inlineEditKeys(User $user): array
    {
        if ($this->status === 'Reviewed' || ! $this->canReview($user)) {
            return [];
        }

        return $this->sections->reject(fn (WorkingPaperSection $section) => $section->isApproved())
            ->flatMap(fn (WorkingPaperSection $section) => array_map(fn ($field) => "s{$section->id}.{$field}", array_keys(self::ANALYSIS_SECTIONS)))
            ->values()->all();
    }

    /** Tinjauan & finalisasi hanya oleh Ketua Tim KKP — termasuk bila Ketua Tim sendiri yang menyusunnya. */
    public function canReview(User $user): bool
    {
        $leader = $this->ketua_tim_id ?? ($this->engagement ? static::teamLeaderId($this->engagement) : null);

        return $leader !== null && (int) $user->id === (int) $leader;
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(AuditEngagement::class, 'audit_engagement_id');
    }

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(AuditProcedure::class, 'audit_procedure_id');
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(RiskAssessment::class, 'risk_assessment_id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Bagian KKP (KKP 1, KKP 2, ...) berurutan. */
    public function sections(): HasMany
    {
        return $this->hasMany(WorkingPaperSection::class)->orderBy('position');
    }

    /** Lampiran KKP (boleh lebih dari satu). */
    public function attachments(): HasMany
    {
        return $this->hasMany(WorkingPaperAttachment::class)->orderBy('id');
    }

    /** Thread komentar tinjauan (komentar utama beserta balasannya). */
    public function comments(): HasMany
    {
        return $this->hasMany(WorkingPaperComment::class)->whereNull('parent_id');
    }

    public function ketuaTim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ketua_tim_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    /** Engagement yang tahapnya disinkronkan saat KKP disimpan (seluruh KKP Reviewed → tahap DTS). */
    public function stageEngagements(): Collection
    {
        return collect([$this->engagement()->first()])->filter();
    }
}
