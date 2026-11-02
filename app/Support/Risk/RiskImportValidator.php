<?php

namespace App\Support\Risk;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Membaca file import Risk Assessment dan memvalidasi struktur serta isinya.
 * Tidak menulis apa pun ke database: hasilnya berupa baris siap simpan dan daftar
 * kesalahan per nomor baris Excel, sehingga unggah dan konfirmasi memakai aturan yang sama.
 */
class RiskImportValidator
{
    public const TYPE_STRUCTURE = 'Structure';

    public const TYPE_EMPTY = 'Empty';

    public const TYPE_INVALID = 'Invalid';

    public const TYPE_FORMAT = 'Invalid Format';

    public const TYPE_DUPLICATE = 'Duplicate';

    private const HEADER_ROW = 1;

    private const TEXT_LIMITS = [
        'unit_name' => 255, 'risk_owner' => 255, 'process' => 255, 'title' => 255, 'pic' => 255,
        'cause' => 5000, 'impact_description' => 5000, 'control_description' => 2000,
        'mitigation' => 5000, 'action_plan' => 5000, 'notes' => 5000,
    ];

    /** @var array<int, array{row: int, field: string, type: string, message: string}> */
    private array $errors = [];

    /** @var array<int, array<string, mixed>> baris siap simpan, kunci = nomor baris Excel */
    private array $rows = [];

    private int $totalRows = 0;

    /** @var array<string, array{id: int, name: string}> */
    private array $divisions = [];

    private ?int $scopedDepartmentId = null;

    private ?string $scopedDepartmentName = null;

    /**
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, array{row: int, field: string, type: string, message: string}>, total_rows: int, valid_rows: int, error_rows: int}
     */
    public function validate(string $path, User $user): array
    {
        $this->errors = $this->rows = [];
        $this->totalRows = 0;

        $sheet = $this->openDataSheet($path);

        if ($sheet) {
            $columns = $this->readHeaders($sheet);

            if ($columns !== null) {
                $this->loadDivisions($user);
                $this->readRows($sheet, $columns);
                $this->flagDuplicates();
            }
        }

        // Urut nomor baris; dalam satu baris tetap mengikuti urutan kolom template (usort stabil)
        usort($this->errors, fn ($a, $b) => $a['row'] <=> $b['row']);

        $errorRows = count(array_unique(array_column(
            array_filter($this->errors, fn ($error) => $error['row'] > self::HEADER_ROW),
            'row'
        )));

        return [
            'rows' => array_diff_key($this->rows, array_flip(array_column($this->errors, 'row'))),
            'errors' => $this->errors,
            'total_rows' => $this->totalRows,
            'valid_rows' => max($this->totalRows - $errorRows, 0),
            'error_rows' => $errorRows,
        ];
    }

    /* ------------------------------------------------------------------ Validasi file & struktur */

