<?php

namespace App\Support\Formats;

use App\Models\AuditEngagement;
use App\Models\Finding;
use App\Support\RichText;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Daftar Temuan Sementara (DTS). Dokumen terikat = daftar temuan; opsi: engagement, findingNumbers, actions, emptyMessage. */
class DtsFormat extends FormatType
{
    private const DOTS = '…………………………………………';

    public function label(): string
    {
        return 'Daftar Temuan Sementara (DTS)';
    }

    public function group(): string
    {
        return 'dts';
    }

    public function fields(): array
    {
        $info = fn (string $label, string $sample, array $aliases = []) => ['label' => $label, 'group' => 'Informasi Penugasan', 'sample' => $sample, 'empty' => self::DOTS, 'aliases' => $aliases];
        $item = fn (string $label, string $sample, array $aliases = [], bool $block = false, bool $required = false) => ['label' => $label, 'group' => 'Pengulangan: Temuan', 'sample' => $sample,
            'empty' => self::DOTS, 'emptyClass' => 'dtsr-muted', 'keepEmpty' => true, 'block' => $block, 'required' => $required, 'aliases' => $aliases];

        return [
            'judul_pemeriksaan' => ['label' => 'Judul Pemeriksaan', 'group' => 'Informasi Penugasan', 'sample' => 'Judul Pemeriksaan', 'empty' => '(Judul Pemeriksaan)', 'aliases' => ['judul pemeriksaan']],
            'ref_spt' => ['label' => 'Nomor SPT (Ref.)', 'group' => 'Informasi Penugasan', 'sample' => 'CITILINK/JKTDZQG/ST-001/2026', 'empty' => '(Nomor Surat Tugas)', 'aliases' => ['ref', 'no surat tugas', 'nomor surat tugas']],
            'nomor_dts' => $info('No. Dokumen DTS', 'DTS-2026-001', ['no dokumen dts', 'nomor dts']),
            'auditee' => $info('Unit / Divisi Auditee', 'Information Technology Group', ['unit divisi auditee']),
            'periode' => $info('Periode Audit', '05 Januari 2026 s.d. 30 April 2026', ['periode audit']),
            'ketua_tim' => $info('Ketua Tim Audit', 'Nama Ketua Tim', ['ketua tim audit', 'ketua tim']),
            'anggota_tim' => $info('Anggota Tim Audit', 'Nama Anggota Tim', ['anggota tim audit', 'anggota tim']),
            'penyelia' => $info('Penyelia', 'Nama Penyelia', ['penyelia']),
            'pesan_kosong' => ['label' => 'Pesan bila belum ada temuan', 'group' => 'Informasi Penugasan', 'sample' => 'Belum ada temuan pada DTS ini.'],
            'tanggal_ketua' => $info('Tanggal validasi Ketua Tim', '20 Februari 2026'),
            'tanggal_penyelia' => $info('Tanggal persetujuan Penyelia', '22 Februari 2026'),
            'temuan.nomor' => $item('Nomor Temuan', '#') + ['short' => 'No'],
            'temuan.kode' => $item('Kode Temuan', 'DTS-2026-001-0#', ['kode temuan']),
            'temuan.status' => ['label' => 'Status & tombol persetujuan', 'group' => 'Pengulangan: Temuan', 'sample' => '', 'raw' => true, 'required' => true],
            'temuan.judul' => $item('Judul Temuan', 'Contoh judul temuan #', ['judul temuan'], required: true),
            'temuan.klasifikasi' => $item('Klasifikasi Temuan', 'Process', ['klasifikasi temuan']),
            'temuan.risk' => $item('Risk Rating', 'Medium', ['risk rating']),
            'temuan.exposure' => $item('Potensi Exposure (Rp)', 'Rp 100.000.000', ['potensi exposure rp', 'potensi exposure']),
            'temuan.pic' => $item('Unit / PIC Penanggung Jawab', 'Information Technology Group Head', ['unit pic penanggung jawab auditi', 'unit pic penanggung jawab']),
            'temuan.kondisi' => $item('Kondisi', 'Contoh kondisi temuan.', ['kondisi'], true, true),
            'temuan.kriteria' => $item('Kriteria', 'Contoh kriteria.', ['kriteria sebutkan referensi sop kebijakan peraturan', 'kriteria'], true, true),
            'temuan.sebab' => $item('Sebab', 'Contoh sebab.', ['sebab'], true, true),
            'temuan.akibat' => $item('Akibat', 'Contoh akibat.', ['akibat'], true, true),
            'temuan.rekomendasi' => $item('Rekomendasi', 'Contoh rekomendasi.', ['rekomendasi'], true, true),
            'temuan.tanggapan_auditee' => $item('Tanggapan Auditee', 'Contoh tanggapan auditee.', ['tanggapan auditee substantif saat exit meeting', 'tanggapan auditee'], true),
            'temuan.rencana_tindak_lanjut' => $item('Rencana Tindak Lanjut', 'Contoh rencana tindak lanjut.', ['rencana tindak lanjut kesepakatan exit meeting', 'rencana tindak lanjut'], true),
            'temuan.kesimpulan_temuan' => $item('Kesimpulan: Temuan', 'Contoh kesimpulan temuan.', ['temuan'], true, true),
            'temuan.kesimpulan_rekomendasi' => $item('Kesimpulan: Rekomendasi', 'Contoh kesimpulan rekomendasi.', [], true, true),
        ];
    }

