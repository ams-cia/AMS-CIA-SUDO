<?php

namespace App\Support\Formats;

use App\Models\Lhp;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Laporan Hasil Pemeriksaan (LHP) beserta Matriks Tindak Lanjut. Opsi: mtlRows, inlineEdit. */
class LaporanFormat extends FormatType
{
    public function label(): string
    {
        return 'Laporan Hasil Pemeriksaan (LHP)';
    }

    public function group(): string
    {
        return 'laporan';
    }

    public function parts(): array
    {
        return ['sampul' => 'Sampul', 'daftar_isi' => 'Daftar Isi', 'surat' => 'Surat Pengantar', 'hasil' => 'Hasil Pemeriksaan', 'mtl' => 'Matriks Tindak Lanjut'];
    }

    public function fields(): array
    {
        $rich = fn (string $label, string $group, bool $required = true, string $empty = 'Belum diisi.') => ['label' => $label, 'group' => $group, 'block' => true, 'required' => $required,
            'sample' => "Contoh isi {$label}.", 'empty' => $empty, 'emptyClass' => 'lhp-empty', 'keepEmpty' => true, 'aliases' => [mb_strtolower($label)]];
        $pendahuluan = [];
        foreach (Lhp::PENDAHULUAN as $field) {
            $pendahuluan[$field] = $rich(Lhp::RICH_FIELDS[$field], 'Pendahuluan');
        }
        $mtl = fn (string $label, string $sample, bool $required = false, bool $block = false) => ['label' => $label, 'group' => 'Pengulangan: Matriks Tindak Lanjut', 'sample' => $sample, 'required' => $required, 'block' => $block];

        return [
            'judul_laporan' => ['label' => 'Judul Laporan', 'group' => 'Identitas Laporan', 'sample' => 'Judul Laporan', 'aliases' => ['perihal', 'judul laporan']],
            'judul_kapital' => ['label' => 'Judul Laporan (kapital)', 'group' => 'Identitas Laporan', 'sample' => 'JUDUL LAPORAN'],
            'nomor_laporan' => ['label' => 'Nomor Laporan', 'group' => 'Identitas Laporan', 'sample' => 'CITILINK/JKTDAQG/LHP-001/2026', 'required' => true, 'aliases' => ['nomor', 'nomor laporan']],
            'tanggal' => ['label' => 'Tanggal Laporan', 'group' => 'Identitas Laporan', 'sample' => '20 Februari 2026', 'aliases' => ['tanggal']],
            'tanggal_kapital' => ['label' => 'Tanggal Laporan (kapital)', 'group' => 'Identitas Laporan', 'sample' => '20 FEBRUARI 2026'],
            'kepada' => ['label' => 'Kepada Yth', 'group' => 'Identitas Laporan', 'sample' => 'Direktur Utama', 'empty' => '-', 'aliases' => ['kepada yth', 'kepada']],
            'tembusan' => ['label' => 'Tembusan', 'group' => 'Identitas Laporan', 'sample' => 'Direktur Keuangan', 'empty' => '-', 'aliases' => ['tembusan']],
            'dari' => ['label' => 'Dari', 'group' => 'Identitas Laporan', 'sample' => 'Internal Audit', 'empty' => '-', 'aliases' => ['dari']],
            'lampiran' => ['label' => 'Lampiran', 'group' => 'Identitas Laporan', 'sample' => 'Surat Tugas', 'block' => true, 'empty' => '-', 'emptyTag' => false, 'aliases' => ['lampiran']],
            'ref_spt' => ['label' => 'Nomor SPT (Ref.)', 'group' => 'Identitas Laporan', 'sample' => 'CITILINK/JKTDZQG/ST-001/2026', 'empty' => '-', 'aliases' => ['ref']],
            'pembuka' => $rich('Paragraf Pembuka', 'Isi Laporan', true, ''),
            'kesimpulan' => $rich('Kesimpulan', 'Isi Laporan', true, 'Kesimpulan belum diisi.'),
            'rekomendasi' => $rich('Rekomendasi', 'Isi Laporan', true, ''),
            'penutup' => $rich('Penutup', 'Isi Laporan', false, 'Penutup belum diisi.'),
            'jabatan_penanda_tangan' => ['label' => 'Jabatan Penanda Tangan', 'group' => 'Tanda Tangan', 'sample' => 'Kepala Internal Audit', 'empty' => 'Internal Audit'],
            'nama_penanda_tangan' => ['label' => 'Nama Penanda Tangan', 'group' => 'Tanda Tangan', 'sample' => 'Nama Penanda Tangan', 'empty' => '........................................'],
        ] + $pendahuluan + [
            'pengantar_uraian' => $rich('Pengantar Uraian', 'Uraian Hasil Pemeriksaan', false, 'Pengantar uraian (opsional).'),
            'uraian.nomor' => ['label' => 'Nomor Temuan', 'short' => 'No', 'group' => 'Pengulangan: Uraian Temuan', 'sample' => '#'],
            'uraian.judul' => ['label' => 'Judul Temuan', 'group' => 'Pengulangan: Uraian Temuan', 'sample' => 'Contoh judul temuan #', 'required' => true],
            'uraian.isi' => ['label' => 'Uraian Temuan', 'group' => 'Pengulangan: Uraian Temuan', 'sample' => 'Contoh uraian temuan #.', 'block' => true, 'required' => true, 'empty' => 'Uraian temuan ini belum diisi.', 'emptyClass' => 'lhp-empty', 'keepEmpty' => true],
            'isi_uraian.judul' => ['label' => 'Judul pada Daftar Isi', 'group' => 'Pengulangan: Daftar Isi Uraian', 'sample' => '#.   Contoh judul temuan'],
            'lampiran_spt' => ['label' => 'Lampiran Surat Tugas (SPT)', 'group' => 'Lampiran', 'block' => true, 'required' => true, 'raw' => true, 'sample' => 'Surat Tugas bertanda tangan ditampilkan di sini.'],
            'lampiran_surat_kuasa' => ['label' => 'Lampiran Surat Kuasa', 'group' => 'Lampiran', 'block' => true, 'raw' => true, 'sample' => 'Surat Kuasa ditampilkan di sini.'],
            'nomor_lampiran_mtl' => ['label' => 'Nomor Lampiran MTL', 'short' => 'No', 'group' => 'Lampiran', 'sample' => '3'],
            'mtl.nomor' => $mtl('No', '#'),
            'mtl.judul' => $mtl('Judul Temuan', 'Contoh judul temuan #', true),
            'mtl.temuan' => $mtl('Temuan', 'Contoh temuan.', true, true),
            'mtl.rekomendasi' => $mtl('Rekomendasi', 'Contoh rekomendasi.', true, true),
            'mtl.uic' => $mtl('UIC', 'JKTIT'),
            'mtl.direktorat' => $mtl('Direktorat', 'Direktorat Niaga'),
            'mtl.status' => $mtl('Status Tindak Lanjut', 'Open'),
            'mtl.keterangan' => $mtl('Keterangan', '-', false, true),
            'mtl.target' => $mtl('Target Waktu', '30 April 2026'),
        ];
    }

