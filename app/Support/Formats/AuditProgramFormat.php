<?php

namespace App\Support\Formats;

use App\Models\AuditProcedure;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Audit Program (DA-004AP). */
class AuditProgramFormat extends FormatType
{
    public function label(): string
    {
        return 'Audit Program (DA-004AP)';
    }

    public function group(): string
    {
        return 'audit-program';
    }

    public function fields(): array
    {
        $item = fn (string $loop, string $label, bool $required) => [
            "{$loop}.nomor" => ['label' => 'Nomor Butir', 'short' => 'No', 'group' => "Pengulangan: {$label}", 'sample' => '#'],
            "{$loop}.uraian" => ['label' => 'Uraian Langkah', 'group' => "Pengulangan: {$label}", 'block' => true, 'required' => $required, 'sample' => 'Contoh langkah kerja #.'],
            "{$loop}.pelaksana" => ['label' => 'Pelaksana', 'group' => "Pengulangan: {$label}", 'block' => true, 'sample' => 'Ketua Tim'],
            "{$loop}.waktu" => ['label' => 'Waktu', 'group' => "Pengulangan: {$label}", 'sample' => 'Feb week #'],
            "{$loop}.keterangan" => ['label' => 'Keterangan', 'group' => "Pengulangan: {$label}", 'sample' => 'Keterangan'],
        ];
        $row = fn (string $key, string $label, string $sample) => [
            $key => ['label' => "Isi {$label}", 'group' => $label, 'block' => true, 'required' => true, 'sample' => $sample, 'emptyClass' => 'ap-hint', 'aliases' => [strtolower($label), strtolower($label).' pemeriksaan']],
            "{$key}_pelaksana" => ['label' => "Pelaksana {$label}", 'group' => $label, 'block' => true, 'sample' => 'Penyelia, Ketua Tim'],
            "{$key}_waktu" => ['label' => "Waktu {$label}", 'group' => $label, 'sample' => '2 hari'],
            "{$key}_keterangan" => ['label' => "Keterangan {$label}", 'group' => $label, 'sample' => 'Keterangan'],
        ];

        return [
            'judul_pemeriksaan' => ['label' => 'Judul Pemeriksaan (kapital)', 'group' => 'Identitas', 'sample' => 'JUDUL PEMERIKSAAN', 'aliases' => ['judul pemeriksaan', 'judul audit']],
            'judul' => ['label' => 'Judul Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Judul Pemeriksaan'],
            'ref_spt' => ['label' => 'Nomor SPT (Ref.)', 'group' => 'Identitas', 'sample' => 'CITILINK/JKTDAQG/ST-001/2026', 'aliases' => ['ref', 'no surat tugas', 'nomor surat tugas']],
            'id_audit_program' => ['label' => 'ID Audit Program', 'group' => 'Identitas', 'sample' => 'APR-2026-001'],
            'no_kkp' => ['label' => 'No. KKP', 'group' => 'Identitas', 'sample' => 'KKP-2026-001', 'aliases' => ['no kkp', 'nomor kkp']],
            'obyek' => ['label' => 'Obyek Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Information Technology Group', 'aliases' => ['obyek pemeriksaan', 'objek pemeriksaan']],
            'sasaran' => ['label' => 'Sasaran Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Tata kelola keamanan informasi', 'required' => true, 'aliases' => ['sasaran pemeriksaan']],
            'periode' => ['label' => 'Periode Pemeriksaan', 'group' => 'Identitas', 'sample' => 'Januari s.d. Desember 2025', 'aliases' => ['periode pemeriksaan']],
            'tanggal_pelaksanaan' => ['label' => 'Tanggal Pelaksanaan', 'group' => 'Identitas', 'sample' => '05 Januari 2026 s.d. 30 April 2026', 'aliases' => ['tanggal pelaksanaan']],
            'auditor' => ['label' => 'Auditor Pelaksana', 'group' => 'Identitas', 'sample' => 'Nama Auditor'],
        ] + $row('tujuan', 'Tujuan', 'Contoh tujuan pemeriksaan.') + $row('ruang_lingkup', 'Ruang Lingkup', 'Contoh ruang lingkup pemeriksaan.') + [
            'identifikasi_risiko' => ['label' => 'Identifikasi Risiko', 'group' => 'Langkah Kerja', 'block' => true, 'sample' => 'Contoh identifikasi risiko.', 'aliases' => ['identifikasi risiko']],
            'pelaksana_bawaan' => ['label' => 'Pelaksana bawaan', 'group' => 'Langkah Kerja', 'block' => true, 'sample' => 'Penyelia, Ketua Tim, Anggota Tim'],
        ] + $item('pendahuluan', 'Langkah Kerja Pendahuluan', true) + $item('lanjutan', 'Langkah Kerja Lanjutan', true) + $item('penyelesaian', 'Penyelesaian Pemeriksaan', false) + [
            'ketua_tim' => ['label' => 'Nama Ketua Tim', 'group' => 'Tanda Tangan', 'sample' => 'Nama Ketua Tim', 'empty' => '..............................', 'aliases' => ['ketua tim']],
            'tanggal_disiapkan' => ['label' => 'Tanggal Disiapkan', 'group' => 'Tanda Tangan', 'sample' => '20 Februari 2026', 'empty' => '____________'],
            'penyelia' => ['label' => 'Nama Penyelia', 'group' => 'Tanda Tangan', 'sample' => 'Nama Penyelia', 'empty' => '..............................', 'aliases' => ['penyelia']],
            'tanggal_diperiksa' => ['label' => 'Tanggal Diperiksa', 'group' => 'Tanda Tangan', 'sample' => '22 Februari 2026', 'empty' => '____________'],
            'penanggungjawab' => ['label' => 'Nama Penanggung Jawab', 'group' => 'Tanda Tangan', 'sample' => 'Nama Penanggung Jawab', 'empty' => '..............................', 'aliases' => ['penanggung jawab', 'penanggungjawab']],
            'tanggal_disetujui' => ['label' => 'Tanggal Disetujui', 'group' => 'Tanda Tangan', 'sample' => '24 Februari 2026', 'empty' => '____________'],
        ];
    }

