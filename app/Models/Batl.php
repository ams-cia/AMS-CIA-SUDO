<?php

namespace App\Models;

use App\Models\Concerns\SptApprovalDocument;
use App\Support\AuditTrail;
use App\Support\RichText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Berita Acara Tindak Lanjut (BATL) per SPT — format resmi (acuan BATL 00007-2026):
 * judul bertumpuk antara Group auditee dan Internal Audit Group, paragraf pembuka yang merujuk LHP,
 * Matriks Tindak Lanjut (temuan DTS disetujui Penyelia + rekomendasi LHP + Status & Keterangan diisi manual),
 * paragraf penutup, dan tanda tangan (Diajukan Oleh; Disetujui Oleh Internal Audit & auditee).
 * Alur: Draft disusun Penyelia SPT → diajukan → disetujui Penanggungjawab SPT (atau dikembalikan dengan catatan).
 * Saat disetujui, Status & Keterangan BATL diterapkan ke rekomendasi di menu Follow Up (MTL).
 */
class Batl extends Model
{
    use SptApprovalDocument {
        canCreateFromSpt as private allowedOnSpt;
    }

    /** Status Laporan Audit yang sudah disetujui Penanggungjawab. */
    public const APPROVED_LHP_STATUSES = ['APPROVED', 'FINAL'];

    /** Status Tindak Lanjut per baris (diisi manual). */
    public const ITEM_STATUSES = ['Open', 'In Progress', 'Closed'];

    public const DEFAULT_TEMPAT = 'PT Citilink Indonesia Head Office';

    public const DEFAULT_PIHAK_IA = 'Internal Audit Group';

    public const DEFAULT_KODE_IA = 'JKTDA';

    public const DEFAULT_IA_JABATAN = 'Internal Audit Group Head';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tanggal_batl' => 'date',
            'approved_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BatlItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function lhp(): BelongsTo
    {
        return $this->belongsTo(Lhp::class);
    }

    /**
     * BATL hanya dibuat untuk audit yang Laporan Audit-nya sudah disetujui Penanggungjawab
     * (selain syarat peran: Penyelia SPT yang APPROVED, atau Administrator).
     */
    public static function canCreateFromSpt(Spt $spt, User $user): bool
    {
        return static::allowedOnSpt($spt, $user)
            && Lhp::where('spt_id', $spt->id)->whereIn('status', self::APPROVED_LHP_STATUSES)->exists();
    }

    /** SPT pilihan form BATL: hanya yang Laporan Audit-nya disetujui; terbaru lebih dulu. */
    public static function creatableSpts(User $user): Collection
    {
        $approved = Lhp::whereIn('status', self::APPROVED_LHP_STATUSES)->whereNotNull('spt_id')->pluck('spt_id')->unique();

        return Spt::whereIn('id', $approved)->with('department')->orderByDesc('tanggal_surat')->orderByDesc('id')->get()
            ->filter(fn (Spt $spt) => static::allowedOnSpt($spt, $user))->values();
    }

    /** Nomor berikutnya: JKTDA/BA/NNNNN/YYYY (urut per tahun). */
    public static function nextNumber(): string
    {
        $year = date('Y');
        $last = static::where('nomor_batl', 'like', '%/BA/%/'.$year)->pluck('nomor_batl')
            ->map(fn ($code) => (int) (explode('/', $code)[2] ?? 0))->max() ?? 0;
        do {
            $code = sprintf('%s/BA/%05d/%s', self::DEFAULT_KODE_IA, ++$last, $year);
        } while (static::where('nomor_batl', $code)->exists());

        return $code;
    }

    /** LHP rujukan SPT: yang sudah disetujui lebih dulu, lalu yang terbaru. */
    public static function lhpFor(Spt $spt): ?Lhp
    {
        return Lhp::where('spt_id', $spt->id)->get()
            ->sortByDesc(fn (Lhp $lhp) => [$lhp->isApproved() ? 1 : 0, $lhp->id])->first();
    }

