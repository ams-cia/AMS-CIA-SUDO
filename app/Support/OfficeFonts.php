<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Huruf Office (Arial, Calibri, Times New Roman, …) untuk mesin editor: diisi huruf bebas yang ukurannya sama
 * (metric-compatible), karena huruf aslinya berlisensi. Mesin mencocokkan nama huruf dengan nama di dalam berkasnya,
 * sehingga nama keluarga pada salinan huruf pengganti ikut diganti.
 */
class OfficeFonts
{
    /** Nama Office => [awalan berkas, regular, miring, tebal, tebal miring]. Urutan = resources/onlyoffice/fonts_thumbnail*.png. */
    private const FAMILIES = [
        'Arial' => ['arial', 'Arimo-Regular', 'Arimo-Italic', 'Arimo-Bold', 'Arimo-BoldItalic'],
        'Calibri' => ['calibri', 'Carlito-Regular', 'Carlito-Italic', 'Carlito-Bold', 'Carlito-BoldItalic'],
        'Times New Roman' => ['times', 'Tinos-Regular', 'Tinos-Italic', 'Tinos-Bold', 'Tinos-BoldItalic'],
        'Cambria' => ['cambria', 'Caladea-Regular', 'Caladea-Italic', 'Caladea-Bold', 'Caladea-BoldItalic'],
        'Courier New' => ['cour', 'Cousine-Regular', 'Cousine-Italic', 'Cousine-Bold', 'Cousine-BoldItalic'],
        'Calibri Light' => ['calibril', 'Carlito-Regular', 'Carlito-Italic', 'Carlito-Bold', 'Carlito-BoldItalic'],
        'Verdana' => ['verdana', 'DejaVuSans', null, 'DejaVuSans-Bold', null],
    ];

    private const SUFFIXES = ['', 'i', 'bd', 'bi'];

    private const STYLES = ['Regular', 'Italic', 'Bold', 'Bold Italic'];

    /** Berkas huruf berlisensi di arsip yang tidak boleh ikut dipasang. */
    public static function isLicensed(string $file): bool
    {
        return (bool) preg_match('#/(arial(bd|bi|i)?|calibri(b|i|z)?)\.ttf$#', $file);
    }

    public static function install(string $target): void
    {
        $path = $target.'/sdkjs/common/AllFonts.js';
        $script = File::get($path);
        $files = self::rows($script, '__fonts_files');
        $infos = self::rows($script, '__fonts_infos');
        $selection = self::selection($script);

        foreach (self::FAMILIES as $family => [$prefix, $regular, $italic, $bold, $boldItalic]) {
            $row = [$family];
            $existing = collect($infos)->search(fn ($info) => $info[0] === $family);
            foreach ([$regular, $italic, $bold, $boldItalic] as $style => $source) {
                if (! $source) {
                    array_push($row, -1, -1);

                    continue;
                }
                // Nama berkas bawaan (arial.ttf, calibrib.ttf, …) dipertahankan; huruf tambahan mendapat nama sendiri
                $index = $existing === false ? false : $infos[$existing][1 + $style * 2];
                $name = $index !== false && $index >= 0 ? $files[$index] : '/fonts/'.$prefix.self::SUFFIXES[$style].'.ttf';
                File::put($target.'/fonts'.$name, self::rename(File::get("{$target}/fonts/fonts/{$source}.ttf"), $family, self::STYLES[$style]));
                if ($existing === false) {
                    $files[] = $name;
                    $index = count($files) - 1;
                }
                array_push($row, $index, 0);
                $selection = array_values(array_filter($selection, fn ($record) => self::recordPath($record) !== $name));
                $selection[] = self::record(collect($selection)->first(fn ($record) => self::recordPath($record) === "/fonts/{$source}.ttf"), $family, $name);
            }
            $existing === false ? $infos[] = $row : $infos[$existing] = $row;
        }

        $write = fn (string $key, array $rows) => fn (array $match) => $match[1].implode(",\n", array_map(fn ($row) => json_encode($row, JSON_UNESCAPED_SLASHES), $rows)).$match[3];
        $script = preg_replace_callback('/(window\["__fonts_files"\] = \[\R)(.*?)(\R\];)/s', $write('files', $files), $script);
        $script = preg_replace_callback('/(window\["__fonts_infos"\] = \[\R)(.*?)(\R\];)/s', $write('infos', $infos), $script);
        $binary = pack('V', count($selection)).implode('', array_map(fn ($record) => pack('V', strlen($record) + 4).$record, $selection));
        $script = preg_replace_callback('/("g_fonts_selection_bin"\] = ")[^"]*"/', fn ($match) => $match[1].base64_encode($binary).'"', $script);
        File::put($path, $script);

        // Gambar contoh huruf (daftar Font) yang sudah memuat nama tambahan di atas
        foreach (File::glob(resource_path('onlyoffice/fonts_thumbnail*.png')) as $image) {
            File::copy($image, $target.'/sdkjs/common/Images/'.basename($image));
        }
    }

