<?php

namespace App\Support\Formats;

use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use App\Support\RichText;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Kertas Kerja Pemeriksaan (DA-005KKP). */
class KkpFormat extends FormatType
{
    public function label(): string
    {
        return 'Kertas Kerja Pemeriksaan (DA-005KKP)';
    }

    public function group(): string
    {
        return 'kkp';
    }

    public function fields(): array
    {
        $dots = '...................';
        $plan = fn (string $label, array $aliases) => ['label' => $label, 'group' => 'Rencana Pengujian', 'block' => true, 'required' => true, 'sample' => "Contoh isi {$label}.",
            'empty' => $dots, 'emptyTag' => false, 'keepEmpty' => true, 'aliases' => $aliases];
        $analysis = [];
        foreach (WorkingPaper::ANALYSIS_SECTIONS as $field => $label) {
            $analysis["judul_kkp.{$field}"] = ['label' => $label, 'group' => 'Pengulangan: Judul KKP', 'block' => true, 'required' => true, 'sample' => "Contoh isi {$label}.",
                'empty' => str_repeat('.', 60), 'emptyClass' => 'kkp-empty', 'keepEmpty' => true, 'aliases' => [strtolower($label), str_replace('_', ' ', $field)]];
        }

        return [
            'judul_pemeriksaan' => ['label' => 'Judul Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Judul Pemeriksaan', 'empty' => '(JUDUL PEMERIKSAAN)', 'aliases' => ['judul pemeriksaan']],
            'ref_spt' => ['label' => 'Nomor SPT (Ref.)', 'group' => 'Identitas', 'sample' => 'CITILINK/JKTDAQG/ST-001/2026', 'empty' => '(SURAT TUGAS)', 'aliases' => ['ref', 'surat tugas']],
            'obyek' => ['label' => 'Obyek Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Information Technology Group', 'empty' => '(Nama Divisi Auditee)', 'aliases' => ['obyek pemeriksaan', 'objek pemeriksaan']],
            'periode' => ['label' => 'Periode Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Januari s.d. Desember 2025', 'empty' => '.................', 'keepEmpty' => true, 'aliases' => ['periode pemeriksaan']],
            'sasaran' => ['label' => 'Sasaran Pemeriksaan', 'group' => 'Identitas', 'block' => true, 'sample' => 'Tata kelola keamanan informasi', 'empty' => '.................', 'emptyTag' => false, 'keepEmpty' => true, 'aliases' => ['sasaran pemeriksaan']],
            'nomor_kkp' => ['label' => 'Nomor KKP', 'group' => 'Identitas', 'sample' => 'KKP-2026-001', 'required' => true, 'aliases' => ['nomor kkp', 'no kkp']],
            'tanggal' => ['label' => 'Tanggal KKP', 'group' => 'Identitas', 'sample' => '20 Februari 2026', 'aliases' => ['tanggal']],
            'ketua_tim' => ['label' => 'Nama Ketua Tim', 'group' => 'Identitas', 'sample' => 'Nama Ketua Tim', 'aliases' => ['ketua tim']],
            'tujuan' => $plan('Tujuan Pemeriksaan', ['tujuan pemeriksaan']),
            'ruang_lingkup' => $plan('Ruang Lingkup Pemeriksaan', ['ruang lingkup pemeriksaan']),
            'identifikasi_risiko' => $plan('Identifikasi Resiko', ['identifikasi resiko', 'identifikasi risiko']),
            'teknik' => $plan('Teknik Pengumpulan dan Pengujian Data', ['teknik pengumpulan dan pengujian data', 'teknik pengujian']),
            'judul_kkp.nomor' => ['label' => 'Nomor Urut', 'short' => 'No', 'group' => 'Pengulangan: Judul KKP', 'sample' => '#'],
            'judul_kkp.judul' => ['label' => 'Judul KKP', 'group' => 'Pengulangan: Judul KKP', 'sample' => 'Contoh Judul KKP #', 'required' => true, 'aliases' => ['judul kkp']],
            'judul_kkp.disiapkan_oleh' => ['label' => 'Disiapkan oleh', 'group' => 'Pengulangan: Judul KKP', 'sample' => 'Nama Anggota Tim', 'aliases' => ['disiapkan oleh']],
            'judul_kkp.direview_oleh' => ['label' => 'Direview oleh', 'group' => 'Pengulangan: Judul KKP', 'sample' => 'Nama Ketua Tim', 'aliases' => ['direview oleh']],
        ] + $analysis;
    }

