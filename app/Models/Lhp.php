<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPortal;
use App\Models\Concerns\RestrictedToSpt;
use App\Models\Concerns\SptApprovalDocument;
use App\Models\Concerns\SyncsEngagementStage;
use App\Support\RichText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * Laporan Hasil Pemeriksaan (LHP) format resmi beserta Matriks Tindak Lanjut (MTL) — daftar rekomendasi SPT-nya.
 * Alur: Draft LHP & MTL disusun Penyelia SPT → diajukan → disetujui Penanggungjawab SPT (atau dikembalikan dengan catatan).
 */
class Lhp extends Model
{
    use BelongsToPortal;
    use SptApprovalDocument;
    use RestrictedToSpt;
    use SyncsEngagementStage;

    /** Engagement SPT ini; tahapnya disinkronkan saat LHP disimpan (LHP disusun → LHA, disetujui → MTL). */
    public function stageEngagements(): Collection
    {
        return AuditEngagement::where('spt_id', $this->spt_id)->get();
    }

    /** Isian rich text (editor): field => judul pada dokumen. */
    public const RICH_FIELDS = [
        'pembuka' => 'Paragraf Pembuka',
        'kesimpulan' => 'Kesimpulan',
        'rekomendasi' => 'Rekomendasi',
        'dasar_pemeriksaan' => 'Dasar Pemeriksaan',
        'latar_belakang' => 'Latar Belakang Pemeriksaan',
        'tujuan_pemeriksaan' => 'Tujuan Pemeriksaan',
        'ruang_lingkup' => 'Ruang Lingkup Pemeriksaan',
        'metodologi' => 'Metodologi Pemeriksaan',
        'uraian_hasil' => 'Uraian Hasil Pemeriksaan',
    ];

    /** II.A Pendahuluan, urut sesuai dokumen. */
    public const PENDAHULUAN = ['dasar_pemeriksaan', 'latar_belakang', 'tujuan_pemeriksaan', 'ruang_lingkup', 'metodologi'];

    public const IMAGE_DISK = 'local';

    public const IMAGE_DIR = 'lhp-images';

    public const SURAT_KUASA_TYPES = ['pdf', 'png', 'jpg', 'jpeg'];

    /** Laporan bertanda tangan basah (diunggah setelah disetujui) — sama dengan SPT bertanda tangan. */
    public const SIGNED_DISK = 'local';

