<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

/** Berkas Word (.docx) & Excel (.xlsx) untuk editor di menu Documents: berkas kosong baru dan pemeriksaan isi sebelum disimpan. */
class OfficeFile
{
    /** Batas isi setelah diekstrak (mencegah zip bomb). */
    private const MAX_UNZIPPED = 300 * 1024 * 1024;

    private const MAIN_PART = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml'];

    /** Isi berkas kosong baru. */
    public static function blank(string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ams');
        try {
            $extension === 'docx' ? static::writeBlankDocx($path) : static::writeBlankXlsx($path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** Pesan kesalahan bila isi berkas bukan format yang diharapkan; null bila sah. */
    public static function problem(string $path, string $extension): ?string
    {
        if ($extension === 'csv') {
            return str_contains((string) file_get_contents($path, false, null, 0, 65536), "\0") ? 'Isi berkas bukan CSV.' : null;
        }
        if (! isset(self::MAIN_PART[$extension])) {
            return 'Format ini tidak dapat disimpan dari editor.';
        }

        $zip = new ZipArchive;
        if (filesize($path) === 0 || $zip->open($path, ZipArchive::RDONLY) !== true) {
            return 'Isi berkas rusak atau bukan '.strtoupper($extension).'.';
        }
        try {
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $size += $stat['size'] ?? 0;
                if (str_ends_with(strtolower($stat['name'] ?? ''), 'vbaproject.bin')) {
                    return 'Berkas bermakro tidak diperbolehkan.';
                }
                if (str_contains($stat['name'] ?? '', '..')) {
                    return 'Isi berkas tidak sah.';
                }
            }
            if ($size > self::MAX_UNZIPPED) {
                return 'Isi berkas terlalu besar.';
            }
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName(self::MAIN_PART[$extension]) === false) {
                return 'Isi berkas bukan '.strtoupper($extension).' yang sah.';
            }
            // Bagian utama bertipe makro (xlsm / docm yang diganti namanya)
            if (preg_match('~<Override[^>]*PartName="/'.preg_quote(self::MAIN_PART[$extension], '~').'"[^>]*macroEnabled~i', (string) $zip->getFromName('[Content_Types].xml'))) {
                return 'Berkas bermakro tidak diperbolehkan.';
            }

            return null;
        } finally {
            $zip->close();
        }
    }

    private static function writeBlankXlsx(string $path): void
    {
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $book->getActiveSheet()->setTitle('Sheet1');
        (new Xlsx($book))->save($path);
    }

    private static function writeBlankDocx(string $path): void
    {
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006';
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml';
        $border = fn (string $side) => '<w:'.$side.' w:val="single" w:sz="4" w:space="0" w:color="auto"/>';
        $heading = fn (int $n, int $size, int $before) => '<w:style w:type="paragraph" w:styleId="Heading'.$n.'"><w:name w:val="heading '.$n.'"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:uiPriority w:val="9"/><w:qFormat/>'
            .'<w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="'.$before.'" w:after="80"/><w:outlineLvl w:val="'.($n - 1).'"/></w:pPr><w:rPr><w:b/><w:color w:val="005B4F"/><w:sz w:val="'.$size.'"/><w:szCs w:val="'.$size.'"/></w:rPr></w:style>';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas Word baru tidak dapat dibuat.');
        }
        $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="'.$pkg.'/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="'.$word.'.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="'.$word.'.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="'.$pkg.'/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', $head.'<Relationships xmlns="'.$pkg.'/relationships"><Relationship Id="rId1" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $head.'<w:document '.$ns.'><w:body><w:p/><w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>');
        $zip->addFromString('word/styles.xml', $head.'<w:styles '.$ns.'><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="id-ID"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            .$heading(1, 32, 360).$heading(2, 26, 240).$heading(3, 24, 200)
            .'<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/><w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            .'<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:basedOn w:val="TableNormal"/><w:tblPr><w:tblBorders>'.implode('', array_map($border, ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders></w:tblPr></w:style></w:styles>');
        $zip->close();
    }
}