    /** Isian awal BATL dari SPT (judul, para pihak, LHP rujukan, penandatangan). Seluruhnya dapat diubah di form. */
    public static function defaultsFromSpt(Spt $spt): array
    {
        $spt->loadMissing(['department', 'penanggungjawab', 'penyelia', 'engagements']);
        $department = $spt->department;

        return [
            'judul_batl' => trim((string) ($spt->engagements->first()?->title ?: $spt->perihal)),
            'tempat' => self::DEFAULT_TEMPAT,
            'pihak_auditee' => $department?->name,
            'kode_auditee' => $department?->code,
            'pihak_ia' => self::DEFAULT_PIHAK_IA,
            'kode_ia' => self::DEFAULT_KODE_IA,
            'lhp_id' => static::lhpFor($spt)?->id,
            'diajukan_jabatan' => $spt->penyelia?->job_title,
            'diajukan_nama' => $spt->penyelia?->name,
            'ia_jabatan' => self::DEFAULT_IA_JABATAN,
            'ia_nama' => $spt->penanggungjawab?->name,
            'auditee_jabatan' => $department ? ($department->position ?: $department->name.' Head') : null,
            'auditee_nama' => null,
        ];
    }

    /**
     * Baris sumber Matriks Tindak Lanjut: satu baris per temuan DTS yang sudah disetujui Penyelia.
     * Temuan = paragraf pertama Kondisi (atau judul); Rekomendasi = rekomendasi MTL temuan (Matriks Tindak Lanjut LHP)
     * atau isi Rekomendasi DTS; UIC & Direktorat mengikuti aturan Lhp::mtlRows().
     *
     * @return Collection<int, array{finding_id: int, temuan: string, rekomendasi: string, uic: string, direktorat: string, title: string}>
     */
    public static function sourceRows(Spt $spt): Collection
    {
        return Finding::with(['recommendations', 'department', 'directorate'])
            ->where('spt_id', $spt->id)->whereNotNull('penyelia_approved_at')->orderBy('id')->get()
            ->map(function (Finding $finding) {
                $recommendations = $finding->recommendations;
                $first = $recommendations->first();
                $texts = $recommendations->isNotEmpty()
                    ? $recommendations->pluck('recommendation')->all()
                    : array_filter([RichText::plain($finding->rekomendasi)]);

                return [
                    'finding_id' => $finding->id,
                    'title' => (string) $finding->title,
                    'temuan' => Lhp::lead($finding->kondisi) ?: (string) $finding->title,
                    'rekomendasi' => implode("\n", array_map(fn ($text) => trim(preg_replace('~\s*\R\s*~', ' ', (string) $text)), $texts)),
                    'uic' => (string) ($first?->pic ?: ($finding->pic ?: ($finding->department?->code ?? '-'))),
                    'direktorat' => (string) ($finding->directorate?->code ?: ($finding->directorate?->name ?? '-')),
                ];
            })->values();
    }

    /**
     * Simpan baris: kolom sumber diperbarui dari DTS/LHP, Status & Keterangan dari isian form (kunci finding_id).
     * Temuan yang tidak lagi termasuk sumber dihapus dari BATL.
     *
     * @param  array<int|string, array{status?: ?string, keterangan?: ?string}>  $input
     */
    public function syncItems(array $input): void
    {
        $rows = $this->spt ? static::sourceRows($this->spt) : collect();
        $keep = [];

        foreach ($rows as $index => $row) {
            $manual = $input[$row['finding_id']] ?? [];
            $status = in_array($manual['status'] ?? null, self::ITEM_STATUSES, true) ? $manual['status'] : null;
            $item = $this->items()->updateOrCreate(['finding_id' => $row['finding_id']], [
                'sort_order' => $index + 1,
                'temuan' => $row['temuan'],
                'rekomendasi' => $row['rekomendasi'],
                'uic' => $row['uic'],
                'direktorat' => $row['direktorat'],
                'status' => $status,
                'keterangan' => filled(trim((string) ($manual['keterangan'] ?? ''))) ? trim($manual['keterangan']) : null,
            ]);
            $keep[] = $item->id;
        }

        $this->items()->whereNotIn('id', $keep)->delete();
    }