    /** @return array<int, mixed> */
    private static function rows(string $script, string $key): array
    {
        preg_match('/window\["'.$key.'"\] = \[\R(.*?)\R\];/s', $script, $match);

        return json_decode('['.$match[1].']', true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<int, string> Catatan pemilih huruf: ukuran, lalu nama, nama lain, letak berkas, dan ciri huruf. */
    private static function selection(string $script): array
    {
        preg_match('/"g_fonts_selection_bin"\] = "([^"]*)"/', $script, $match);
        $binary = base64_decode($match[1]);
        $records = [];
        for ($i = 0, $offset = 4, $count = unpack('V', $binary)[1]; $i < $count; $i++) {
            $size = unpack('V', $binary, $offset)[1];
            $records[] = substr($binary, $offset + 4, $size - 4);
            $offset += $size;
        }

        return $records;
    }

    /** @return array{0: int, 1: int} posisi dan panjang letak berkas pada catatan. */
    private static function pathAt(string $record): array
    {
        $offset = 4 + unpack('V', $record)[1];
        $others = unpack('V', $record, $offset)[1];
        for ($offset += 4; $others > 0; $others--) {
            $offset += 4 + unpack('V', $record, $offset)[1];
        }

        return [$offset + 4, unpack('V', $record, $offset)[1]];
    }

    private static function recordPath(string $record): string
    {
        return substr($record, ...self::pathAt($record));
    }

    private static function record(string $source, string $family, string $path): string
    {
        [$at, $length] = self::pathAt($source);

        return pack('V', strlen($family)).$family.pack('V', 0).pack('V', strlen($path)).$path.substr($source, $at + $length);
    }

    /** Salinan berkas TrueType dengan nama keluarga baru (tabel "name" ditulis ulang; hak cipta & lisensi dipertahankan). */
    private static function rename(string $font, string $family, string $style): string
    {
        $tables = unpack('n', $font, 4)[1];
        for ($i = 0, $entry = null; $i < $tables; $i++) {
            if (substr($font, 12 + 16 * $i, 4) === 'name') {
                $entry = 12 + 16 * $i;
            }
        }
        $at = unpack('N', $font, $entry + 8)[1];
        ['count' => $count, 'strings' => $strings] = unpack('ncount/nstrings', $font, $at + 2);
        $values = [1 => $family, 2 => $style, 3 => $family.' '.$style, 4 => $style === 'Regular' ? $family : $family.' '.$style, 6 => Str::remove(' ', $family).'-'.Str::remove(' ', $style), 16 => $family, 17 => $style];
        $records = $data = '';
        for ($i = 0; $i < $count; $i++) {
            $record = unpack('nplatform/nencoding/nlanguage/nname/nlength/noffset', $font, $at + 6 + 12 * $i);
            $text = substr($font, $at + $strings + $record['offset'], $record['length']);
            if (isset($values[$record['name']])) {
                $text = $record['platform'] === 1 ? $values[$record['name']] : mb_convert_encoding($values[$record['name']], 'UTF-16BE', 'UTF-8');
            }
            $records .= pack('n6', $record['platform'], $record['encoding'], $record['language'], $record['name'], strlen($text), strlen($data));
            $data .= $text;
        }
        $table = pack('n3', 0, $count, 6 + 12 * $count).$records.$data;
        $font .= str_repeat("\0", (4 - strlen($font) % 4) % 4);
        $padded = $table.str_repeat("\0", (4 - strlen($table) % 4) % 4);
        $checksum = array_sum(unpack('N*', $padded)) & 0xFFFFFFFF;

        return substr_replace($font, pack('N3', $checksum, strlen($font), strlen($table)), $entry + 4, 12).$padded;
    }
}
