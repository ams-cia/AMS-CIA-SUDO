<?php

namespace App\Models;

use App\Models\Concerns\SptApprovalDocument;
use App\Support\RichText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Laporan Hasil Pemeriksaan (LHP) format resmi beserta Matriks Tindak Lanjut (MTL) — daftar rekomendasi SPT-nya.
 * Alur: Draft LHP & MTL disusun Penyelia SPT → diajukan → disetujui Penanggungjawab SPT (atau dikembalikan dengan catatan).
 */
class Lhp extends Model
{
    use SptApprovalDocument;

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

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tanggal_lhp' => 'date',
            'approved_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /** HTML siap tampil untuk isian rich text. */
    public function rich(string $field): string
    {
        return RichText::render($this->{$field}, null, true);
    }

    /** Baris "Lampiran" pada surat pengantar. */
    public function lampiranLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~\R~', (string) $this->lampiran_surat))));
    }

    /** Sub-judul Uraian Hasil Pemeriksaan (untuk Daftar Isi): heading tingkat pertama pada isian. */
    public function uraianHeadings(): array
    {
        preg_match_all('~<h[23]\b[^>]*>(.*?)</h[23]>~is', (string) $this->uraian_hasil, $matches);

        return array_values(array_filter(array_map(fn ($html) => trim(RichText::text($html)), $matches[1])));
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
     * Lampiran 3 — Matriks Tindak Lanjut: satu baris per temuan (DTS) SPT, dengan rekomendasi, UIC, Direktorat,
     * status, keterangan, dan target waktu dari rekomendasi yang dipantau (atau isi DTS bila rekomendasi belum dibuat).
     */
    public function mtlRows(): Collection
    {
        return Finding::with(['recommendations', 'department', 'directorate'])->where('spt_id', $this->spt_id)->orderBy('id')->get()
            ->map(function (Finding $finding) {
                $recommendations = $finding->recommendations;
                $first = $recommendations->first();

                return [
                    'temuan' => static::lead($finding->kondisi) ?: $finding->title,
                    'rekomendasi' => $recommendations->isNotEmpty() ? $recommendations->pluck('recommendation')->all() : array_filter([$finding->rekomendasi]),
                    'uic' => $first?->pic ?: ($finding->pic ?: ($finding->department?->code ?? '-')),
                    'direktorat' => $finding->directorate?->code ?: ($finding->directorate?->name ?? '-'),
                    'status' => $first?->display_status ?? 'Open',
                    'keterangan' => $first?->closure_note ?: $first?->progress_note,
                    'target' => ($first?->target_date ?? $finding->target_selesai)?->locale('id')->translatedFormat('d M Y'),
                ];
            });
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
        $number = static::whereYear('created_at', $year)->count();
        do {
            $code = sprintf('CITILINK/JKTDAQG/LHP-%03d/%s', ++$number, $year);
        } while (static::where('nomor_lhp', $code)->exists());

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
                    .nl2br(e(lcfirst(trim($f->rekomendasi))), false))),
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
            'uraian_hasil' => $findings->values()->map(function (Finding $f, int $index) use ($p) {
                $part = fn (string $label, ?string $text) => filled($text) ? '<p><strong>'.$label.'</strong></p>'.$p($text) : '';

                return '<h3>'.($index + 1).'. '.e($f->title).'</h3>'
                    .$p($f->kondisi)
                    .$part('Kriteria', $f->kriteria).$part('Sebab', $f->sebab).$part('Akibat', $f->akibat)
                    .$part('Hasil klarifikasi dengan Divisi terkait adalah sebagai berikut:', $f->tanggapan_auditee)
                    .$part('Untuk itu kami merekomendasikan kepada:', $f->rekomendasi);
            })->implode(''),
        ];
    }
}