    /** Nomor baris (1, 2, …) yang Status atau Keterangan-nya belum diisi. */
    public function incompleteRows(): array
    {
        return $this->items->values()->filter(fn (BatlItem $item) => ! $item->isComplete())->keys()->map(fn ($i) => $i + 1)->values()->all();
    }

    /** "Jumat, Tanggal 27 Februari 2026 (27-02-2026)". */
    public function hariTanggal(bool $withNumeric = true): string
    {
        $date = Carbon::parse($this->tanggal_batl)->locale('id');

        return $date->translatedFormat('l').', Tanggal '.$date->translatedFormat('d F Y').($withNumeric ? ' ('.$date->format('d-m-Y').')' : '');
    }

    /** Paragraf pembuka sesuai format resmi. */
    public function openingText(): string
    {
        $lhp = $this->lhp;
        $laporan = $lhp
            ? 'yang mengacu kepada laporan nomor: '.$lhp->nomor_lhp.' tanggal '.$lhp->tanggal_lhp?->locale('id')->translatedFormat('d F Y').' '
            : '';

        return 'Pada hari '.$this->hariTanggal().' bertempat di '.($this->tempat ?: self::DEFAULT_TEMPAT)
            .', telah dilakukan penandatanganan Berita Acara Tindak Lanjut atas '.$this->judul_batl.' '.$laporan
            .'oleh dan antara '.$this->party($this->pihak_auditee, $this->kode_auditee).' dan '.$this->party($this->pihak_ia ?: self::DEFAULT_PIHAK_IA, $this->kode_ia)
            .'. Terdapat rekomendasi dengan rincian sesuai Matriks Tindak Lanjut (MTL) pemeriksaan beserta status tindak lanjutnya '
            .'berdasarkan bukti pendukung yang kami terima sebagai berikut:';
    }

    /** Paragraf penutup sesuai format resmi. */
    public function closingText(): string
    {
        return 'Demikian Berita Acara Tindak Lanjut ini dibuat dan ditandatangani pada '.$this->hariTanggal(false)
            .' sebagaimana dimaksud pada awal Berita Acara ini, dibuat dalam rangkap (dua) asli untuk digunakan sebagaimana mestinya.';
    }

    private function party(?string $name, ?string $code): string
    {
        $name = trim((string) $name) ?: '-';

        return filled($code) ? "{$name} ({$code})" : $name;
    }

    /**
     * MTL mengikuti BATL: saat BATL disetujui, Status & Keterangan setiap baris diterapkan ke rekomendasi
     * temuan tersebut di menu Follow Up (MTL). Temuan tanpa rekomendasi MTL dibuatkan dari isi Rekomendasi DTS.
     */
    public function syncToFollowUp(User $user): int
    {
        $updated = 0;
        foreach ($this->items()->with('finding.recommendations', 'finding.department')->get() as $item) {
            if (! $item->finding || ! in_array($item->status, self::ITEM_STATUSES, true)) {
                continue;
            }
            $recommendations = $item->finding->recommendations;
            if ($recommendations->isEmpty() && ($created = Recommendation::createFromFinding($item->finding))) {
                $recommendations = collect([$created]);
            }

            foreach ($recommendations as $recommendation) {
                $from = $recommendation->status;
                $note = $item->keterangan;
                match ($item->status) {
                    'Closed' => $recommendation->fill([
                        'status' => 'Closed', 'closed_at' => $recommendation->closed_at ?? now(), 'closed_by' => $recommendation->closed_by ?? $user->id,
                        'closure_note' => $note,
                    ]),
                    'In Progress' => $recommendation->fill([
                        'status' => 'In Progress', 'started_at' => $recommendation->started_at ?? now(), 'progress_note' => $note,
                        'closed_at' => null, 'closed_by' => null,
                    ]),
                    default => $recommendation->fill(['status' => 'Open', 'progress_note' => $note, 'closed_at' => null, 'closed_by' => null]),
                };
                if (! $recommendation->isDirty()) {
                    continue;
                }
                $recommendation->save();
                $updated++;
                AuditTrail::record('recommendation.batl_sync', $recommendation, [
                    'batl' => $this->nomor_batl, 'from' => $from, 'to' => $recommendation->status, 'note' => $note,
                ]);
            }
        }

        return $updated;
    }
}
