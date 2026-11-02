<?php

namespace App\Support\Risk;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pembuat file Excel modul Risk Assessment: template import dan ekspor daftar risiko.
 */
class RiskSpreadsheet
{
    private const BRAND = '005B4F';

    /** Baris data yang diberi dropdown/validasi pada template. */
    private const TEMPLATE_ROWS = 1000;

    /* ------------------------------------------------------------------ Template import */

    public static function template(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $columns = RiskSheet::columns();
        $divisions = Department::query()->active()->ordered()->get(['name', 'code']);

        $data = $spreadsheet->getActiveSheet()->setTitle(RiskSheet::DATA_SHEET);
        static::writeHeader($data, array_map(fn ($column) => RiskSheet::headerLabel($column), array_values($columns)), array_column($columns, 'width'));
        static::addValidations($data, array_keys($columns), $divisions->count());

        static::guideSheet($spreadsheet->createSheet()->setTitle(RiskSheet::GUIDE_SHEET), $columns);

        $example = $spreadsheet->createSheet()->setTitle(RiskSheet::EXAMPLE_SHEET);
        static::writeHeader($example, array_map(fn ($column) => RiskSheet::headerLabel($column), array_values($columns)), array_column($columns, 'width'));
        $example->fromArray([array_column($columns, 'example')], null, 'A2', true);
        $example->setCellValue('A4', 'Sheet ini hanya contoh dan tidak ikut diimpor. Isi data pada sheet "'.RiskSheet::DATA_SHEET.'".');
        $example->getStyle('A4')->getFont()->setItalic(true);

        $list = $spreadsheet->createSheet()->setTitle(RiskSheet::DIVISION_SHEET);
        static::writeHeader($list, ['Nama Group Divisi', 'Kode'], [44, 14]);
        static::writeRows($list, $divisions->map(fn (Department $department) => [$department->name, $department->code])->all());

        $spreadsheet->setActiveSheetIndex(0);
        $data->setSelectedCell('A2');

        return $spreadsheet;
    }