    public function loops(): array
    {
        return ['temuan' => ['label' => 'Temuan', 'required' => true]];
    }

    public function defaults(): array
    {
        return ['paper' => 'A4', 'orientation' => 'landscape', 'margin' => ['top' => 12, 'right' => 10, 'bottom' => 14, 'left' => 10],
            'header_top' => 12, 'footer_bottom' => 5, 'header' => 'first', 'footer' => 'all', 'font' => 'Arial', 'size' => 9.5, 'line' => 1.35];
    }

    public function bodyClass(string $part): string
    {
        return 'dtsr';
    }

    public function rootClass(): string
    {
        return 'dtsr-doc';
    }

    public function rootAttributes(): array
    {
        return ['data-dts-document' => ''];
    }

    public function paginatedClass(): string
    {
        return 'dts-paginated';
    }

    public function styleView(): string
    {
        return 'findings.partials.dts-document-styles';
    }

    /** DTS disetujui bila seluruh temuannya sudah diputus Penyelia (disetujui / ditolak): waktu keputusan terakhir. */
    public function approvedAt(): CarbonInterface|false|null
    {
        $engagement = $this->options['engagement'] ?? null;
        $all = $engagement ? Finding::where('audit_engagement_id', $engagement->id)->get(['id', 'dts_stage', 'penyelia_approved_at', 'penyelia_rejected_at']) : collect($this->doc);
        $decided = $all->map(fn (Finding $finding) => $finding->penyelia_approved_at ?? ($finding->isRejected() ? $finding->penyelia_rejected_at : null));

        return $all->isNotEmpty() && $decided->every(fn ($at) => $at !== null) ? $decided->sort()->last() : false;
    }

    public function previewDocuments(): Collection
    {
        return AuditEngagement::whereIn('id', Finding::whereNotNull('audit_engagement_id')->select('audit_engagement_id'))->latest('id')->limit(40)->get()
            ->mapWithKeys(fn (AuditEngagement $engagement) => [$engagement->id => Finding::documentNumber($engagement).' — '.$engagement->title]);
    }

    public function bindPreview(int $id): ?static
    {
        $engagement = AuditEngagement::with(['department', 'lead', 'spt.ketuaTim', 'spt.penyelia', 'spt.anggotaTim'])->find($id);

        return $engagement ? $this->bind(Finding::with(['department', 'section'])->where('audit_engagement_id', $id)->orderBy('nomor_dts')->orderBy('id')->get(), ['engagement' => $engagement]) : null;
    }

