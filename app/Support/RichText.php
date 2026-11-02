<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\File;

/**
 * Isian rich text (editor KKP): HTML dibersihkan dengan daftar putih sebelum disimpan dan sebelum ditampilkan.
 * Isian lama berupa teks polos tetap didukung (ditampilkan apa adanya dengan pergantian baris).
 *
 * Mention lampiran disimpan sebagai <a class="kkp-mention" href="#lampiran-{id}">@nama file</a>;
 * nama file selalu diambil ulang dari data lampiran saat disimpan dan saat ditampilkan.
 */
class RichText
{
    public const MENTION_CLASS = 'kkp-mention';

    private const MENTION_PREFIX = '#lampiran-';

    /** @var array<int, HTMLPurifier> pembersih per profil (0 = tanpa gambar, 1 = dengan gambar) */
    private static array $purifiers = [];

    /** @var array<string, string> hasil pembersihan per isi (satu permintaan) */
    private static array $purified = [];

    public static function isHtml(?string $value): bool
    {
        return $value !== null && preg_match('/<\/?[a-z][a-z0-9]*\b[^>]*>/i', $value) === 1;
    }

    /** Isi siap simpan: HTML aman, teks polos apa adanya, atau null bila kosong. */
    public static function clean(?string $value, bool $images = false): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = str_replace("\r\n", "\n", $value);
        if (! static::isHtml($value)) {
            return trim($value) === '' ? null : $value;
        }

        $html = static::purify($value, $images);

