<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ekspor Excel Audit Reports — satu sheet berisi kop laporan, ringkasan, dan seluruh tabel.
 */
class AuditReportExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /** Baris judul tabel & header kolom (untuk pewarnaan). */
    private array $sectionRows = [];

    private array $headerRows = [];

    private int $maxColumns = 2;

    public function __construct(private array $report, private array $meta) {}

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $this->report['title']), 0, 31);
    }

    public function array(): array
    {
        $rows = [
            ['PT Citilink Indonesia — Satuan Pengawasan Intern'],
            [$this->report['title']],
            ['Tahun: '.$this->meta['year'].'   ·   Group Divisi: '.$this->meta['department']],
            ['Dibuat: '.$this->meta['generated_at'].' oleh '.$this->meta['generated_by']],
            [],
            ['RINGKASAN'],
        ];
        $this->sectionRows[] = count($rows);

        foreach ($this->report['summary'] as [$label, $value]) {
            $rows[] = [$label, (string) $value];
        }

        foreach ($this->report['sections'] as $section) {
            $rows[] = [];
            $rows[] = [mb_strtoupper($section['title'])];
            $this->sectionRows[] = count($rows);
            $rows[] = $section['columns'];
            $this->headerRows[] = count($rows);
            $this->maxColumns = max($this->maxColumns, count($section['columns']));

            if ($section['rows'] === []) {
                $rows[] = ['Tidak ada data untuk filter ini.'];
            }
            foreach ($section['rows'] as $row) {
                $rows[] = array_map(fn ($value) => is_numeric($value) ? $value : (string) $value, $row);
            }
        }

        if (! empty($this->report['note'])) {
            $rows[] = [];
            $rows[] = ['Catatan: '.$this->report['note']];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = Coordinate::stringFromColumnIndex($this->maxColumns);
        $styles = [
            1 => ['font' => ['italic' => true, 'color' => ['rgb' => '00594F']]],
            2 => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '00594F']]],
        ];

        foreach ($this->sectionRows as $row) {
            $styles[$row] = ['font' => ['bold' => true, 'color' => ['rgb' => '00594F']]];
        }
        foreach ($this->headerRows as $row) {
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '00594F']],
            ]);
        }

        return $styles;
    }
}