    public function loops(): array
    {
        return [
            'pendahuluan' => ['label' => 'Langkah Kerja Pendahuluan', 'required' => true],
            'lanjutan' => ['label' => 'Langkah Kerja Lanjutan', 'required' => true],
            'penyelesaian' => ['label' => 'Penyelesaian Pemeriksaan'],
        ];
    }

    public function defaults(): array
    {
        return ['paper' => 'A4', 'orientation' => 'landscape', 'margin' => ['top' => 12, 'right' => 22, 'bottom' => 14, 'left' => 24],
            'header_top' => 12, 'footer_bottom' => 6, 'header' => 'first', 'footer' => 'all', 'font' => 'Aptos', 'size' => 11, 'line' => 1.3];
    }

    public function bodyClass(string $part): string
    {
        return 'ap-paper';
    }

    public function rootClass(): string
    {
        return 'ap-doc';
    }

    public function rootAttributes(): array
    {
        return ['data-ap-document' => ''];
    }

    public function paginatedClass(): string
    {
        return 'ap-paginated';
    }

    public function styleView(): string
    {
        return 'audit-program.partials.document-styles';
    }

    public function approvedAt(): CarbonInterface|false|null
    {
        return $this->doc->status === 'Reviewed' ? $this->doc->reviewed_at : false;
    }

    public function previewDocuments(): Collection
    {
        return AuditProcedure::with('engagement.spt')->latest('id')->limit(40)->get()
            ->mapWithKeys(fn (AuditProcedure $item) => [$item->id => $item->procedure_code.' — '.($item->engagement?->spt?->perihal ?: $item->area)]);
    }

    public function bindPreview(int $id): ?static
    {
        $procedure = AuditProcedure::with(['engagement.department', 'engagement.spt.penanggungjawab', 'engagement.spt.penyelia', 'engagement.spt.ketuaTim', 'auditor', 'auditors', 'creator'])->find($id);

        return $procedure ? $this->bind($procedure) : null;
    }

    protected function list(string $loop, array $items): array
    {
        return $loop === 'penyelesaian' ? $this->doc->completionItems() : $this->doc->stepItems($loop);
    }

    public function loopAttributes(string $loop, mixed $item, int $index): array
    {
        return $this->isSample() ? [] : ['data-ap-item' => "{$loop}.{$index}", 'data-ap-row' => $loop];
    }