    public function loops(): array
    {
        return [
            'uraian' => ['label' => 'Uraian Temuan', 'required' => true],
            'isi_uraian' => ['label' => 'Daftar Isi Uraian'],
            'mtl' => ['label' => 'Matriks Tindak Lanjut', 'required' => true],
        ];
    }

    public function defaults(): array
    {
        return ['paper' => 'A4', 'orientation' => 'portrait', 'margin' => ['top' => 34, 'right' => 25, 'bottom' => 18, 'left' => 30],
            'header_top' => 0, 'footer_bottom' => 7, 'header' => 'all', 'footer' => 'all', 'font' => 'Calibri', 'size' => 11, 'line' => 1.35,
            // "Halaman x dari y" di kanan bawah, sama dengan dokumen bawaan (resources/js/doc-paginate.js):
            // sampul tanpa nomor, Daftar Isi = halaman 1 (nomor di Daftar Isi mengikuti nomor ini)
            'parts' => [
                'sampul' => ['footer' => 'none'],
                'daftar_isi' => ['restart' => true],
                'mtl' => ['orientation' => 'landscape', 'margin' => ['right' => 18, 'left' => 18]],
            ]];
    }

    public function bodyClass(string $part): string
    {
        return $part === 'mtl' ? 'lhp-fmt lhp-mtl' : 'lhp-fmt';
    }