    public const SIGNED_TYPES = ['pdf', 'png', 'jpg', 'jpeg'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tanggal_lhp' => 'date',
            'approved_at' => 'datetime',
            'submitted_at' => 'datetime',
            'signed_uploaded_at' => 'datetime',
        ];
    }

    /**
     * Draft LHP hanya disusun oleh Penyelia SPT terkait (tanpa pengecualian peran akun, termasuk Administrator),
     * pada SPT yang sudah disetujui dan sudah sampai tahap DTS: minimal satu temuan DTS SPT itu disetujui Penyelia.
     */
    public static function canCreateFromSpt(Spt $spt, User $user): bool
    {
        return $spt->status === 'APPROVED'
            && $spt->penyelia_id !== null && (int) $spt->penyelia_id === (int) $user->id
            && Finding::where('spt_id', $spt->id)->whereNotNull('penyelia_approved_at')->exists();
    }

    /**
     * SPT yang masih dapat dibuatkan Draft LHP oleh user: satu Laporan per SPT — SPT yang Laporannya sudah dibuat
     * tidak dapat dibuatkan Draft lagi.
     */
    public static function availableSpts(User $user): Collection
    {
        $taken = static::whereNotNull('spt_id')->pluck('spt_id')->map(fn ($id) => (int) $id)->all();

        return static::creatableSpts($user)->reject(fn (Spt $spt) => in_array((int) $spt->id, $taken, true))->values();
    }

    /** SPT milik user (Penyelia) yang Laporannya sudah dibuat — ditampilkan nonaktif pada pilihan SPT. */
    public static function draftedSpts(User $user): Collection
    {
        $available = static::availableSpts($user)->pluck('id')->all();

        return static::creatableSpts($user)->reject(fn (Spt $spt) => in_array($spt->id, $available, true))->values();
    }

    /** HTML siap tampil untuk isian rich text. */
    public function rich(string $field): string
    {
        return RichText::render($this->{$field}, null, true);
    }

    /** Laporan yang isinya memuat gambar ini. */
    public static function containingImage(string $file): Builder
    {
        $like = '%'.addcslashes($file, '%_\\').'%';

        return static::query()->where(function (Builder $query) use ($like) {
            foreach (array_keys(self::RICH_FIELDS) as $field) {
                $query->orWhere($field, 'like', $like);
            }
            $query->orWhereHas('narratives', fn (Builder $narratives) => $narratives->where('uraian', 'like', $like));
        });
    }

    /** Baris "Lampiran" pada surat pengantar. */
    public function lampiranLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~\R~', (string) $this->lampiran_surat))));
    }

    /**
     * Sub-judul Uraian Hasil Pemeriksaan (untuk Daftar Isi): heading pada pengantar uraian,
     * lalu judul setiap temuan yang diuraikan ("1. Judul temuan").
     */
    public function uraianHeadings(): array
    {
        preg_match_all('~<h[23]\b[^>]*>(.*?)</h[23]>~is', (string) $this->uraian_hasil, $matches);
        $intro = array_values(array_filter(array_map(fn ($html) => trim(RichText::text($html)), $matches[1])));

        return [...$intro, ...$this->uraianFindings()->values()->map(fn (Finding $finding, int $index) => ($index + 1).'. '.$finding->title)->all()];
    }

    /** Executive Summary Laporan ini (hanya PKPT; lihat Exsum::appliesTo). */
    public function exsum(): HasOne
    {
        return $this->hasOne(Exsum::class);
    }

    /** Isian bebas Matriks Tindak Lanjut (Temuan & Rekomendasi per temuan DTS). */
    public function mtlItems(): HasMany
    {
        return $this->hasMany(LhpMtlItem::class);
    }

    public function signedUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_uploaded_by');
    }

    /** Completed: Laporan yang sudah disetujui dan file bertanda tangan basahnya sudah diunggah. */
    public function isCompleted(): bool
    {
        return in_array($this->status, ['APPROVED', 'FINAL'], true) && filled($this->signed_file_path);
    }

    /** Unggah / ganti Laporan bertanda tangan: Penyelia SPT (atau Administrator) setelah Laporan disetujui. */
    public function canUploadSigned(User $user): bool
    {
        return in_array($this->status, ['APPROVED', 'FINAL'], true) && ($user->can('manage-data') || $this->isPenyelia($user));
    }

    /**
     * Isi Matriks Tindak Lanjut masuk menu Recommendations (dipanggil saat Laporan bertanda tangan diunggah):
     * satu rekomendasi per temuan yang Rekomendasi MTL-nya terisi. Rekomendasi pertama temuan (kode terkecil) diperbarui
     * — teks Rekomendasi, Temuan & Target Waktu — atau dibuat baru (REC-YYYY-NNN-NN). Aman dijalankan ulang.
     * Mengembalikan jumlah rekomendasi yang dibuat / diperbarui.
     */
    public function syncRecommendations(?User $user = null): int
    {
        $allowed = $this->uraianFindings()->keyBy('id');
        $count = 0;

        $items = $this->mtlItems()->get()->keyBy('finding_id');
        foreach ($allowed as $finding) {
            // Isian MTL di Laporan; kosong → Kesimpulan temuan di DTS
            $item = $items->get($finding->id);
            $text = trim((string) $item?->rekomendasi) ?: trim((string) $finding->kesimpulan_rekomendasi);
            if ($text === '') {
                continue;
            }
            $temuan = trim((string) $item?->temuan) ?: trim((string) $finding->kesimpulan_temuan) ?: null;
            $recommendation = $finding->recommendations()->orderBy('rec_code')->first();
            if ($recommendation) {
                $recommendation->fill(['recommendation' => $text, 'temuan' => $temuan]);
                if ($finding->target_selesai) {
                    $recommendation->target_date = $finding->target_selesai;
                }
                $recommendation->save();
            } else {
                $finding->loadMissing('department');
                Recommendation::create([
                    'finding_id' => $finding->id,
                    'recommendation' => $text,
                    'temuan' => $temuan,
                    'priority' => Recommendation::SEVERITY_MAP[$finding->severity] ?? 'Medium',
                    'pic' => $finding->pic ?: ($finding->department->position ?? 'Pimpinan '.($finding->department->name ?? 'Group Divisi')),
                    'target_date' => $finding->target_selesai ?? now()->addDays(30),
                    'created_by' => $user?->id ?? $finding->created_by,
                ]);
            }
            $count++;
        }

        return $count;
    }

    /** Uraian per temuan (LHP II.B). */
    public function narratives(): HasMany
    {
        return $this->hasMany(LhpFindingNarrative::class);
    }

    /**
     * Temuan yang diuraikan di LHP: temuan DTS SPT ini yang sudah disetujui Penyelia, urut seperti DTS/MTL.
     *
     * @return Collection<int, Finding>
     */
    public function uraianFindings(): Collection
    {
        return $this->sptFindings()->filter(fn (Finding $finding) => $finding->penyelia_approved_at !== null)->values();
    }

    /**
     * Temuan SPT ini yang belum disetujui Penyelia (ditampilkan sebagai info di form, belum dapat diuraikan).
     *
     * @return Collection<int, Finding>
     */
    public function pendingFindings(): Collection
    {
        // Temuan yang ditolak Penyelia tidak dituangkan ke Laporan (bukan "menunggu")
        return $this->sptFindings()->filter(fn (Finding $finding) => $finding->penyelia_approved_at === null && ! $finding->isRejected())->values();
    }

    /** Aksi log aktivitas perubahan Risk temuan dari form Laporan (tabel audit_logs). */
    public const RISK_LOG_ACTION = 'lhp.risk_changed';

    /** Baris kosong beruntun yang dipertahankan saat isi Laporan dirapikan (spasi buatan Penyelia dihormati). */
    public const MAX_BLANK_LINES = 3;

    /** Edit isi langsung di mode review (Pratinjau): hanya Penyelia SPT, selama Laporan masih Draft; Administrator tidak. */
    public function canInlineEdit(User $user): bool
    {
        return $this->status === 'DRAFT' && $this->isPenyelia($user);
    }

    /**
     * Ubah Risk temuan dari form Laporan: hanya Penyelia SPT, selama Laporan masih Draft (atau Draft baru).
     * Administrator tidak termasuk.
     */
    public function canChangeRisk(User $user): bool
    {
        return ($this->status === null || $this->status === 'DRAFT') && $this->isPenyelia($user);
    }

    /**
     * Log Aktivitas perubahan Risk temuan SPT Laporan ini (terbaru di atas).
     *
     * @return Collection<int, AuditLog>
     */
    public function riskLogs(): Collection
    {
        $ids = $this->sptFindings()->pluck('id');
        if ($ids->isEmpty()) {
            return collect();
        }

        return AuditLog::with('user')->where('action', self::RISK_LOG_ACTION)->where('entity_type', 'Finding')
            ->whereIn('entity_id', $ids)->orderByDesc('timestamp')->orderByDesc('id')->get();
    }

    /** @return Collection<int, Finding> */
    private function sptFindings(): Collection
    {
        if (! $this->spt_id) {
            return collect();
        }

        return $this->sptFindingsCache[$this->spt_id] ??= Finding::with(['department', 'section'])
            ->where('spt_id', $this->spt_id)->orderBy('id')->get();
    }

    /** @var array<int, Collection<int, Finding>> */
    private array $sptFindingsCache = [];

    /** Uraian tersimpan per temuan: finding_id => HTML. */
    public function narrativeTexts(): array
    {
        if (! $this->exists) {
            return [];
        }

        return $this->narratives()->pluck('uraian', 'finding_id')->map(fn ($html) => (string) $html)->all();
    }

    /** HTML siap tampil untuk uraian satu temuan. */
    public static function renderNarrative(?string $html): string
    {
        return RichText::render($html, null, true);
    }

    /**
     * Draf uraian satu temuan dari isi DTS (tombol "Salin isi DTS sebagai draf"); judul temuan tidak ikut
     * karena dicetak otomatis di dokumen.
     */
    public static function narrativeDraft(Finding $finding): string
    {
        $p = fn (?string $text) => RichText::forEditor($text, true); // tabel & gambar/chart DTS ikut
        $part = fn (string $label, ?string $text) => filled($text) ? '<p><strong>'.$label.'</strong></p>'.$p($text) : '';

        return $p($finding->kondisi)
            .$part('Kriteria', $finding->kriteria).$part('Sebab', $finding->sebab).$part('Akibat', $finding->akibat)
            .$part('Hasil klarifikasi dengan Divisi terkait adalah sebagai berikut:', $finding->tanggapan_auditee)
            .$part('Untuk itu kami merekomendasikan kepada:', $finding->rekomendasi);
    }

    public function suratKuasaIsImage(): bool
    {
        return $this->surat_kuasa_path && in_array(strtolower(pathinfo($this->surat_kuasa_path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true);
    }

    /** MTL: rekomendasi atas seluruh temuan (DTS) SPT ini. */
    public function recommendations(): Collection
    {
        return Recommendation::with('finding')->whereHas('finding', fn ($query) => $query->where('spt_id', $this->spt_id))->orderBy('rec_code')->get();
    }

    /**
     * Lampiran — Matriks Tindak Lanjut, satu blok per temuan DTS yang sudah disetujui Penyelia (sama dengan II.B):
     * - Temuan: judul (tebal) + isian bebas Temuan MTL di form Laporan (kosong → Kesimpulan "Temuan" di DTS; bukan Kondisi);
     * - Rekomendasi: isian bebas Rekomendasi MTL (kosong → Kesimpulan "Rekomendasi" di DTS; kosong bila belum diisi);
     * - UIC: kode Group Divisi temuan; Direktorat: kode Direktorat temuan (atau Direktorat induk Group Divisi-nya);
     * - Status & Keterangan Tindak Lanjut: dari BATL (diterapkan ke rekomendasi saat BATL disetujui), awalnya Open;
     * - Target Waktu: dari Laporan (II.C) / rekomendasi.
     */
    public function mtlRows(): Collection
    {
        if (! $this->spt_id) {
            return collect();
        }

        $items = $this->exists ? $this->mtlItems()->get()->keyBy('finding_id') : collect();

        return Finding::with(['recommendations', 'department.directorate', 'divisions.directorate', 'directorate', 'directorates'])
            ->where('spt_id', $this->spt_id)->whereNotNull('penyelia_approved_at')->orderBy('id')->get()
            ->map(function (Finding $finding) use ($items) {
                // Isian bebas Penyelia di form Laporan (MTL); kosong → Kesimpulan temuan di DTS (Temuan & Rekomendasi)
                $item = $items->get($finding->id);
                $mtlTemuan = trim((string) $item?->temuan) ?: trim((string) $finding->kesimpulan_temuan);
                $mtlRekomendasi = trim((string) $item?->rekomendasi) ?: trim((string) $finding->kesimpulan_rekomendasi);
                $recommendations = $finding->recommendations->sortBy('rec_code')->values();
                $first = $recommendations->first();
                $uic = $finding->uicCodes() ?: '-';
                // Direktorat dicentang di DTS; bila kosong, Direktorat induk Group Divisi temuan
                $direktorat = $finding->directorateCodes() ?: '-';
                $notes = $recommendations->map(fn ($r) => $r->status === 'Closed' ? ($r->closure_note ?: $r->progress_note) : $r->progress_note)
                    ->map(fn ($note) => trim((string) $note))->filter()->unique()->values();
                $statuses = $recommendations->pluck('status')->filter()->unique()->values();

                return [
                    'code' => $finding->nomor_dts,
                    'judul' => $finding->title,
                    // Bukan dari Kondisi: kosong bila MTL & Kesimpulan DTS belum diisi
                    'temuan' => $mtlTemuan,
                    // Hanya dari form Laporan / Kesimpulan DTS; kosong bila keduanya belum diisi (tidak dari rekomendasi lama / DTS)
                    'rekomendasi' => $mtlRekomendasi !== '' ? array_values(array_filter([static::mtlText($mtlRekomendasi)])) : [],
                    'uic' => $uic,
                    'direktorat' => $direktorat,
                    // Seluruh rekomendasi Closed → Closed; ada yang berjalan → In Progress; selain itu Open
                    'status' => match (true) {
                        $statuses->isEmpty() => 'Open',
                        $statuses->every(fn ($status) => $status === 'Closed') => 'Closed',
                        $statuses->contains('In Progress') || $statuses->contains('Closed') => 'In Progress',
                        default => 'Open',
                    },
                    'keterangan' => $notes->implode("\n"),
                    'target' => ($recommendations->pluck('target_date')->filter()->max() ?? $finding->target_selesai)?->locale('id')->translatedFormat('d M Y'),
                ];
            });
    }

    /** Teks rekomendasi untuk MTL: tanda "(usulan tambahan)" dibuang, spasi dirapikan. */
    public static function mtlText(?string $text): string
    {
        $text = preg_replace('~\s*\(\s*usulan\s+tambahan\s*\)\s*~iu', ' ', (string) $text);

        return trim(preg_replace('~[ \t]{2,}~', ' ', $text));
    }

    /** Paragraf pertama sebuah uraian (ringkas untuk Kesimpulan & Matriks Tindak Lanjut; rinciannya ada di Uraian Hasil). */
    public static function lead(?string $text): string
    {
        return trim((string) preg_split('~\R\s*\R~', trim(RichText::plain($text)), 2)[0]);
    }

    /** Nomor berikutnya: CITILINK/JKTDAQG/LHP-NNN/YYYY. */
    public static function nextNumber(): string
    {
        $year = date('Y');
        // Urutan nomor bersama seluruh portal (Reguler & Audit Khusus): nomor_lhp unik di tabel
        $number = static::withoutGlobalScope(self::PORTAL_SCOPE)->whereYear('created_at', $year)->count();
        do {
            $code = sprintf('CITILINK/JKTDAQG/LHP-%03d/%s', ++$number, $year);
        } while (static::withoutGlobalScope(self::PORTAL_SCOPE)->where('nomor_lhp', $code)->exists());

        return $code;
    }

    /**
     * Isi awal Draft LHP yang disinkronkan dari SPT, Audit Program, dan DTS SPT tersebut.
     * Seluruhnya dapat disunting Penyelia di form.
     */
    public static function defaultsFromSpt(Spt $spt): array
    {
        $spt->loadMissing(['penanggungjawab', 'engagements.procedures']);
        $date = fn ($value) => $value ? Carbon::parse($value)->locale('id')->translatedFormat('d F Y') : null;
        $perihal = trim((string) ($spt->engagements->first()?->title ?: $spt->perihal));
        $procedures = $spt->engagements->flatMap->procedures;
        $findings = Finding::with(['department', 'recommendations'])->where('spt_id', $spt->id)->orderBy('id')->get();
        $period = $spt->tanggal_mulai ? $date($spt->tanggal_mulai).' sampai dengan '.($date($spt->tanggal_selesai) ?? '-') : '…';
        $p = fn (?string $text) => RichText::forEditor($text);
        $list = fn (Collection $items, string $style = 'decimal') => $items->isEmpty() ? ''
            : '<ol style="list-style-type: '.$style.';">'.$items->map(fn ($item) => '<li>'.$item.'</li>')->implode('').'</ol>';
        $unique = fn (string $field) => $procedures->pluck($field)->map(fn ($v) => trim((string) $v))->filter()->unique()->values();

        $scope = $unique('scope');
        $objectives = $unique('objective');
        $methods = $procedures->flatMap(fn (AuditProcedure $procedure) => $procedure->methods ?: array_filter([$procedure->method]))
            ->map(fn ($v) => trim((string) $v))->filter()->unique()->values();

        return [
            'judul_lhp' => $perihal,
            'kepada' => 'Direktur Utama',
            'tembusan' => 'Komite Audit',
            'lampiran_surat' => "Surat Perintah Tugas (SPT)\nMatriks Tindak Lanjut (MTL)",
            'signer_name' => $spt->penanggungjawab?->name,
            'pembuka' => '<p>Sesuai Surat Perintah Tugas No. '.e($spt->nomor_surat).' tanggal '.e($date($spt->tanggal_surat)).', kami telah melakukan '.e($perihal)
                .' dengan waktu pelaksanaan tugas '.e($period).'.</p>'
                .($scope->isNotEmpty() ? '<p>Lingkup pemeriksaan meliputi '.e($scope->implode('; ')).'</p>' : ''),
            'kesimpulan' => $findings->isEmpty() ? '' : '<p>Berdasarkan hasil pengujian dan evaluasi yang kami lakukan, terdapat beberapa poin yang disimpulkan sebagai berikut:</p>'
                .$list($findings->map(fn (Finding $f) => nl2br(e(static::lead($f->kondisi) ?: $f->title), false))),
            'rekomendasi' => $findings->isEmpty() ? '' : '<p>Untuk memastikan bahwa kegiatan perbaikan lebih berkesinambungan, kami memberikan rekomendasi sebagai berikut:</p>'
                .$list($findings->filter(fn (Finding $f) => filled($f->rekomendasi))->map(fn (Finding $f) => '<strong>'.e($f->department?->code ?: ($f->pic ?: 'Divisi terkait')).'</strong> agar '
                    .nl2br(e(lcfirst(trim($f->plainText('rekomendasi')))), false))),
            'penutup' => 'Demikian Laporan Hasil Pemeriksaan ini kami sampaikan. Atas perhatian Bapak/Ibu, kami mengucapkan terima kasih.',
            'dasar_pemeriksaan' => $list(collect([
                'Undang-undang No. 19 tanggal 19 Juni 2003 tentang Badan Usaha Milik Negara (BUMN).',
                'Surat Tugas No. '.e($spt->nomor_surat).' tanggal '.e($date($spt->tanggal_surat)).' perihal '.e($perihal).'.',
            ]), 'lower-alpha'),
            'latar_belakang' => $p(trim((string) $spt->menimbang) === '-' ? null : $spt->menimbang),
            'tujuan_pemeriksaan' => $objectives->isEmpty() ? '' : '<p>Tujuan dilakukannya pemeriksaan adalah:</p>'.$list($objectives->map(fn ($v) => e($v)), 'lower-alpha'),
            'ruang_lingkup' => $p($scope->implode("\n")),
            'metodologi' => '<p>Metode yang digunakan adalah memperoleh bukti-bukti audit melalui '
                .e($methods->isNotEmpty() ? $methods->implode(', ') : 'observasi, wawancara, pemeriksaan dokumen, serta pengujian kepatuhan terhadap prosedur/SOP').'.</p>',
            // Uraian kini diisi per temuan (lhp_finding_narratives); pengantar uraian dibiarkan kosong
            'uraian_hasil' => '',
        ];
    }
}