    protected function resolve(string $key, array $items, ?string $option): Value
    {
        $ap = $this->doc;
        $engagement = $ap->engagement;
        $spt = $engagement?->spt;
        if (preg_match('~^(pendahuluan|lanjutan|penyelesaian)\.(\w+)$~', $key, $m)) {
            $entry = $items[$m[1]] ?? null;
            if (! $entry) {
                return Value::text('');
            }

            return match ($m[2]) {
                'nomor' => Value::text($entry['index'] + 1),
                'uraian' => $m[1] === 'penyelesaian'
                    ? Value::text($entry['item']['text'], [], true)
                    : Value::html($ap->sectionHtml("{$m[1]}.{$entry['index']}"), ['data-section' => "{$m[1]}.{$entry['index']}", 'class' => $ap->sectionClass("{$m[1]}.{$entry['index']}")]),
                'pelaksana' => $this->executors($entry['item']['pelaksana']),
                default => Value::text($entry['item'][$m[2]] ?? ''),
            };
        }
        if (preg_match('~^(tujuan|ruang_lingkup)_(pelaksana|waktu|keterangan)$~', $key, $m)) {
            // I & II tanpa Pelaksana & Waktu (AuditProcedure::ROWS_WITHOUT_EXECUTOR): kolomnya dikosongkan
            return $m[2] === 'keterangan' ? Value::text($ap->row($m[1], 'keterangan')) : Value::text('');
        }
        $section = fn (string $field) => Value::html($ap->sectionHtml($field), ['data-section' => $field, 'class' => $ap->sectionClass($field)]);
        $tag = fn (?string $text, string $field) => Value::text($text, ['data-ap-field' => $field]);

        return match ($key) {
            'judul_pemeriksaan' => Value::text(mb_strtoupper((string) ($engagement?->title ?? '-'))),
            'judul' => Value::text($engagement?->title ?? '-'),
            'ref_spt' => $tag($spt?->nomor_surat ?? '-', 'ref'),
            'id_audit_program' => Value::text($ap->procedure_code),
            'no_kkp' => $tag($ap->working_paper_code, 'kkp'),
            'obyek' => $tag($engagement?->department?->name ?? '-', 'obyek'),
            'sasaran' => $tag($ap->area, 'sasaran'),
            'periode' => $tag($ap->audit_period ?: '-', 'periode'),
            'tanggal_pelaksanaan' => $tag($this->execution(), 'pelaksanaan'),
            'auditor' => Value::text($ap->auditor_names),
            'tujuan' => $section('objective'),
            'ruang_lingkup' => $section('scope'),
            'identifikasi_risiko' => $section('risk_identification'),
            'pelaksana_bawaan' => $this->executors([]),
            'ketua_tim' => Value::text($spt?->ketuaTim?->name ?? $ap->creator?->name),
            'penyelia' => Value::text($spt?->penyelia?->name),
            'penanggungjawab' => Value::text($spt?->penanggungjawab?->name),
            'tanggal_disiapkan' => Value::text($this->date($ap->completed_at ?? $ap->created_at)),
            'tanggal_diperiksa' => Value::text($this->date($ap->penyelia_reviewed_at)),
            'tanggal_disetujui' => Value::text($this->date($ap->reviewed_at)),
            default => Value::text(''),
        };
    }

    private function executors(array $list): Value
    {
        $list = $list ?: AuditProcedure::DEFAULT_EXECUTORS;

        return Value::html(collect($list)->values()->map(fn ($name, $i) => '<div class="ap-name">'.e($name).($i < count($list) - 1 ? ',' : '').'</div>')->implode(''));
    }

    private function execution(): string
    {
        $ap = $this->doc;
        $spt = $ap->engagement?->spt;

        return match (true) {
            (bool) $ap->execution_start => $this->date($ap->execution_start).' s.d. '.($this->date($ap->execution_end) ?? '-'),
            (bool) $spt?->tanggal_mulai => $this->date($spt->tanggal_mulai).' s.d. '.($this->date($spt->tanggal_selesai) ?? '-'),
            (bool) $ap->engagement?->start_date => $this->date($ap->engagement->start_date).' s.d. '.($this->date($ap->engagement->end_date) ?? '-'),
            default => '-',
        };
    }
}