    public function rootClass(): string
    {
        return 'lhp-doc';
    }

    public function rootAttributes(): array
    {
        return ['data-lhp-document' => ''];
    }

    public function paginatedClass(): string
    {
        return 'lhp-paginated';
    }

    public function styleView(): string
    {
        return 'lhp.document-styles';
    }

    public function partAttributes(string $part): array
    {
        return ['data-lhp-page' => ['sampul' => 'cover', 'daftar_isi' => 'toc', 'surat' => 'letter', 'hasil' => 'result', 'mtl' => 'mtl'][$part] ?? $part];
    }

    public function approvedAt(): CarbonInterface|false|null
    {
        return in_array($this->doc->status, ['APPROVED', 'FINAL'], true) ? $this->doc->approved_at : false;
    }

    public function previewDocuments(): Collection
    {
        return Lhp::latest('id')->limit(40)->get(['id', 'nomor_lhp', 'judul_lhp'])->mapWithKeys(fn (Lhp $lhp) => [$lhp->id => ($lhp->nomor_lhp ?: 'Draft').' — '.$lhp->judul_lhp]);
    }

    public function bindPreview(int $id): ?static
    {
        $lhp = Lhp::with(['spt.department', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim'])->find($id);

        return $lhp ? $this->bind($lhp, ['mtlRows' => $lhp->mtlRows()]) : null;
    }

    protected function list(string $loop, array $items): array
    {
        return match ($loop) {
            'uraian' => $this->doc->uraianFindings()->values()->all(),
            'isi_uraian' => $this->doc->uraianHeadings(),
            'mtl' => collect($this->options['mtlRows'] ?? [])->values()->all(),
            default => [],
        };
    }

    public function loopAttributes(string $loop, mixed $item, int $index): array
    {
        if ($this->isSample()) {
            return [];
        }

        return match ($loop) {
            'uraian' => ['data-lhp-uraian-finding' => (string) $item->id],
            'mtl' => ['data-lhp-mtl-row' => (string) ($index + 1)],
            default => [],
        };
    }

    protected function resolve(string $key, array $items, ?string $option): Value
    {
        $lhp = $this->doc;
        $spt = $lhp->spt;
        if (str_starts_with($key, 'mtl.')) {
            return $this->mtl(substr($key, 4), $items['mtl'] ?? null);
        }
        $rich = fn (string $field) => Value::html($lhp->rich($field), ['data-lhp-field' => $field, 'class' => 'lhp-rich']);

        return match (true) {
            $key === 'judul_laporan' => Value::text($lhp->judul_lhp),
            $key === 'judul_kapital' => Value::text(mb_strtoupper((string) $lhp->judul_lhp)),
            $key === 'nomor_laporan' => Value::text($lhp->nomor_lhp),
            $key === 'tanggal' => Value::text($this->date($lhp->tanggal_lhp)),
            $key === 'tanggal_kapital' => Value::text(mb_strtoupper((string) $this->date($lhp->tanggal_lhp))),
            in_array($key, ['kepada', 'tembusan', 'dari'], true) => Value::text($lhp->{$key}),
            $key === 'lampiran' => $this->lampiran(),
            $key === 'ref_spt' => Value::text($spt?->nomor_surat),
            $key === 'penutup' => $this->optional(new Value($lhp->penutup ? '<p>'.nl2br(e($lhp->penutup), false).'</p>' : '', ['data-lhp-field' => 'penutup', 'data-lhp-plain' => '', 'class' => 'lhp-rich'], true, ! $lhp->penutup)),
            $key === 'pengantar_uraian' => $this->optional($rich('uraian_hasil')),
            in_array($key, ['pembuka', 'kesimpulan', 'rekomendasi', ...Lhp::PENDAHULUAN], true) => $rich($key),
            $key === 'jabatan_penanda_tangan' => Value::text($lhp->signer_title ?: $lhp->dari),
            $key === 'nama_penanda_tangan' => Value::text($lhp->signer_name ?: $spt?->penanggungjawab?->name),
            $key === 'uraian.nomor' => Value::text(($items['uraian']['index'] ?? 0) + 1),
            $key === 'uraian.judul' => Value::text($items['uraian']['item']->title ?? ''),
            $key === 'uraian.isi' => $this->narrative($items['uraian']['item'] ?? null),
            $key === 'isi_uraian.judul' => $this->heading($items['isi_uraian'] ?? null),
            $key === 'lampiran_spt' => Value::raw(view('lhp.partials.lampiran-spt', ['spt' => $spt])->render()),
            $key === 'lampiran_surat_kuasa' => Value::raw($lhp->surat_kuasa_path ? view('lhp.partials.lampiran-surat-kuasa', ['lhp' => $lhp])->render() : ''),
            $key === 'nomor_lampiran_mtl' => Value::text($lhp->surat_kuasa_path ? 3 : 2),
            default => Value::text(''),
        };
    }

    /** Isian opsional: bila "Edit di Review" tersedia tetap tampil (dapat diisi), selain itu hanya bila terisi. */
    private function optional(Value $value): Value
    {
        // Kosong tanpa teks pengganti
        return $value->blank && ! ($this->options['inlineEdit'] ?? false) ? new Value('', [], true, true, true) : $value;
    }

    private function lampiran(): Value
    {
        $lines = $this->doc->lampiranLines();

        return Value::html(collect($lines)->map(fn ($line, $i) => '<div>'.(count($lines) > 1 ? ($i + 1).'.   ' : '').e($line).'</div>')->implode(''));
    }

    private function narrative(mixed $finding): Value
    {
        if (! $finding) {
            return Value::text('');
        }
        $texts = $this->options['narratives'] ??= $this->doc->narrativeTexts();

        return Value::html(Lhp::renderNarrative($texts[$finding->id] ?? null), ['data-lhp-narrative' => (string) $finding->id, 'class' => 'lhp-rich']);
    }

    private function heading(?array $entry): Value
    {
        $text = (string) ($entry['item'] ?? '');

        return Value::text(preg_match('~^\s*(\d+|[a-z])[.)]~i', $text) ? $text : (($entry['index'] ?? 0) + 1).'.   '.$text);
    }

    private function mtl(string $field, ?array $entry): Value
    {
        if (! $entry) {
            return Value::text('');
        }
        $row = $entry['item'];
        $lines = fn (?string $text) => nl2br(e((string) $text), false);

        return match ($field) {
            'nomor' => Value::text($entry['index'] + 1),
            'temuan' => Value::html(filled($row['temuan']) && trim($row['temuan']) !== trim($row['judul']) ? $lines($row['temuan']) : ''),
            'rekomendasi' => Value::html(count($row['rekomendasi']) > 1
                ? '<ol>'.collect($row['rekomendasi'])->map(fn ($text) => '<li>'.$lines($text).'</li>')->implode('').'</ol>'
                : $lines($row['rekomendasi'][0] ?? '')),
            'keterangan' => Value::html(filled($row['keterangan']) ? $lines($row['keterangan']) : '-'),
            'target' => Value::text($row['target'] ?: '-'),
            default => Value::text($row[$field] ?? ''),
        };
    }
}