        return static::isBlank($html) ? null : $html;
    }

    /**
     * HTML siap tampil. $attachment(ref) mengembalikan data lampiran ['name' => ..., 'url' => ..., ...]
     * untuk mention, atau null bila lampiran sudah tidak ada.
     */
    public static function render(?string $value, ?callable $attachment = null, bool $images = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (! static::isHtml($value)) {
            return nl2br(e($value), false);
        }

        return preg_replace_callback('~<a\b([^>]*)>(.*?)</a>~s', function (array $m) use ($attachment) {
            $ref = static::mentionRef($m[1]);
            if ($ref === null) {
                return '<a'.$m[1].' target="_blank" rel="noopener noreferrer">'.$m[2].'</a>';
            }

            $file = $attachment ? $attachment($ref) : null;
            if (! $file) {
                return '<span class="'.self::MENTION_CLASS.' is-missing" title="Lampiran sudah dihapus">'.strip_tags($m[2]).'</span>';
            }

            return '<a class="'.self::MENTION_CLASS.'" href="'.e($file['url']).'" title="Klik untuk melihat lampiran" data-kkp-file="'.e(json_encode($file)).'">@'.e($file['name']).'</a>';
        }, static::purify($value, $images));
    }

    /**
     * Seperti render(), tetapi teks polos per baris: baris bernomor/berbutir ("1.", "a)", "-") tampil dengan
     * hanging indent (baris lanjutan sejajar huruf pertama setelah nomor). textContent tetap sama dengan isian asli
     * agar posisi komentar reviu tidak bergeser.
     */
    public static function hanging(?string $value, ?callable $attachment = null): string
    {
        if ($value === null || $value === '' || static::isHtml($value)) {
            return static::render($value, $attachment);
        }

        return collect(explode("\n", str_replace("\r\n", "\n", $value)))->map(function (string $line) {
            if (preg_match('/^(\s*)(\d+[.)]|[a-zA-Z][.)]|[-•*])(\s+)(\S.*)$/u', $line, $m)) {
                return '<div class="rt-hang">'.e($m[1]).'<span class="rt-hang-marker">'.e($m[2]).'</span>'.e($m[3]).'<span class="rt-hang-text">'.e($m[4]).'</span></div>';
            }

            return $line === '' ? '<div class="rt-line-blank"></div>' : '<div>'.e($line).'</div>';
        })->implode("\n");
    }

    /** Teks seperti dibaca browser (textContent) dari HTML hasil render() — dasar posisi komentar reviu. */
    public static function text(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Teks polos yang enak dibaca (paragraf & baris baru dipertahankan), mis. untuk mengisi DTS dari KKP. */
    public static function plain(?string $value): string
    {
        if (! static::isHtml($value)) {
            return (string) $value;
        }

        $html = preg_replace('~>\s*\n\s*<~', '><', static::purify($value));
        $html = preg_replace('~<br\s*/?>~i', "\n", $html);
        $html = preg_replace('~<li\b[^>]*>~i', '- ', $html);
        $html = preg_replace('~</t[dh]>~i', "\t", $html);
        $html = preg_replace('~</(p|div|h[1-6]|li|tr|blockquote|pre|table|ul|ol)>~i', "\n", $html);
        $text = str_replace("\u{00A0}", ' ', static::text($html));
        $text = preg_replace('~[ \t]+\n~', "\n", $text);

        return trim(preg_replace('~\n{3,}~', "\n\n", $text));
    }

    /** Isi awal editor: HTML aman; teks polos lama dijadikan paragraf. */
    public static function forEditor(?string $value, bool $images = false): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }
        if (static::isHtml($value)) {
            return static::purify($value, $images);
        }

        return collect(preg_split('~\n{2,}~', str_replace("\r\n", "\n", trim($value))))
            ->map(fn (string $paragraph) => '<p>'.str_replace("\n", '<br>', e($paragraph)).'</p>')
            ->implode('');
    }

    /**
     * Samakan mention dengan data lampiran saat disimpan: $resolve(ref) mengembalikan ['id' => ..., 'name' => ...]
     * (ref = id lampiran atau token file baru) atau null — mention tanpa lampiran dijadikan teks biasa.
     */
    public static function syncMentions(?string $value, callable $resolve): ?string
    {
        if (! static::isHtml($value) || ! str_contains($value, self::MENTION_CLASS)) {
            return $value;
        }

        return preg_replace_callback('~<a\b([^>]*)>(.*?)</a>~s', function (array $m) use ($resolve) {
            $ref = static::mentionRef($m[1]);
            if ($ref === null) {
                return $m[0];
            }
            $file = $resolve($ref);

            return $file
                ? '<a class="'.self::MENTION_CLASS.'" href="'.self::MENTION_PREFIX.$file['id'].'">@'.e($file['name']).'</a>'
                : strip_tags($m[2]);
        }, $value);
    }

    /** Referensi lampiran pada atribut tag <a> mention, atau null bila tautan biasa. */
    private static function mentionRef(string $attributes): ?string
    {
        if (! preg_match('~class="[^"]*\b'.self::MENTION_CLASS.'\b[^"]*"~', $attributes)) {
            return null;
        }

        return preg_match('~href="'.preg_quote(self::MENTION_PREFIX, '~').'([A-Za-z0-9-]+)"~', $attributes, $m) ? $m[1] : '';
    }

    private static function isBlank(string $html): bool
    {
        return trim(str_replace("\u{00A0}", ' ', static::text($html))) === '' && ! preg_match('~<(table|hr|img)\b~i', $html);
    }

    private static function purify(string $html, bool $images = false): string
    {
        return self::$purified[(int) $images.md5($html)] ??= trim(static::purifier($images)->purify($html));
    }

    /** $images = true: tag <img> diizinkan (isi LHP: tangkapan layar & tabel bukti yang diunggah). */
    private static function purifier(bool $images = false): HTMLPurifier
    {
        if (isset(self::$purifiers[(int) $images])) {
            return self::$purifiers[(int) $images];
        }

        File::ensureDirectoryExists($cache = storage_path('framework/cache/purifier'));

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', $cache);
        $config->set('HTML.Allowed', implode(',', [
            'p[style]', 'div[style]', 'br', 'hr', 'span[style]', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup',
            'h1[style]', 'h2[style]', 'h3[style]', 'h4[style]', 'blockquote', 'pre', 'code',
            'ul[style]', 'ol[style|start]', 'li[style]', 'a[href|class|title]', ...($images ? ['img[src|alt|width|height|style]'] : []),
            'table[style|border]', 'caption', 'colgroup', 'col[style|span]', 'thead', 'tbody', 'tfoot',
            'tr[style]', 'th[style|colspan|rowspan]', 'td[style|colspan|rowspan]',
        ]));
        $config->set('CSS.AllowedProperties', [
            'text-align', 'color', 'background-color', 'font-size', 'font-weight', 'font-style', 'text-decoration',
            'width', 'height', 'border', 'border-collapse', 'border-color', 'border-style', 'border-width',
            'padding', 'padding-left', 'padding-right', 'margin-left', 'margin-right', 'vertical-align', 'list-style-type',
        ]);
        $config->set('Attr.AllowedClasses', [self::MENTION_CLASS]);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);

        return self::$purifiers[(int) $images] = new HTMLPurifier($config);
    }
}
