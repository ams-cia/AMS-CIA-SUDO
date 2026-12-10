<?php

namespace App\Models;

use App\Models\Concerns\RestrictedToSpt;
use App\Models\Concerns\SyncsEngagementStage;
use App\Services\CalendarNotAvailableException;
use App\Services\WorkDayCalculator;
use App\Support\RichText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class AuditProcedure extends Model
{
    use RestrictedToSpt;
    use SyncsEngagementStage;

    /** Urutan status penyelesaian prosedur. */
    public const STATUSES = [
        'Not Started' => 'Belum Dimulai',
        'In Progress' => 'Sedang Berjalan',
        'Completed' => 'Selesai',
        'Penyelia Reviewed' => 'Approved Penyelia',
        'Reviewed' => 'Approved Penanggung Jawab',
    ];

    /** Judul & keterangan status / tahap yang sudah tercapai (badge, tab filter, stepper bila sudah dicentang): status => [judul, keterangan]. */
    public const STEP_LABELS = [
        'Completed' => ['Submitted', 'Selesai disusun'],
        'Penyelia Reviewed' => ['Approved Penyelia', 'Disetujui Penyelia'],
        'Reviewed' => ['Approved Penanggung Jawab', 'Disetujui Penanggung Jawab'],
    ];

    /** Judul tahap tinjauan yang belum disetujui (stepper): masih "Direview oleh ...". */
    public const PENDING_STEP_LABELS = [
        'Penyelia Reviewed' => ['Direview oleh Penyelia', 'Menunggu persetujuan'],
        'Reviewed' => ['Direview oleh Penanggungjawab', 'Menunggu persetujuan'],
    ];

    /** Tahap terakhir (setelah status Reviewed): Ketua Tim mengunggah Audit Program bertanda tangan basah. */
    public const FINAL_STEP = ['Completed', 'AP bertanda tangan diunggah'];

    public const SIGNED_DISK = 'local';

    public const SIGNED_TYPES = ['pdf', 'png', 'jpg', 'jpeg'];

    /** Bagian dokumen DA-004AP berupa satu isian yang dapat diblok & dikomentari saat tinjauan: field => label. */
    public const COMMENTABLE_FIELDS = [
        'objective' => 'I. Tujuan Pemeriksaan',
        'scope' => 'II. Ruang Lingkup Pemeriksaan',
        'risk_identification' => 'IV. Identifikasi Risiko',
    ];

    /**
     * Isian ber-editor rich text (TinyMCE + penggaris, seperti KKP/DTS): Tujuan, Ruang Lingkup, Identifikasi Risiko,
     * dan teks tiap butir langkah kerja III & IV. Disimpan sebagai HTML bersih (RichText::clean); teks polos lama tetap sah.
     */
    public const RICH_FIELDS = ['objective', 'scope', 'risk_identification'];

    /** Baris berisi butir langkah kerja (tiap butir punya Pelaksana / Waktu / Keterangan): baris => kolom teks lama. */
    public const STEP_ROWS = ['pendahuluan' => 'preliminary_steps', 'lanjutan' => 'steps'];

    /** Pilihan checklist Pelaksana pada tiap butir. */
    public const EXECUTORS = ['Penanggung Jawab', 'Penyelia', 'Ketua Tim', 'Anggota Tim'];

    /** Pelaksana yang ditampilkan bila tidak ada yang dicentang. */
    public const DEFAULT_EXECUTORS = ['Penyelia', 'Ketua Tim', 'Anggota Tim'];

    public const MAX_STEP_ITEMS = 30;

    /** Baris tabel DA-004AP (kolom Pelaksana / Waktu / Keterangan diisi per baris). */
    public const PROGRAM_ROWS = [
        'tujuan' => 'I. Tujuan Pemeriksaan',
        'ruang_lingkup' => 'II. Ruang Lingkup Pemeriksaan',
        'pendahuluan' => 'III. Langkah Kerja Pendahuluan',
        'lanjutan' => 'IV. Langkah Kerja Lanjutan',
        'penyelesaian' => 'V. Penyelesaian Pemeriksaan',
    ];

    /** Bagian I & II hanya punya Keterangan: Pelaksana & Waktu dihapus (permintaan user 2026-12-03). */
    public const ROWS_WITHOUT_EXECUTOR = ['tujuan', 'ruang_lingkup'];

    /** V. Penyelesaian Pemeriksaan (tetap sesuai template). */
    public const COMPLETION_STEPS = [
        'Daftar Temuan Sementara', 'Konfirmasi Temuan', 'Daftar Temuan dan Rekomendasi Sementara', 'Exit Meeting',
        'Laporan Hasil Pemeriksaan', 'Matriks Tindak Lanjut', 'Executive Summary',
    ];

    public const METHODS = [
        'Substantive Testing' => 'Pengujian substantif atas transaksi / saldo.',
        'Compliance Testing' => 'Pengujian kepatuhan terhadap kebijakan & SOP.',
        'Analytical Review' => 'Analisis tren, rasio, dan varians.',
        'IT Audit Testing' => 'Pengujian kontrol sistem & akses TI.',
        'Document Review & Interview' => 'Peninjauan dokumen dan wawancara pihak terkait.',
        'Observation & Walkthrough' => 'Observasi langsung dan penelusuran proses.',
        'Data Analytics (CAATs)' => 'Analisis data dengan teknik audit berbantuan komputer.',
        'Confirmation & Vouching' => 'Konfirmasi pihak ketiga dan penelusuran bukti.',
    ];

    public const SAMPLE_TYPES = ['Sample' => 'Sampel (n)', 'Population' => 'Populasi'];

    /** Lama Tanggal Pelaksanaan bawaan per jenis SPT (hari kerja, Kalender Kerja): PKPT 90, Desk Audit 30. */
    public const EXECUTION_WORK_DAYS = ['DA-001SPT' => 90, 'DA-002SPT' => 30, 'DA-003SPT' => 90];

    /**
     * Tanggal Pelaksanaan bawaan: dari tanggal mulai SPT sepanjang N hari kerja sesuai jenis SPT,
     * memperhitungkan libur nasional & cuti bersama pada Kalender Kerja.
     *
     * @return array{start: ?CarbonImmutable, end: ?CarbonImmutable, work_days: int, warning: ?string}
     */
    public static function defaultExecution(?Spt $spt): array
    {
        $workDays = self::EXECUTION_WORK_DAYS[$spt?->tipe_spt] ?? self::EXECUTION_WORK_DAYS['DA-001SPT'];
        $start = ($spt?->tanggal_mulai ?? $spt?->tanggal_surat)?->toImmutable();
        if (! $start) {
            return ['start' => null, 'end' => null, 'work_days' => $workDays, 'warning' => null];
        }

        try {
            $end = app(WorkDayCalculator::class)->endDate($start, $workDays);

            return ['start' => $start, 'end' => $end, 'work_days' => $workDays, 'warning' => null];
        } catch (CalendarNotAvailableException $e) {
            return ['start' => $start, 'end' => null, 'work_days' => $workDays, 'warning' => $e->getMessage()];
        }
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sample_size' => 'integer',
            'methods' => 'array',
            'program_rows' => 'array',
            'execution_start' => 'date',
            'execution_end' => 'date',
            'penyelia_reviewed_at' => 'datetime',
            'signed_uploaded_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AuditProcedure $procedure) {
            if (! $procedure->procedure_code) {
                $year = $procedure->engagement?->start_date?->year ?? now()->year;
                $number = static::nextNumber($year);
                $procedure->procedure_code = sprintf('APR-%d-%03d', $year, $number);
                $procedure->working_paper_code ??= sprintf('KKP-%d-%03d', $year, $number);
            }
            $procedure->status ??= 'Not Started';
        });
    }

    public static function nextNumber(int $year): int
    {
        $prefix = "APR-{$year}-";

        return (static::where('procedure_code', 'like', $prefix.'%')->pluck('procedure_code')
            ->map(fn ($code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0) + 1;
    }

    /** Daftar metode pengujian (multi-pilih); data lama memakai kolom method tunggal. */
    public function getMethodListAttribute(): array
    {
        return $this->methods ?: array_values(array_filter([$this->method]));
    }

    /** "n=100" atau "Populasi". */
    public function getSampleLabelAttribute(): string
    {
        return $this->sample_type === 'Population' ? 'Populasi' : 'n='.($this->sample_size ?? 0);
    }

    /**
     * Audit Program dibuat oleh Ketua Tim yang ditetapkan pada SPT engagement, setelah SPT disetujui
     * (APPROVED). Haknya mengikuti peran pada SPT, bukan role akun: bukan Ketua Tim SPT mana pun =
     * tidak dapat membuat, termasuk Administrator.
     */
    public static function canCreateFor(?AuditEngagement $engagement, User $user): bool
    {
        return $engagement?->spt !== null && static::canCreateFromSpt($engagement->spt, $user);
    }

    /** Satu SPT hanya memiliki satu Audit Program: setelah dibuat, tidak dapat dibuat untuk kedua kalinya. */
    public static function canCreateFromSpt(Spt $spt, User $user): bool
    {
        return static::isKetuaTimOf($spt, $user) && ! static::existsForSpt($spt);
    }

    /** User adalah Ketua Tim pada SPT yang sudah disetujui. */
    public static function isKetuaTimOf(Spt $spt, User $user): bool
    {
        return $spt->status === 'APPROVED' && $spt->ketua_tim_id !== null && (int) $spt->ketua_tim_id === (int) $user->id;
    }

    /** SPT ini sudah memiliki Audit Program. */
    public static function existsForSpt(Spt $spt): bool
    {
        return static::whereHas('engagement', fn ($query) => $query->where('spt_id', $spt->id))->exists();
    }

    /** SPT yang sudah disetujui, menetapkan user sebagai Ketua Tim, dan belum memiliki Audit Program. */
    public static function creatableSpts(User $user): Builder
    {
        return Spt::query()->where('status', 'APPROVED')->where('ketua_tim_id', $user->id)
            ->whereNotIn('id', AuditEngagement::whereNotNull('spt_id')->whereHas('procedures')->select('spt_id'));
    }

    /**
     * Ubah isi Audit Program: Ketua Tim SPT engagement-nya selama belum disetujui (Approved) Penanggung Jawab,
     * atau Administrator. Setelah Approved Penanggung Jawab, Ketua Tim tidak dapat mengubahnya lagi.
     */
    public function canEdit(User $user): bool
    {
        return $user->isAdministrator() || ($this->status !== 'Reviewed' && $this->isKetuaTim($user));
    }

    /** Edit terkunci untuk Ketua Tim karena Audit Program sudah Approved Penanggung Jawab. */
    public function isEditLockedFor(User $user): bool
    {
        return ! $this->canEdit($user) && $this->isKetuaTim($user);
    }

    /** Unggah dokumen / file pendukung sesuai AP: Ketua Tim SPT engagement-nya (juga setelah disetujui), atau Administrator. */
    public function canUploadDocuments(User $user): bool
    {
        return $user->isAdministrator() || $this->isKetuaTim($user);
    }

    private function isKetuaTim(User $user): bool
    {
        return $this->engagement?->spt !== null && static::isKetuaTimOf($this->engagement->spt, $user);
    }

    /** User adalah Ketua Tim pada SPT engagement Audit Program ini. */
    public function isKetuaTimFor(User $user): bool
    {
        return $this->isKetuaTim($user);
    }

    /** Tombol "Buat" pada daftar: Ketua Tim SPT membuka form isi Audit Program selama belum Approved Penanggung Jawab. */
    public function canFill(User $user): bool
    {
        return $this->status !== 'Reviewed' && $this->isKetuaTim($user);
    }

    /** Mulai pengerjaan (Not Started → In Progress): hanya Ketua Tim SPT engagement-nya, atau Administrator. */
    public function canStart(User $user): bool
    {
        return $this->status === 'Not Started' && ($user->isAdministrator() || $this->isKetuaTim($user));
    }

    public function isDone(): bool
    {
        return in_array($this->status, ['Completed', 'Penyelia Reviewed', 'Reviewed'], true);
    }

    /** Status berikutnya pada alur kerja (null = sudah ditinjau). */
    public function nextStatus(): ?string
    {
        $keys = array_keys(self::STATUSES);

        return $keys[array_search($this->status, $keys, true) + 1] ?? null;
    }

    /** Selesai (Completed): disetujui Penanggungjawab dan Audit Program bertanda tangan sudah diunggah Ketua Tim. */
    public function isSigned(): bool
    {
        return $this->status === 'Reviewed' && filled($this->signed_file_path);
    }

    /** Label status untuk tampilan (status tersimpan tetap; "Completed" di tengah alur ditampilkan sebagai Submitted). */
    public function getStatusLabelAttribute(): string
    {
        return $this->isSigned() ? self::FINAL_STEP[0] : (self::STEP_LABELS[$this->status][0] ?? (string) $this->status);
    }

    /**
     * Indeks tahap berjalan pada stepper (STATUSES + tahap akhir Completed); tahap sebelum indeks ini selesai (centang).
     * Not Started / In Progress masih dikerjakan, sedangkan Submitted, Approved Penyelia, dan Approved Penanggung Jawab
     * adalah aksi yang sudah dilakukan: tahapnya langsung dicentang dan tahap berikutnya menjadi tahap berjalan.
     */
    public function stepIndex(): int
    {
        $index = (int) array_search($this->status, array_keys(self::STATUSES), true);

        return match (true) {
            $this->isSigned() => $index + 2,
            in_array($this->status, ['Completed', 'Penyelia Reviewed', 'Reviewed'], true) => $index + 1,
            default => $index,
        };
    }

    /** Audit Program bertanda tangan basah diunggah hanya oleh Ketua Tim SPT, setelah disetujui Penanggungjawab. */
    public function canUploadSigned(User $user): bool
    {
        $spt = $this->engagement?->spt;

        return $this->status === 'Reviewed' && $spt !== null && static::isKetuaTimOf($spt, $user);
    }

    public function signedUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_uploaded_by');
    }

    /** Isi kolom Waktu / Keterangan suatu baris DA-004AP (baris I & II). */
    public function row(string $key, string $column): ?string
    {
        $value = $this->program_rows[$key][$column] ?? null;

        return is_array($value) ? implode(', ', $value) : $value;
    }

    /** Pelaksana yang dicentang pada suatu baris (baris I & II). */
    public function rowExecutors(string $key): array
    {
        return static::executorList($this->program_rows[$key]['pelaksana'] ?? []);
    }

    /** Pelaksana sebagai daftar (data lama berupa teks dipisah koma tetap terbaca). */
    public static function executorList(mixed $value): array
    {
        $list = is_array($value) ? $value : preg_split('~\s*[,;\r\n]+\s*~', (string) $value);

        return array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $list))));
    }

    /**
     * Butir langkah kerja baris III (pendahuluan) / IV (lanjutan): [['text', 'pelaksana' => [], 'waktu', 'keterangan'], ...].
     * Data lama (teks bebas) dipecah per nomor "1.", "2.", ... agar tetap tampil per butir.
     */
    public function stepItems(string $row): array
    {
        $blank = ['text' => '', 'pelaksana' => [], 'waktu' => null, 'keterangan' => null];
        $items = $this->program_rows[$row]['items'] ?? null;
        if (is_array($items) && $items !== []) {
            // Nomor yang ikut diketik di awal butir ("2. ...") dibuang: penomoran dibuat otomatis
            return array_values(array_map(fn ($item) => [
                'text' => preg_replace('~^\s*\d+[.)]\s+~', '', (string) ($item['text'] ?? '')),
                'pelaksana' => static::executorList($item['pelaksana'] ?? []),
            ] + array_intersect_key((array) $item, $blank) + $blank, $items));
        }

        $legacy = trim(str_replace("\r\n", "\n", (string) $this->{self::STEP_ROWS[$row] ?? ''}));
        if ($legacy === '') {
            return [];
        }
        $parts = preg_split('~\n(?=\s*\d+[.)]\s)~', $legacy);

        return array_map(fn ($part) => ['text' => trim(preg_replace('~^\s*\d+[.)]\s*~', '', $part))] + $blank, $parts);
    }

    /** V. Penyelesaian Pemeriksaan: tujuh butir tetap beserta Pelaksana / Waktu / Keterangan masing-masing. */
    public function completionItems(): array
    {
        $saved = $this->program_rows['penyelesaian']['items'] ?? [];
        // Data lama: satu isian untuk seluruh baris V
        $legacy = $this->program_rows['penyelesaian'] ?? [];

        return collect(self::COMPLETION_STEPS)->map(fn ($text, $i) => [
            'text' => $text,
            'pelaksana' => static::executorList($saved[$i]['pelaksana'] ?? ($saved === [] ? ($legacy['pelaksana'] ?? []) : [])),
            'waktu' => $saved[$i]['waktu'] ?? ($saved === [] ? ($legacy['waktu'] ?? null) : null),
            'keterangan' => $saved[$i]['keterangan'] ?? ($saved === [] ? ($legacy['keterangan'] ?? null) : null),
        ])->all();
    }

    /** Bagian dokumen yang dapat dikomentari: isian tunggal + tiap butir langkah kerja ("lanjutan.0", ...). */
    public function commentableSections(): array
    {
        $sections = ['objective' => self::COMMENTABLE_FIELDS['objective'], 'scope' => self::COMMENTABLE_FIELDS['scope']];
        foreach ($this->stepItems('pendahuluan') as $i => $item) {
            $sections["pendahuluan.{$i}"] = 'III. Langkah Kerja Pendahuluan · butir '.($i + 1);
        }
        $sections['risk_identification'] = self::COMMENTABLE_FIELDS['risk_identification'];
        foreach ($this->stepItems('lanjutan') as $i => $item) {
            $sections["lanjutan.{$i}"] = 'IV. Langkah Kerja Lanjutan · butir '.($i + 1);
        }

        return $sections;
    }

    public function isPenyelia(User $user): bool
    {
        $id = $this->engagement?->spt?->penyelia_id;

        return $id !== null && (int) $id === (int) $user->id;
    }

    public function isPenanggungjawab(User $user): bool
    {
        $id = $this->engagement?->spt?->penanggungjawab_id;

        return $id !== null && (int) $id === (int) $user->id;
    }

    /** Engagement lama tanpa SPT: Administrator menggantikan Penyelia / Penanggungjawab. */
    private function adminFallback(User $user): bool
    {
        return $this->engagement?->spt === null && $user->isAdministrator();
    }

    /** Tahap 1 tinjauan — "Direview oleh Penyelia": hanya Penyelia SPT, saat prosedur Completed. */
    public function canPenyeliaReview(User $user): bool
    {
        return $this->status === 'Completed' && ($this->isPenyelia($user) || $this->adminFallback($user));
    }

    /**
     * Selesaikan & ajukan untuk ditinjau (submit ke Penyelia): hanya Ketua Tim SPT engagement-nya, atau Administrator —
     * sama dengan "Mulai Pengujian". Penyelia memeriksa (lalu meneruskan ke Penanggungjawab), bukan men-submit,
     * meskipun ia juga tercatat sebagai auditor pelaksana; Penanggungjawab menyetujui setelah Penyelia memeriksa.
     */
    public function canProgress(User $user): bool
    {
        return $user->isAdministrator() || $this->isKetuaTim($user);
    }

    /** Tahap 2 tinjauan — "Direview oleh Penanggungjawab": hanya setelah diperiksa Penyelia. */
    public function canFinalReview(User $user): bool
    {
        return $this->status === 'Penyelia Reviewed' && ($this->isPenanggungjawab($user) || $this->adminFallback($user));
    }

    /** Mengembalikan untuk perbaikan / membuka kembali: Penyelia (sebelum final) atau Penanggungjawab (setelah diperiksa Penyelia). */
    public function canReturn(User $user): bool
    {
        return match ($this->status) {
            'Completed' => $this->isPenyelia($user) || $this->adminFallback($user),
            'Penyelia Reviewed' => $this->isPenyelia($user) || $this->isPenanggungjawab($user) || $this->adminFallback($user),
            'Reviewed' => $this->isPenanggungjawab($user) || $this->adminFallback($user),
            default => false,
        };
    }

    /** Komentar tinjauan pada dokumen: Penyelia, Penanggungjawab, dan Ketua Tim selama belum disetujui Penanggungjawab. */
    public function canComment(User $user): bool
    {
        $spt = $this->engagement?->spt;

        return $this->status !== 'Reviewed'
            && ($this->isPenyelia($user) || $this->isPenanggungjawab($user) || ($spt !== null && (int) $spt->ketua_tim_id === (int) $user->id));
    }

    /** Label peran user pada Audit Program ini (ditampilkan di kartu komentar). */
    public function roleLabelFor(User $user): string
    {
        $spt = $this->engagement?->spt;

        return match (true) {
            $this->isPenanggungjawab($user) => 'Penanggungjawab',
            $this->isPenyelia($user) => 'Penyelia',
            $spt !== null && (int) $spt->ketua_tim_id === (int) $user->id => 'Ketua Tim',
            $user->isAdministrator() => 'Admin',
            default => 'Pengguna',
        };
    }

    /** Penanggungjawab, Penyelia, dan Ketua Tim SPT (penerima notifikasi komentar tinjauan). */
    public function reviewParticipants(): array
    {
        $spt = $this->engagement?->spt?->loadMissing(['penanggungjawab', 'penyelia', 'ketuaTim']);

        return array_filter([$spt?->penanggungjawab, $spt?->penyelia, $spt?->ketuaTim]);
    }

    /** Isi mentah suatu bagian dokumen (isian I/II/IV atau butir "lanjutan.0"); null bila bagian tidak ada. */
    public function sectionValue(string $field): ?string
    {
        if (isset(self::COMMENTABLE_FIELDS[$field])) {
            return str_replace("\r\n", "\n", (string) $this->{$field});
        }
        if (preg_match('~^(pendahuluan|lanjutan)\.(\d+)$~', $field, $m)) {
            $item = $this->stepItems($m[1])[(int) $m[2]] ?? null;

            return $item ? str_replace("\r\n", "\n", (string) $item['text']) : null;
        }

        return null;
    }

    /** HTML siap tampil: rich text dibersihkan (RichText); teks polos lama di-escape (tampil white-space: pre-line). */
    public static function richHtml(?string $value): string
    {
        return RichText::isHtml($value) ? RichText::render(RichText::templateFont($value)) : e((string) $value);
    }

    public function sectionHtml(string $field): string
    {
        return static::richHtml($this->sectionValue($field));
    }

    /** Kelas elemen isian di dokumen: ap-rich untuk HTML (paragraf/daftar/tabel), selain itu teks polos pre-line. */
    public function sectionClass(string $field): string
    {
        return RichText::isHtml($this->sectionValue($field)) ? 'ap-text ap-rich' : 'ap-text';
    }

    /** Teks terkini suatu bagian dokumen seperti terbaca di halaman (textContent; dasar posisi komentar). */
    public function sectionText(string $field): ?string
    {
        $value = $this->sectionValue($field);

        return $value === null ? null : RichText::text(static::richHtml($value));
    }

    /** Teks polos isian rich text (daftar, KKP, panel review, kolom lama). */
    public function plainText(string $field): string
    {
        return RichText::plain($this->{$field});
    }

    public function comments(): HasMany
    {
        return $this->hasMany(AuditProcedureComment::class, 'audit_procedure_id')->whereNull('parent_id')->oldest();
    }

    public function penyeliaReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penyelia_reviewed_by');
    }

    /** Reviewer: lead auditor engagement, penyelia / penanggungjawab SPT, atau Admin — bukan auditor pelaksana. */
    public function canReview(User $user): bool
    {
        if ($this->isAssigned($user) && ! $user->isAdministrator()) {
            return false;
        }

        $engagement = $this->engagement;

        return $user->isAdministrator()
            || (int) $user->id === (int) $engagement?->lead_auditor_id
            || (int) $user->id === (int) $engagement?->spt?->penyelia_id
            || (int) $user->id === (int) $engagement?->spt?->penanggungjawab_id;
    }

    /** Dokumen / file pendukung sesuai AP (tersimpan di Audit Documents). */
    public function documents(): HasMany
    {
        return $this->hasMany(AuditDocument::class, 'audit_procedure_id')->whereNull('superseded_at')->latest('id');
    }

    /** Kertas Kerja Pemeriksaan (KKP) untuk prosedur ini. */
    public function workingPaper(): HasOne
    {
        return $this->hasOne(WorkingPaper::class, 'audit_procedure_id');
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(AuditEngagement::class, 'audit_engagement_id');
    }

    /** User termasuk auditor pelaksana prosedur ini. */
    public function isAssigned(User $user): bool
    {
        return (int) $user->id === (int) $this->auditor_id || $this->auditors->contains('id', $user->id);
    }

    /** Nama seluruh auditor pelaksana (auditor utama lebih dulu). */
    public function getAuditorNamesAttribute(): string
    {
        $names = $this->auditors->sortBy(fn ($u) => (int) $u->id === (int) $this->auditor_id ? 0 : 1)->pluck('name');

        return $names->isNotEmpty() ? $names->implode(', ') : ($this->auditor?->name ?? '-');
    }

    /** Auditor pelaksana (multi-pilih dari tim SPT). */
    public function auditors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'audit_procedure_user')->withTimestamps();
    }

    /** Auditor utama (pilihan pertama). */
    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auditor_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Engagement yang tahapnya disinkronkan saat prosedur disimpan (Audit Program Completed → tahap KKP). */
    public function stageEngagements(): Collection
    {
        return collect([$this->engagement()->first()])->filter();
    }
}