    public function loops(): array
    {
        return ['judul_kkp' => ['label' => 'Judul KKP', 'required' => true]];
    }

    public function defaults(): array
    {
        return ['paper' => 'A4', 'orientation' => 'portrait', 'margin' => ['top' => 25.4, 'right' => 25.4, 'bottom' => 25.4, 'left' => 25.4],
            'header_top' => 5.1, 'footer_bottom' => 10, 'header' => 'all', 'footer' => 'all', 'font' => 'Calibri', 'size' => 12, 'line' => 1.17];
    }

    public function bodyClass(string $part): string
    {
        return 'kkp-paper';
    }

    public function rootClass(): string
    {
        return 'kkp-doc';
    }

    public function rootAttributes(): array
    {
        return ['data-kkp-document' => ''];
    }

    public function paginatedClass(): string
    {
        return 'kkp-paginated';
    }

    public function styleView(): string
    {
        return 'working-papers.partials.document-styles';
    }

    public function approvedAt(): CarbonInterface|false|null
    {
        return $this->doc->status === 'Reviewed' ? $this->doc->reviewed_at : false;
    }

    public function previewDocuments(): Collection
    {
        return WorkingPaper::latest('id')->limit(40)->get(['id', 'wp_code', 'title'])->mapWithKeys(fn (WorkingPaper $paper) => [$paper->id => $paper->wp_code.' — '.$paper->title]);
    }

    public function bindPreview(int $id): ?static
    {
        $paper = WorkingPaper::with(['engagement.department', 'engagement.spt', 'sections.preparer', 'attachments', 'reviewer', 'ketuaTim'])->find($id);

        return $paper ? $this->bind($paper) : null;
    }

    protected function list(string $loop, array $items): array
    {
        // KKP tanpa data bagian (sebelum migrasi) memakai kolom KKP sebagai bagian 1
        return ($this->doc->sections->isNotEmpty() ? $this->doc->sections : collect([$this->doc]))->values()->all();
    }

    protected function resolve(string $key, array $items, ?string $option): Value
    {
        $paper = $this->doc;
        $engagement = $paper->engagement;
        if (str_starts_with($key, 'judul_kkp.')) {
            return $this->section(substr($key, 10), $items['judul_kkp'] ?? null);
        }
        $plan = fn (string $field) => Value::html($paper->rich($paper->{$field}), ['data-section' => "paper.{$field}", 'class' => 'kkp-rich']);
        $block = fn (string $field) => Value::html(RichText::hanging(RichText::templateFont($paper->{$field}), fn (string $ref) => $paper->attachments->firstWhere('id', (int) $ref)?->viewerData()),
            ['data-section' => "paper.{$field}", 'class' => 'kkp-rich']);

        return match ($key) {
            'judul_pemeriksaan' => Value::text($engagement?->title),
            'ref_spt' => Value::text($engagement?->spt?->nomor_surat),
            'obyek' => Value::text($engagement?->department?->name),
            'periode' => Value::text($paper->periode_pemeriksaan, ['data-section' => 'paper.periode_pemeriksaan']),
            'sasaran' => $plan('sasaran_pemeriksaan'),
            'tujuan', 'ruang_lingkup', 'identifikasi_risiko' => $block($key),
            'teknik' => $plan('teknik'),
            'nomor_kkp' => Value::text($paper->wp_code),
            'tanggal' => Value::text($this->date($paper->prepared_date)),
            'ketua_tim' => Value::text($paper->ketuaTim?->formatted_name),
            default => Value::text(''),
        };
    }

    private function section(string $field, ?array $entry): Value
    {
        if (! $entry) {
            return Value::text('');
        }
        $section = $entry['item'];
        $key = $section instanceof WorkingPaperSection ? "s{$section->id}.{$field}" : null;
        $reviewer = $this->doc->reviewer ?? $this->doc->ketuaTim;

        return match ($field) {
            'nomor' => Value::text($entry['index'] + 1),
            'judul' => Value::text($section->title, $key ? ['data-section' => "s{$section->id}.title"] : []),
            'disiapkan_oleh' => Value::text($section->preparer?->formatted_name),
            'direview_oleh' => Value::text($reviewer?->formatted_name),
            default => Value::html($this->doc->rich($section->{$field}), array_filter([
                'class' => 'kkp-text kkp-rich',
                'data-section' => $key,
                'data-inline-key' => in_array($key, $this->options['inlineKeys'] ?? [], true) ? $key : null,
            ])),
        };
    }
}