    protected function list(string $loop, array $items): array
    {
        return collect($this->doc)->values()->all();
    }

    public function loopAttributes(string $loop, mixed $item, int $index): array
    {
        if ($this->isSample()) {
            return [];
        }
        $approved = $item->isKkpApproved();

        // Disorot kuning di layar (tidak ikut tercetak): KKP atas temuan ini belum disetujui Ketua Tim
        return ['data-dts-finding' => (string) $this->number($item, $index), 'data-kkp-approved' => $approved ? '1' : '0', 'class' => $approved ? '' : 'dtsr-hl'];
    }

    protected function resolve(string $key, array $items, ?string $option): Value
    {
        $engagement = $this->options['engagement'] ?? null;
        $spt = $engagement?->spt;
        $findings = collect($this->doc);
        if (str_starts_with($key, 'temuan.')) {
            return $this->finding(substr($key, 7), $items['temuan'] ?? null);
        }
        $start = $spt?->tanggal_mulai ?? $engagement?->start_date;
        $end = $spt?->tanggal_selesai ?? $engagement?->end_date;
        // Tanggal tanda tangan: terisi bila seluruh temuan sudah divalidasi Ketua Tim / disetujui Penyelia
        $signedAt = fn (string $column) => $findings->isNotEmpty() && $findings->every(fn ($f) => $f->{$column}) ? $this->date($findings->max($column)) : null;

        return match ($key) {
            'judul_pemeriksaan' => Value::text($engagement?->title),
            'ref_spt' => Value::text($spt?->nomor_surat),
            'nomor_dts' => Value::text(Finding::documentNumber($engagement)),
            'auditee' => Value::text($engagement?->department?->name ?? $findings->first()?->department?->name),
            'periode' => Value::text($start ? $this->date($start).' s.d. '.($this->date($end) ?? '-') : null),
            'ketua_tim' => Value::text(($spt?->ketuaTim ?? $engagement?->lead)?->name),
            'anggota_tim' => Value::text($spt?->anggotaTim->pluck('name')->implode(', ')),
            'penyelia' => Value::text($spt?->penyelia?->name),
            'pesan_kosong' => Value::text($this->options['emptyMessage'] ?? 'Belum ada temuan pada DTS ini.'),
            'tanggal_ketua' => Value::text($signedAt('ketua_validated_at')),
            'tanggal_penyelia' => Value::text($signedAt('penyelia_approved_at')),
            default => Value::text(''),
        };
    }

    private function finding(string $field, ?array $entry): Value
    {
        if (! $entry) {
            return Value::text('');
        }
        $item = $entry['item'];
        $value = fn (?string $text, string $name) => Value::text($text, ['data-dts-field' => $name]);

        return match ($field) {
            'nomor' => Value::text($this->number($item, $entry['index'])),
            'kode' => Value::text($item->nomor_dts),
            'status' => Value::raw(view('findings.partials.dts-status', ['item' => $item, 'actions' => $this->options['actions'] ?? false, 'viewer' => auth()->user()])->render(), false),
            'judul' => $value($item->title, 'title'),
            'klasifikasi' => $value($item->classification, 'classification'),
            'risk' => $value($item->risk_level, 'risk'),
            'exposure' => $value($item->exposure_label, 'exposure'),
            'pic' => $value($item->pic, 'pic'),
            // Isian editor (HTML: tabel, gambar/chart) tampil apa adanya; teks polos lama tetap dengan baris barunya
            default => in_array($field, Finding::RICH_FIELDS, true) && RichText::isHtml($item->{$field})
                ? Value::html($item->documentHtml($field)->toHtml(), ['data-dts-field' => $field])
                : Value::text($item->{$field}, ['data-dts-field' => $field, 'class' => 'fmt-pre'], true),
        };
    }

    private function number(Finding $item, int $index): int
    {
        return $this->options['findingNumbers'][$item->id] ?? $index + 1;
    }
}