    private function openDataSheet(string $path): ?Worksheet
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable) {
            $this->error(0, 'File', self::TYPE_STRUCTURE, 'File tidak dapat dibaca. Gunakan template Excel (.xlsx) dari menu Download Template.');

            return null;
        }

        $sheet = $spreadsheet->getSheetByName(RiskSheet::DATA_SHEET);

        if (! $sheet) {
            $this->error(0, 'File', self::TYPE_STRUCTURE, 'Sheet "'.RiskSheet::DATA_SHEET.'" tidak ditemukan. Gunakan template resmi dari menu Download Template.');
        }

        return $sheet;
    }

    /**
     * Cocokkan header baris pertama dengan template.
     *
     * @return array<string, int>|null field => indeks kolom; null bila struktur tidak sesuai
     */
    private function readHeaders(Worksheet $sheet): ?array
    {
        $expected = [];
        foreach (RiskSheet::columns() as $field => $column) {
            $expected[RiskSheet::normalizeHeader($column['header'])] = $field;
            foreach ($column['aliases'] ?? [] as $alias) {
                $expected[RiskSheet::normalizeHeader($alias)] ??= $field;
            }
        }

        $found = [];
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn(self::HEADER_ROW));

        for ($index = 1; $index <= $lastColumn; $index++) {
            $label = trim((string) $this->cellValue($sheet->getCell([$index, self::HEADER_ROW])));

            if ($label === '') {
                continue;
            }

            $field = $expected[RiskSheet::normalizeHeader($label)] ?? null;

            if ($field === null) {
                $this->error(self::HEADER_ROW, $label, self::TYPE_STRUCTURE, "Header \"{$label}\" tidak dikenal. Jangan menambah atau mengganti nama kolom template.");
            } elseif (isset($found[$field])) {
                $this->error(self::HEADER_ROW, $label, self::TYPE_STRUCTURE, "Header \"{$label}\" muncul lebih dari satu kali.");
            } else {
                $found[$field] = $index;
            }
        }

        foreach (RiskSheet::columns() as $field => $column) {
            if (! isset($found[$field])) {
                $this->error(self::HEADER_ROW, $column['header'], self::TYPE_STRUCTURE, "Header \"{$column['header']}\" tidak ditemukan.");
            }
        }

        return $this->errors === [] ? $found : null;
    }

    /* ------------------------------------------------------------------ Validasi data */

    /**
     * @param  array<string, int>  $columns
     */
    private function readRows(Worksheet $sheet, array $columns): void
    {
        $maxRows = (int) config('risk.import.max_rows', 2000);
        $lastRow = $sheet->getHighestDataRow();

        for ($row = self::HEADER_ROW + 1; $row <= $lastRow; $row++) {
            $values = [];
            foreach ($columns as $field => $index) {
                $values[$field] = $this->cellValue($sheet->getCell([$index, $row]));
            }

            // Baris kosong (kolom "No" tidak dihitung) dilewati
            $content = array_diff_key($values, ['no' => true]);
            if (array_filter($content, fn ($value) => trim((string) $this->scalar($value)) !== '') === []) {
                continue;
            }

            $this->totalRows++;

            if ($this->totalRows > $maxRows) {
                $this->error($row, 'File', self::TYPE_INVALID, "Jumlah data melebihi batas {$maxRows} baris per import. Bagi file menjadi beberapa bagian.");

                return;
            }

            $this->rows[$row] = $this->validateRow($row, $values);
        }

        if ($this->totalRows === 0) {
            $this->error(self::HEADER_ROW + 1, 'Data', self::TYPE_EMPTY, 'Template belum berisi data. Isi minimal satu baris pada sheet "'.RiskSheet::DATA_SHEET.'".');
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function validateRow(int $row, array $values): array
    {
        $columns = RiskSheet::columns();
        $text = fn (string $field) => trim((string) $this->scalar($values[$field]));
        $header = fn (string $field) => $columns[$field]['header'];

        foreach ($columns as $field => $column) {
            if ($column['required'] && $text($field) === '') {
                $this->error($row, $column['header'], self::TYPE_EMPTY, "Kolom \"{$column['header']}\" wajib diisi.");
            }
        }

        foreach (self::TEXT_LIMITS as $field => $limit) {
            if (mb_strlen($text($field)) > $limit) {
                $this->error($row, $header($field), self::TYPE_INVALID, "Isi kolom \"{$header($field)}\" terlalu panjang. Maksimal {$limit} karakter.");
            }
        }

        // Tahun
        $year = null;
        if ($text('year') !== '') {
            $year = $this->wholeNumber($values['year']);
            if ($year === null || $year < 2000 || $year > 2100) {
                $this->error($row, $header('year'), self::TYPE_INVALID, "Tahun \"{$text('year')}\" tidak valid. Isi dengan 4 angka, misalnya ".now()->year.'.');
                $year = null;
            }
        }

        // Divisi (master unit kerja)
        $departmentId = null;
        $divisionName = $text('division');
        if ($divisionName !== '') {
            $division = $this->divisions[RiskAssessment::normalize($divisionName)] ?? null;

            if (! $division) {
                $this->error($row, $header('division'), self::TYPE_INVALID, "Group Divisi \"{$divisionName}\" tidak ditemukan atau sudah nonaktif. Gunakan nama Group Divisi yang tersedia pada sheet \"".RiskSheet::DIVISION_SHEET.'".');
            } elseif ($this->scopedDepartmentId !== null && $division['id'] !== $this->scopedDepartmentId) {
                $this->error($row, $header('division'), self::TYPE_INVALID, 'Anda hanya dapat mengimpor risiko untuk Group Divisi Anda'.($this->scopedDepartmentName ? " ({$this->scopedDepartmentName})" : '').'.');
            } else {
                $departmentId = $division['id'];
                $divisionName = $division['name'];
            }
        }

        // Likelihood & Impact (skala 1–5)
        $scores = [];
        foreach (['likelihood' => 'Likelihood', 'impact' => 'Impact'] as $field => $label) {
            $scores[$field] = null;
            if ($text($field) === '') {
                continue;
            }

            $number = $this->wholeNumber($values[$field]);
            if ($number === null || $number < 1 || $number > 5) {
                $this->error($row, $header($field), self::TYPE_INVALID, "{$label} tidak valid. Nilai harus berada antara 1–5.");
            } else {
                $scores[$field] = $number;
            }
        }

        // Jenis risiko & status (pilihan tetap)
        $category = $this->matchOption($text('category'), RiskAssessment::CATEGORIES);
        if ($text('category') !== '' && $category === null) {
            $this->error($row, $header('category'), self::TYPE_INVALID, "Jenis Risiko \"{$text('category')}\" tidak dikenal. Pilihan: ".implode(', ', RiskAssessment::CATEGORIES).'.');
        }

        $status = $text('status') === '' ? RiskAssessment::STATUSES[0] : $this->matchOption($text('status'), RiskAssessment::STATUSES);
        if ($status === null) {
            $this->error($row, $header('status'), self::TYPE_INVALID, "Status \"{$text('status')}\" tidak dikenal. Pilihan: ".implode(', ', RiskAssessment::STATUSES).'.');
        }

        // Target penyelesaian
        $targetDate = null;
        if ($text('target_date') !== '') {
            $targetDate = $this->parseDate($values['target_date']);
            if ($targetDate === null) {
                $this->error($row, $header('target_date'), self::TYPE_FORMAT, 'Gunakan format '.RiskSheet::DATE_FORMAT_LABEL.', misalnya 31-12-'.now()->year.'.');
            }
        }

        $nullable = fn (string $field) => $text($field) === '' ? null : $text($field);

        return [
            'year' => $year,
            'department_id' => $departmentId,
            'division_name' => $divisionName,
            'unit_name' => $nullable('unit_name'),
            'risk_owner' => $nullable('risk_owner'),
            'process' => $text('process'),
            'category' => $category,
            'title' => $text('title'),
            'cause' => $nullable('cause'),
            'impact_description' => $nullable('impact_description'),
            'control_description' => $nullable('control_description'),
            'likelihood' => $scores['likelihood'],
            'impact' => $scores['impact'],
            'mitigation' => $nullable('mitigation'),
            'action_plan' => $nullable('action_plan'),
            'pic' => $nullable('pic'),
            'target_date' => $targetDate,
            'status' => $status,
            'notes' => $nullable('notes'),
        ];
    }

    /** Duplikasi di dalam file dan terhadap data yang sudah ada (Tahun + Divisi + Proses + Risiko). */
    private function flagDuplicates(): void
    {
        $keyOf = fn (array $data) => $data['year'] && $data['department_id'] && $data['process'] !== '' && $data['title'] !== ''
            ? implode('|', [$data['year'], $data['department_id'], RiskAssessment::normalize($data['process']), RiskAssessment::normalize($data['title'])])
            : null;

        $keys = array_filter(array_map($keyOf, $this->rows));
        if ($keys === []) {
            return;
        }

        $existing = RiskAssessment::query()
            ->whereIn('year', array_unique(array_column($this->rows, 'year')))
            ->whereIn('department_id', array_unique(array_filter(array_column($this->rows, 'department_id'))))
            ->get(['risk_code', 'year', 'department_id', 'process', 'title'])
            ->mapWithKeys(fn (RiskAssessment $risk) => [$keyOf($risk->only(['year', 'department_id', 'process', 'title'])) => $risk->risk_code])
            ->all();

        $firstSeen = [];
        foreach ($keys as $row => $key) {
            if (isset($firstSeen[$key])) {
                $this->error($row, 'Risiko', self::TYPE_DUPLICATE, "Risk Assessment terindikasi duplikat dengan data pada Row {$firstSeen[$key]}.");

                continue;
            }

            $firstSeen[$key] = $row;

            if (isset($existing[$key])) {
                $this->error($row, 'Risiko', self::TYPE_DUPLICATE, "Risk Assessment sudah ada di sistem ({$existing[$key]}) dengan Tahun, Group Divisi, Proses, dan Risiko yang sama.");
            }
        }
    }

    /* ------------------------------------------------------------------ Pembantu */

    private function loadDivisions(User $user): void
    {
        $this->divisions = [];

        // Hanya Group Divisi aktif (kode lama yang nonaktif bisa bernama sama dengan penggantinya)
        foreach (Department::query()->active()->ordered()->get(['id', 'name', 'code']) as $department) {
            $entry = ['id' => $department->id, 'name' => $department->name];

            foreach ([$department->name, $department->code, $department->label] as $alias) {
                $this->divisions[RiskAssessment::normalize($alias)] ??= $entry;
            }
        }

        $this->scopedDepartmentId = RiskAccess::scopedDepartmentId($user);
        $this->scopedDepartmentName = $this->scopedDepartmentId
            ? Department::query()->whereKey($this->scopedDepartmentId)->value('name')
            : null;
    }

    private function error(int $row, string $field, string $type, string $message): void
    {
        $this->errors[] = ['row' => $row, 'field' => $field, 'type' => $type, 'message' => $message];
    }

    /** Nilai sel: hasil formula, teks kaya menjadi teks biasa, tanggal Excel menjadi DateTime. */
    private function cellValue(Cell $cell): mixed
    {
        try {
            $value = $cell->getCalculatedValue();
        } catch (\Throwable) {
            $value = $cell->getValue();
        }

        if ($value instanceof RichText) {
            return $value->getPlainText();
        }

        if (is_numeric($value) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject((float) $value);
        }

        return $value;
    }

    private function scalar(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d-m-Y');
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function wholeNumber(mixed $value): ?int
    {
        $text = trim($this->scalar($value));

        return is_numeric($text) && (float) $text == (int) $text ? (int) $text : null;
    }

    /**
     * @param  array<int, string>  $options
     */
    private function matchOption(string $value, array $options): ?string
    {
        foreach ($options as $option) {
            if (RiskAssessment::normalize($option) === RiskAssessment::normalize($value)) {
                return $option;
            }
        }

        return null;
    }

    /** Terima sel tanggal Excel atau teks DD-MM-YYYY / DD/MM/YYYY; hasil Y-m-d. */
    private function parseDate(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (! preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', trim($this->scalar($value)), $parts)) {
            return null;
        }

        [, $day, $month, $year] = array_map('intval', $parts);

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