    /**
     * @param  array<int, string>  $fields
     */
    private static function addValidations(Worksheet $sheet, array $fields, int $divisionCount): void
    {
        $last = self::TEMPLATE_ROWS + 1;
        $range = fn (string $field) => ($letter = Coordinate::stringFromColumnIndex(array_search($field, $fields, true) + 1))."2:{$letter}{$last}";

        $list = function (string $field, string $formula, string $message) use ($sheet, $range) {
            $sheet->setDataValidation($range($field), (new DataValidation)
                ->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)
                ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                ->setErrorTitle('Nilai tidak valid')->setError($message)->setFormula1($formula));
        };
        $whole = function (string $field, int $min, int $max, string $message) use ($sheet, $range) {
            $sheet->setDataValidation($range($field), (new DataValidation)
                ->setType(DataValidation::TYPE_WHOLE)->setOperator(DataValidation::OPERATOR_BETWEEN)
                ->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)->setShowErrorMessage(true)
                ->setErrorTitle('Nilai tidak valid')->setError($message)->setFormula1((string) $min)->setFormula2((string) $max));
        };

        if ($divisionCount > 0) {
            $list('division', "'".RiskSheet::DIVISION_SHEET."'!\$A\$2:\$A\$".($divisionCount + 1), 'Pilih Group Divisi dari daftar (sheet "'.RiskSheet::DIVISION_SHEET.'").');
        }
        $list('category', '"'.implode(',', RiskAssessment::CATEGORIES).'"', 'Pilih jenis risiko dari daftar.');
        $list('status', '"'.implode(',', RiskAssessment::STATUSES).'"', 'Pilih status dari daftar.');
        $whole('year', 2000, 2100, 'Tahun diisi 4 angka.');
        $whole('likelihood', 1, 5, 'Likelihood harus 1–5.');
        $whole('impact', 1, 5, 'Impact harus 1–5.');

        // Target sebagai teks agar Excel tidak mengubah DD-MM-YYYY menjadi format lain
        $sheet->getStyle($range('target_date'))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    }

    /**
     * @param  array<string, array{header: string, required: bool, width: int, rule: string, example: string}>  $columns
     */
    private static function guideSheet(Worksheet $sheet, array $columns): void
    {
        $rows = [
            ['PETUNJUK PENGISIAN TEMPLATE RISK ASSESSMENT'],
            [],
            ['1. Isi data pada sheet "'.RiskSheet::DATA_SHEET.'" mulai baris 2. Satu baris untuk satu risiko.'],
            ['2. Jangan mengubah, menambah, menghapus, atau memindahkan header pada baris 1.'],
            ['3. Kolom bertanda * wajib diisi.'],
            ['4. Risk Score dan Risk Level tidak perlu diisi. Sistem menghitungnya dari Likelihood × Impact.'],
            ['5. Bila ada satu saja baris yang salah, seluruh file ditolak. Perbaiki baris yang ditunjukkan sistem, lalu unggah ulang.'],
            ['6. Dua risiko dianggap duplikat bila Tahun, Group Divisi, Aktivitas/Proses, dan Risiko sama.'],
            [],
            ['Kolom', 'Wajib', 'Ketentuan', 'Contoh'],
        ];
        $columnHeader = count($rows);

        foreach ($columns as $column) {
            $rows[] = [$column['header'], $column['required'] ? 'Ya' : 'Tidak', $column['rule'], $column['example']];
        }

        $rows[] = [];
        $rows[] = ['Skala Likelihood', 'Nilai', 'Keterangan'];
        $scaleHeaders = [count($rows)];
        foreach (RiskAssessment::LIKELIHOOD as $value => $meta) {
            $rows[] = [$meta['label'], $value, $meta['description']];
        }

        $rows[] = [];
        $rows[] = ['Skala Impact', 'Nilai', 'Keterangan'];
        $scaleHeaders[] = count($rows);
        foreach (RiskAssessment::IMPACT as $value => $meta) {
            $rows[] = [$meta['label'], $value, $meta['description']];
        }

        $rows[] = [];
        $rows[] = ['Risk Level', 'Skor', 'Keterangan'];
        $scaleHeaders[] = count($rows);
        foreach (RiskLevel::ordered()->reverse() as $level) {
            $rows[] = [$level->name, "{$level->min_score}–{$level->max_score}", 'Ditentukan otomatis oleh sistem.'];
        }

        $sheet->fromArray($rows, null, 'A1', true);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::BRAND);

        foreach ([$columnHeader, ...$scaleHeaders] as $row) {
            static::styleHeader($sheet, "A{$row}:D{$row}");
        }
        foreach (['A' => 24, 'B' => 10, 'C' => 90, 'D' => 40] as $letter => $width) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $sheet->getStyle('C1:C'.count($rows))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
    }

    /* ------------------------------------------------------------------ Ekspor */

    /**
     * @param  Collection<int, RiskAssessment>  $risks
     */
    public static function export(Collection $risks): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Risk Assessment');

        $headers = ['No', 'Risk ID', 'Tahun', 'Group Divisi', 'Unit/Departemen', 'Risk Owner', 'Aktivitas/Proses', 'Jenis Risiko', 'Risiko',
            'Penyebab', 'Dampak', 'Existing Control', 'Likelihood', 'Impact', 'Risk Score', 'Risk Level',
            'Mitigasi', 'Action Plan', 'PIC', 'Target', 'Status', 'Catatan'];
        $widths = [6, 10, 8, 32, 22, 22, 30, 18, 40, 32, 32, 32, 11, 9, 11, 12, 32, 32, 20, 13, 13, 30];

        static::writeHeader($sheet, $headers, $widths);

        static::writeRows($sheet, $risks->values()->map(fn (RiskAssessment $risk, int $index) => [
            $index + 1, $risk->risk_code, $risk->year, $risk->division_name, $risk->unit_name, $risk->risk_owner, $risk->process,
            $risk->category, $risk->title, $risk->cause, $risk->impact_description, $risk->control_description,
            $risk->likelihood, $risk->impact, $risk->risk_score, $risk->risk_level,
            $risk->mitigation, $risk->action_plan, $risk->pic, $risk->target_date?->format('d-m-Y'), $risk->status, $risk->notes,
        ])->all());

        return $spreadsheet;
    }

    /* ------------------------------------------------------------------ Umum */

    public static function download(Spreadsheet $spreadsheet, string $fileName): StreamedResponse
    {
        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            $fileName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, int>  $widths
     */
    private static function writeHeader(Worksheet $sheet, array $headers, array $widths): void
    {
        $sheet->fromArray([$headers], null, 'A1', true);

        $lastLetter = Coordinate::stringFromColumnIndex(count($headers));
        static::styleHeader($sheet, "A1:{$lastLetter}1");
        $sheet->freezePane('A2');

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }
    }

    /**
     * Tulis baris data mulai baris 2. Teks ditulis sebagai teks murni, sehingga isian
     * yang diawali "=" tidak dijalankan Excel sebagai formula.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private static function writeRows(Worksheet $sheet, array $rows): void
    {
        foreach (array_values($rows) as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $sheet->setCellValueExplicit(
                    [$columnIndex + 1, $rowIndex + 2],
                    $value,
                    is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING
                );
            }
        }
    }

    private static function styleHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::BRAND]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }
}
