<?php

namespace App\Services\Summary;

use App\Models\WorkingPaper;
use App\Models\WorkingPaperAttachment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

/**
 * Membaca isi lampiran KKP untuk dirangkum: teks (PDF, Word, PowerPoint, TXT) atau tabel (Excel, CSV).
 * Gambar, PDF hasil scan, dan format lama (DOC / PPT / ZIP) tidak dapat dibaca tanpa model AI.
 */
class AttachmentReader
{
    /**
     * @return array{type: 'text', text: string}|array{type: 'sheets', sheets: array<int, array<string, mixed>>}|array{type: 'unreadable', reason: string}
     */
    public function read(WorkingPaperAttachment $attachment): array
    {
        // Lampiran tidak pernah diubah setelah diunggah, jadi hasil bacanya cukup dibuat sekali
        return Cache::rememberForever(
            "kkp-attachment-content:{$attachment->id}:{$attachment->file_size}",
            fn () => $this->readFile($attachment)
        );
    }

    private function readFile(WorkingPaperAttachment $attachment): array
    {
        $disk = Storage::disk(WorkingPaper::FILE_DISK);
        if (! $disk->exists($attachment->file_path)) {
            return $this->unreadable('File tidak ditemukan di penyimpanan.');
        }
        $path = $disk->path($attachment->file_path);

        try {
            return match ($attachment->extension) {
                'txt' => $this->text((string) file_get_contents($path)),
                'pdf' => $this->text((new PdfParser)->parseFile($path)->getText(), 'PDF ini tidak memuat teks (kemungkinan hasil scan / gambar).'),
                'docx' => $this->text($this->officeXml($path, '~^word/document\.xml$~', 'w:p')),
                'pptx' => $this->text($this->officeXml($path, '~^ppt/slides/slide\d+\.xml$~', 'a:p')),
                'xlsx', 'xls', 'csv' => $this->sheets($path),
                'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp' => $this->unreadable('Isi gambar tidak dapat dibaca oleh ringkasan otomatis.'),
                default => $this->unreadable('Format '.strtoupper($attachment->extension).' tidak dapat dibaca oleh ringkasan otomatis.'),
            };
        } catch (Throwable $e) {
            report($e);

            return $this->unreadable('File tidak dapat dibaca (rusak, terkunci, atau formatnya tidak dikenali).');
        }
    }

    private function text(string $text, string $emptyReason = 'File tidak memuat teks.'): array
    {
        $text = mb_substr(trim(preg_replace('/[^\S\n]+/u', ' ', mb_convert_encoding($text, 'UTF-8', 'UTF-8'))), 0, (int) config('ai.summary.max_file_chars'));

        return preg_match('/\p{L}{3,}/u', $text) ? ['type' => 'text', 'text' => $text] : $this->unreadable($emptyReason);
    }

    private function unreadable(string $reason): array
    {
        return ['type' => 'unreadable', 'reason' => $reason];
    }

    /** Teks dokumen Word / PowerPoint (berkas ZIP berisi XML): tiap paragraf menjadi satu baris. */
    private function officeXml(string $path, string $entryPattern, string $paragraphTag): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Dokumen Office tidak dapat dibuka.');
        }

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match($entryPattern, $name)) {
                $entries[] = $name;
            }
        }
        natsort($entries);

        $text = '';
        foreach ($entries as $name) {
            $xml = (string) $zip->getFromName($name);
            $xml = preg_replace('~</'.preg_quote($paragraphTag, '~').'>~', "\n", $xml);
            $xml = preg_replace('~<(w:tab|w:br|a:br)\b[^>]*/>~', ' ', $xml);
            $text .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8')."\n";
        }
        $zip->close();

        return $text;
    }

    /** Ringkasan tabel per sheet: ukuran, judul kolom, dan total kolom angka. */
    private function sheets(string $path): array
    {
        $maxRows = (int) config('ai.summary.max_sheet_rows');
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setReadFilter(new class($maxRows) implements IReadFilter
        {
            public function __construct(private int $maxRows) {}

            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return $row <= $this->maxRows;
            }
        });

        $sheets = [];
        foreach ($reader->load($path)->getAllSheets() as $sheet) {
            if (count($sheets) >= (int) config('ai.summary.max_sheets')) {
                break;
            }

            $rows = array_values(array_filter(
                $sheet->toArray(null, true, false, false),
                fn (array $row) => array_filter($row, fn ($cell) => $cell !== null && trim((string) $cell) !== '') !== []
            ));
            if ($rows === []) {
                continue;
            }

            // Baris judul = baris pertama yang sebagian besar selnya berupa teks
            $headerIndex = 0;
            foreach (array_slice($rows, 0, 10, true) as $index => $row) {
                $filled = array_filter($row, fn ($cell) => trim((string) $cell) !== '');
                if (count($filled) >= 2 && count(array_filter($filled, fn ($cell) => ! is_numeric($cell))) >= count($filled) * 0.6) {
                    $headerIndex = $index;
                    break;
                }
            }
            $headers = array_map(fn ($cell) => trim((string) $cell), $rows[$headerIndex]);
            $data = array_slice($rows, $headerIndex + 1);

            $totals = [];
            foreach ($headers as $column => $header) {
                $values = array_filter(array_column($data, $column), fn ($cell) => is_int($cell) || is_float($cell));
                // Kolom nomor urut / kode tidak dijumlahkan
                if ($header !== '' && count($values) >= max(1, count($data) * 0.6) && ! preg_match('/^(no\.?|nomor|id|kode|tahun)\b/i', $header)) {
                    $totals[] = ['column' => $header, 'sum' => array_sum($values)];
                }
            }

            $sheets[] = [
                'name' => $sheet->getTitle(),
                'rows' => count($data),
                'columns' => count(array_filter($headers, fn ($header) => $header !== '')),
                'headers' => array_slice(array_values(array_filter($headers, fn ($header) => $header !== '')), 0, 12),
                'totals' => array_slice($totals, 0, 6),
                'truncated' => $sheet->getHighestDataRow() >= $maxRows,
            ];
        }

        return $sheets === [] ? $this->unreadable('File tidak memuat data.') : ['type' => 'sheets', 'sheets' => $sheets];
    }
}
