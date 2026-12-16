<?php

namespace App\Models;

use App\Models\Concerns\RestrictedToSpt;
use App\Models\Concerns\SyncsEngagementStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Executive Summary (EXSUM) format resmi DA-010 untuk Direktur Utama — hanya audit PKPT (SPT DA-001SPT, portal Reguler).
 * Disusun Penanggungjawab SPT setelah Laporan Audit disetujui: Draft → Final (oleh Penanggungjawab sendiri, tanpa approver
 * lain) → Completed setelah EXSUM bertanda tangan basah diunggah.
 * Setiap temuan diberi rating High / Moderate / Low (dicetak; bahan audit universe tahun berikutnya). Lesson learned
 * per penugasan tidak dicetak — direkap di menu Reports untuk laporan Internal Audit Danantara.
 */
class Exsum extends Model
{
    use RestrictedToSpt;
    use SyncsEngagementStage;

    /** Rating temuan (kriteria ukur masih dibahas bersama tim audit PT Garuda Indonesia). */
    public const RATINGS = ['High', 'Moderate', 'Low'];

    /** Saran awal rating dari Risk DTS (Finding::SEVERITIES); tetap dapat diubah Penanggungjawab. */
    public const RATING_FROM_SEVERITY = ['CRITICAL' => 'High', 'HIGH' => 'High', 'MEDIUM' => 'Moderate', 'LOW' => 'Low'];

    /** Warna badge rating: kelas Tailwind (layar) & hex (dokumen cetak). */
    public const RATING_STYLES = [
        'High' => ['class' => 'bg-red-100 text-red-700 border-red-200', 'dot' => 'bg-red-600', 'hex' => '#c00000'],
        'Moderate' => ['class' => 'bg-amber-100 text-amber-800 border-amber-200', 'dot' => 'bg-amber-500', 'hex' => '#b45309'],
        'Low' => ['class' => 'bg-green-100 text-green-700 border-green-200', 'dot' => 'bg-green-600', 'hex' => '#15803d'],
    ];

    /** Jenis SPT yang memiliki EXSUM: PKPT. */
    public const SPT_TYPE = 'DA-001SPT';

    public const SIGNED_DISK = 'local';

