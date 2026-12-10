<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Satu sheet export data backend: kop (judul + waktu export), header kolom berwarna, lalu baris data.
 * Header dibekukan dan diberi filter agar mudah diolah di Excel.
 */
class BackendSheet implements FromArray, ShouldAutoSize, WithEvents, WithStyles, WithTitle
{
    private const HEADER_ROW = 4;

    /**
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function __construct(private string $title, private array $headings, private array $rows, private string $meta) {}

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $this->title), 0, 31);
    }

    public function array(): array
    {
        $data = [
            ['PT Citilink Indonesia — '.$this->title],
            [$this->meta],
            [''], // baris pemisah (array kosong akan dilewati, sehingga header bergeser)
            $this->headings,
        ];
        foreach ($this->rows as $row) {
            $data[] = array_map(fn ($value) => is_int($value) || is_float($value) ? $value : (string) ($value ?? ''), $row);
        }
        if ($this->rows === []) {
            $data[] = ['Tidak ada data.'];
        }

        return $data;
    }

    public function styles(Worksheet $sheet): array
    {
        $last = Coordinate::stringFromColumnIndex(max(1, count($this->headings)));
        $sheet->getStyle('A'.self::HEADER_ROW.':'.$last.self::HEADER_ROW)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '005B4F']],
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
        ]);

        return [
            1 => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '005B4F']]],
            2 => ['font' => ['italic' => true, 'color' => ['rgb' => '64748B']]],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = Coordinate::stringFromColumnIndex(max(1, count($this->headings)));
                $sheet->freezePane('A'.(self::HEADER_ROW + 1));
                if ($this->rows !== []) {
                    $sheet->setAutoFilter('A'.self::HEADER_ROW.':'.$last.(self::HEADER_ROW + count($this->rows)));
                }
            },
        ];
    }
}