    public const SIGNED_TYPES = ['pdf', 'png', 'jpg', 'jpeg'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'finalized_at' => 'datetime',
            'signed_uploaded_at' => 'datetime',
        ];
    }

    public function lhp(): BelongsTo
    {
        return $this->belongsTo(Lhp::class);
    }

    public function spt(): BelongsTo
    {
        return $this->belongsTo(Spt::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExsumItem::class)->orderBy('urutan')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function signedUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_uploaded_by');
    }

    /** Engagement SPT ini: tahap Executive Summary → MTL saat EXSUM Final. */
    public function stageEngagements(): Collection
    {
        return $this->spt_id ? AuditEngagement::where('spt_id', $this->spt_id)->get() : collect();
    }

    /* ---------------- Cakupan & hak ---------------- */

    private static ?bool $ready = null;

    /**
     * Tabel EXSUM sudah dimigrasi. Selama migration belum dijalankan (mis. database live), modul EXSUM nonaktif:
     * Laporan Audit, badge, tahap engagement, Audit Bank, dan Reports berjalan seperti sebelumnya.
     */
    public static function ready(): bool
    {
        if (static::$ready !== null) {
            return static::$ready;
        }
        if (\Illuminate\Support\Facades\Cache::get('exsum:ready')) {
            return static::$ready = true;
        }
        try {
            $ready = \Illuminate\Support\Facades\Schema::hasTable('exsums') && \Illuminate\Support\Facades\Schema::hasTable('exsum_items');
        } catch (\Throwable) {
            $ready = false;
        }
        $ready ? \Illuminate\Support\Facades\Cache::forever('exsum:ready', true) : null;

        return static::$ready = $ready;
    }

    /** SPT ini memakai EXSUM: PKPT (DA-001SPT) di portal Reguler. Desk Audit, Special Audit, dan Audit Khusus tidak. */
    public static function appliesToSpt(?Spt $spt): bool
    {
        return $spt !== null && static::ready() && $spt->documentType() === self::SPT_TYPE && ! $spt->isRiksus();
    }

    public static function appliesTo(Lhp $lhp): bool
    {
        return static::appliesToSpt($lhp->spt);
    }

    /** Penanggungjawab pada SPT Laporan. */
    public static function isPenanggungjawabOf(?Spt $spt, User $user): bool
    {
        return $spt?->penanggungjawab_id !== null && (int) $spt->penanggungjawab_id === (int) $user->id;
    }

    /**
     * Buat EXSUM: Laporan PKPT yang sudah disetujui, oleh Penanggungjawab SPT-nya (tanpa pengecualian Administrator),
     * satu EXSUM per Laporan.
     */
    public static function canCreateFor(Lhp $lhp, User $user): bool
    {
        return static::appliesTo($lhp) && $lhp->isApproved()
            && static::isPenanggungjawabOf($lhp->spt, $user)
            && ! static::where('lhp_id', $lhp->id)->exists();
    }

    public function isPenanggungjawab(User $user): bool
    {
        return static::isPenanggungjawabOf($this->spt, $user);
    }

    public function isFinal(): bool
    {
        return $this->status === 'FINAL';
    }

    /** Completed: Final dan EXSUM bertanda tangan basah sudah diunggah. */
    public function isCompleted(): bool
    {
        return $this->isFinal() && filled($this->signed_file_path);
    }

    /** Ubah isi: Penanggungjawab selama Draft. */
    public function canEdit(User $user): bool
    {
        return ! $this->isFinal() && $this->isPenanggungjawab($user);
    }

    public function canFinalize(User $user): bool
    {
        return $this->canEdit($user);
    }

    /** Unggah EXSUM bertanda tangan: Penanggungjawab (atau Administrator) setelah Final. */
    public function canUploadSigned(User $user): bool
    {
        return $this->isFinal() && ($this->isPenanggungjawab($user) || $user->isAdministrator());
    }

    /** @return array{label:string,class:string,icon:string} */
    public function statusMeta(): array
    {
        return match (true) {
            $this->isCompleted() => ['label' => 'Completed', 'class' => 'bg-green-100 text-green-700 border-green-200', 'icon' => 'fa-flag-checkered'],
            $this->isFinal() => ['label' => 'Final', 'class' => 'bg-sky-100 text-sky-700 border-sky-200', 'icon' => 'fa-circle-check'],
            default => ['label' => 'Draft', 'class' => 'bg-gray-100 text-gray-700 border-gray-200', 'icon' => 'fa-pen'],
        };
    }

    /**
     * Isian yang belum lengkap untuk Finalkan: setiap temuan wajib memiliki rating, lesson learned wajib diisi.
     *
     * @return array<int, string>
     */
    public function finalizeProblems(): array
    {
        $items = $this->items()->get();
        $problems = [];
        if ($items->isEmpty()) {
            $problems[] = 'EXSUM belum memuat poin hasil pemeriksaan.';
        }
        $unrated = $items->filter(fn (ExsumItem $item) => ! in_array($item->rating, self::RATINGS, true))->count();
        if ($unrated) {
            $problems[] = "{$unrated} temuan belum diberi rating High / Moderate / Low.";
        }
        if (trim(strip_tags((string) $this->lesson_learned)) === '') {
            $problems[] = 'Lesson learned penugasan belum diisi.';
        }

        return $problems;
    }

    /** Jumlah temuan per rating: ['High' => n, 'Moderate' => n, 'Low' => n]. */
    public function ratingCounts(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $counts = $items->countBy('rating');

        return collect(self::RATINGS)->mapWithKeys(fn ($rating) => [$rating => (int) ($counts[$rating] ?? 0)])->all();
    }

    /** Baris lesson learned (satu pelajaran per baris, penomoran di depan dibuang). */
    public function lessonLines(): array
    {
        return array_values(array_filter(array_map(
            fn ($line) => trim(preg_replace('~^\s*(?:\d+[.)]|[-•*])\s*~u', '', $line)),
            preg_split('~\R~', (string) $this->lesson_learned)
        )));
    }

    /* ---------------- Isian bawaan dari Laporan ---------------- */

    /** Nomor EXSUM mengikuti penomoran Laporan: .../LHP-005/2025 → CITILINK/JKTDA/SUM-005/2025. */
    public static function numberFor(Lhp $lhp): string
    {
        $base = preg_match('~LHP-(\d+)/(\d{4})~i', (string) $lhp->nomor_lhp, $m)
            ? sprintf('CITILINK/JKTDA/SUM-%s/%s', $m[1], $m[2])
            : sprintf('CITILINK/JKTDA/SUM-%03d/%s', $lhp->id, ($lhp->tanggal_lhp ?? now())->format('Y'));
        $code = $base;
        for ($i = 2; static::where('nomor', $code)->exists(); $i++) {
            $code = $base.'-'.$i;
        }

        return $code;
    }

    /** Isi awal EXSUM baru (dapat disunting Penanggungjawab di form). */
    public static function defaultsFromLhp(Lhp $lhp): array
    {
        $lhp->loadMissing('spt.penanggungjawab');
        $spt = $lhp->spt;
        $year = $spt?->listYear() ?: ($lhp->tanggal_lhp ?? now())->format('Y');

        return [
            'lhp_id' => $lhp->id,
            'spt_id' => $lhp->spt_id,
            'nomor' => static::numberFor($lhp),
            'tanggal' => now(),
            'kepada' => 'Direktur Utama',
            'tembusan' => 'Komite Audit',
            'dari' => 'Internal Audit Group Head',
            'perihal' => (string) $lhp->judul_lhp,
            'pembuka' => 'Bersama ini kami sampaikan Executive Summary '.trim((string) $lhp->judul_lhp)
                .' sebagai pelaksanaan Program Kerja Pengawasan Tahunan (PKPT) Tahun '.$year
                .' dengan surat tugas nomor '.($spt?->nomor_surat ?: '-').'.',
            'penutup' => 'Demikian kami sampaikan, atas perhatian Bapak kami ucapkan terima kasih.',
            'signer_title' => 'Internal Audit Group Head',
            'signer_name' => $spt?->penanggungjawab?->name,
        ];
    }

    /**
     * Poin awal per temuan Laporan (temuan disetujui Penyelia, urut seperti Matriks Tindak Lanjut):
     * poin = Temuan MTL (atau judul temuan), UIC & Rekomendasi dari MTL, rating disarankan dari Risk DTS.
     *
     * @return Collection<int, array{finding_id:int,judul:string,code:?string,risk:string,poin:string,uic:string,rekomendasi:string,rating:?string}>
     */
    public static function itemDefaults(Lhp $lhp): Collection
    {
        $rows = $lhp->mtlRows()->keyBy('code');

        return $lhp->uraianFindings()->values()->map(function (Finding $finding) use ($rows) {
            $row = $rows->get($finding->nomor_dts) ?? [];
            $poin = trim((string) ($row['temuan'] ?? '')) ?: trim((string) $finding->kesimpulan_temuan) ?: trim((string) $finding->title);

            return [
                'finding_id' => (int) $finding->id,
                'judul' => (string) $finding->title,
                'code' => $finding->nomor_dts,
                'risk' => $finding->risk_level,
                'poin' => $poin,
                'uic' => ($row['uic'] ?? '-') !== '-' ? (string) $row['uic'] : (string) ($finding->department?->code ?: $finding->pic),
                'rekomendasi' => implode("\n", $row['rekomendasi'] ?? []) ?: trim((string) $finding->kesimpulan_rekomendasi),
                'rating' => self::RATING_FROM_SEVERITY[$finding->severity] ?? null,
            ];
        });
    }

    /** Teks rekomendasi tanpa awalan "agar" ganda: dokumen mencetak "UIC agar …". */
    public static function withoutAgar(?string $text): string
    {
        return trim(preg_replace('~^\s*agar\s+~iu', '', (string) $text));
    }
}
