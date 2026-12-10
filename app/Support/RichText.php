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

    /** Kelas penanda jenis/ukuran huruf yang dipilih sendiri lewat tombol editor (bukan bawaan hasil tempel). */
    public const FONT_SIZE_CLASS = 'ams-fs';

    /** @var array<string, string> hasil templateFont per isi (satu permintaan) */
    private static array $templateFonts = [];

    /**
     * Jenis & ukuran huruf mengikuti template dokumen (KKP) kecuali diubah penyusun: font-size / font-family hanya
     * dipertahankan pada span bertanda FONT_SIZE_CLASS (dipilih lewat tombol jenis/ukuran huruf editor, di teks
     * maupun di dalam tabel). Format bawaan tempelan Word/Excel/web (mis. tabel 8pt) mengikuti template.
     */
    public static function templateFont(?string $value): ?string
    {
        if ($value === null || ! static::isHtml($value) || ! preg_match('~font-(size|family)~i', $value)) {
            return $value;
        }

        return self::$templateFonts[md5($value)] ??= (function () use ($value) {
            $doc = new \DOMDocument('1.0', 'UTF-8');
            $previous = libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="UTF-8"><div id="ams-font-root">'.$value.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($doc);
            $root = $xpath->query('//div[@id="ams-font-root"]')->item(0);
            if (! $root instanceof \DOMElement) {
                return $value;
            }
            foreach (iterator_to_array($xpath->query('.//*[@style]', $root)) as $el) {
                if (in_array(self::FONT_SIZE_CLASS, preg_split('~\s+~', (string) $el->getAttribute('class')), true)) {
                    continue;
                }
                $style = trim(preg_replace('~(^|;)\s*font-(size|family)\s*:[^;]*~i', '$1', (string) $el->getAttribute('style')), " \t\n;");
                $style === '' ? $el->removeAttribute('style') : $el->setAttribute('style', $style.';');
            }
            // Span yang tinggal tanpa atribut (hanya pembawa ukuran) dilepas
            foreach (iterator_to_array($xpath->query('.//span[not(@*)]', $root)) as $el) {
                static::unwrap($el);
            }
            $out = '';
            foreach ($root->childNodes as $child) {
                $out .= $doc->saveHTML($child);
            }

            return $out;
        })();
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
     * agar posisi komentar tinjauan tidak bergeser.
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

    /** Teks seperti dibaca browser (textContent) dari HTML hasil render() — dasar posisi komentar tinjauan. */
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

    /** Elemen blok yang menerima perataan & indent paragraf. */
    private const TIDY_BLOCKS = ['p', 'h2', 'h3', 'h4', 'li', 'blockquote'];

    /**
     * Rapikan isi Laporan (LHP) mengikuti format Template Laporan: dijalankan saat disimpan sesudah clean().
     * - Format huruf manual dibuang (ukuran, jenis huruf, warna, stabilo, spasi baris); tebal/miring/garis bawah tetap.
     * - Perataan hanya tengah / kanan (bawaan rata kanan-kiri); indent paragraf dari penggaris dipertahankan tetapi
     *   dinormalisasi ke cm, dibulatkan 0,25 cm, dan dibatasi.
     * - Spasi & baris kosong dirapikan: spasi beruntun / &nbsp; → satu spasi, <br><br> → paragraf baru, paragraf kosong
     *   di awal/akhir & di sekitar daftar/tabel dibuang, paragraf kosong beruntun maksimal satu.
     * - Tabel & gambar mengikuti gaya dokumen (style lebar/tinggi/warna dibuang; colspan/rowspan tetap).
     * Teks polos: spasi beruntun dirapikan, baris kosong maksimal $maxBlank.
     *
     * $maxBlank: jumlah baris (paragraf) kosong beruntun yang dipertahankan. Bila lebih dari 1 (LHP: baris kosong yang
     * sengaja dibuat Penyelia dihormati), baris kosong di sekitar daftar/tabel juga dipertahankan.
     */
    public static function tidyReport(?string $html, bool $images = true, int $maxBlank = 1): ?string
    {
        if ($html === null || trim(str_replace("\u{00A0}", ' ', $html)) === '') {
            return null;
        }
        if (! static::isHtml($html)) {
            $text = preg_replace('~[ \t\x{00A0}]+~u', ' ', str_replace("\r\n", "\n", $html));
            $lines = max(0, $maxBlank) + 1;
            $text = preg_replace('~\n{'.($lines + 1).',}~', str_repeat("\n", $lines), trim(preg_replace('~ *\n *~', "\n", $text)));

            return $text === '' ? null : $text;
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="ams-tidy-root">'.static::purify($html, $images).'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($doc);
        $root = $xpath->query('//div[@id="ams-tidy-root"]')->item(0);
        if (! $root instanceof \DOMElement) {
            return static::clean($html, $images);
        }

        // 1. Struktur: h1 → h2; div berisi blok dilepas, div berisi teks → p
        foreach (iterator_to_array($xpath->query('.//h1', $root)) as $el) {
            static::renameElement($el, 'h2');
        }
        foreach (array_reverse(iterator_to_array($xpath->query('.//div', $root))) as $el) {
            $xpath->query('./p|./div|./ul|./ol|./table|./h2|./h3|./h4|./blockquote', $el)->length
                ? static::unwrap($el)
                : static::renameElement($el, 'p');
        }

        static::wrapLooseInline($root);

        // 2. Style per elemen: hanya yang sesuai template
        foreach (iterator_to_array($xpath->query('.//*[@style]', $root)) as $el) {
            $style = static::tidyStyle($el->nodeName, (string) $el->getAttribute('style'));
            $style === '' ? $el->removeAttribute('style') : $el->setAttribute('style', $style);
        }
        foreach (iterator_to_array($xpath->query('.//span[not(@*)]', $root)) as $el) {
            static::unwrap($el);
        }

        // 3. <p> di dalam <li> dilepas (dipisah baris baru bila lebih dari satu)
        foreach (iterator_to_array($xpath->query('.//li/p', $root)) as $el) {
            $before = $el->previousSibling;
            if ($before instanceof \DOMElement || ($before instanceof \DOMText && trim($before->nodeValue) !== '')) {
                $el->parentNode->insertBefore($doc->createElement('br'), $el);
            }
            static::unwrap($el);
        }

        // 4. Spasi: &nbsp; & spasi beruntun → satu spasi (kecuali <pre>)
        foreach (iterator_to_array($xpath->query('.//text()[not(ancestor::pre)]', $root)) as $text) {
            $text->nodeValue = preg_replace('~[\s\x{00A0}]+~u', ' ', $text->nodeValue);
        }

        // 5. <br><br> di dalam paragraf → paragraf baru; <br> & spasi di awal/akhir blok dibuang
        foreach (iterator_to_array($xpath->query('.//p', $root)) as $p) {
            static::splitDoubleBreaks($p);
        }
        foreach (iterator_to_array($xpath->query('.//p|.//li|.//h2|.//h3|.//h4|.//td|.//th', $root)) as $block) {
            static::trimBlock($block);
        }

        // 6. Format & daftar kosong dibuang
        foreach (array_reverse(iterator_to_array($xpath->query('.//strong|.//b|.//em|.//i|.//u|.//s|.//sub|.//sup|.//a[not(@href)]', $root))) as $el) {
            if (static::isEmptyNode($el)) {
                $el->parentNode->removeChild($el);
            }
        }
        foreach (array_reverse(iterator_to_array($xpath->query('.//li', $root))) as $li) {
            if (static::isEmptyNode($li) && ! $xpath->query('.//ol|.//ul', $li)->length) {
                $li->parentNode->removeChild($li);
            }
        }
        foreach (array_reverse(iterator_to_array($xpath->query('.//ol|.//ul', $root))) as $list) {
            if (! $xpath->query('./li', $list)->length) {
                $list->parentNode->removeChild($list);
            }
        }

        // 7. Paragraf kosong (tingkat atas): tidak di awal/akhir, tidak di sekitar daftar/tabel, beruntun maksimal satu
        static::tidyBlankParagraphs($root, max(0, $maxBlank));

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        $out = static::purify(trim($out), $images);

        return static::isBlank($out) ? null : $out;
    }

    /** Style yang dipertahankan per elemen (lihat tidyReport). */
    private static function tidyStyle(string $tag, string $style): string
    {
        $props = [];
        foreach (explode(';', $style) as $declaration) {
            [$name, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $name = strtolower(trim($name));
            $value = strtolower(trim($value));
            if ($name !== '' && $value !== '') {
                $props[$name] = $value;
            }
        }

        $keep = [];
        if (in_array($tag, self::TIDY_BLOCKS, true)) {
            if (in_array($props['text-align'] ?? '', ['center', 'right'], true)) {
                $keep['text-align'] = $props['text-align'];
            }
            // Tombol Indent lama memakai padding-left: dijadikan margin-left
            $left = static::lengthToCm($props['margin-left'] ?? null) + static::lengthToCm($props['padding-left'] ?? null);
            $right = static::lengthToCm($props['margin-right'] ?? null) + static::lengthToCm($props['padding-right'] ?? null);
            $indent = static::lengthToCm($props['text-indent'] ?? null);
            if (($left = min(8, max(0, $left))) > 0 && $tag !== 'li') {
                $keep['margin-left'] = static::formatCm($left);
            }
            if (($right = min(8, max(0, $right))) > 0 && $tag !== 'li') {
                $keep['margin-right'] = static::formatCm($right);
            }
            if (($indent = min(4, max(-4, $indent))) != 0) {
                $keep['text-indent'] = static::formatCm($indent);
            }
        } elseif ($tag === 'ol' || $tag === 'ul') {
            if (preg_match('~^[a-z-]+$~', $props['list-style-type'] ?? '')) {
                $keep['list-style-type'] = $props['list-style-type'];
            }
        } elseif (! in_array($tag, ['table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'col', 'colgroup', 'img'], true)) {
            // Format huruf: hanya tebal / miring / garis bawah / coret (ukuran, jenis huruf, warna, stabilo dibuang)
            if (in_array($props['font-weight'] ?? '', ['bold', 'bolder', '600', '700', '800', '900'], true)) {
                $keep['font-weight'] = 'bold';
            }
            if (($props['font-style'] ?? '') === 'italic') {
                $keep['font-style'] = 'italic';
            }
            $decoration = array_values(array_intersect(['underline', 'line-through'], preg_split('~\s+~', $props['text-decoration'] ?? '')));
            if ($decoration) {
                $keep['text-decoration'] = implode(' ', $decoration);
            }
        }

        return implode(' ', array_map(fn ($name, $value) => "{$name}: {$value};", array_keys($keep), $keep));
    }

    /** Panjang CSS → cm, dibulatkan ke 0,25 cm (satuan tak dikenal / persen = 0). */
    private static function lengthToCm(?string $value): float
    {
        if ($value === null || ! preg_match('~^(-?\d*\.?\d+)\s*(cm|mm|px|pt|em|rem|in)?$~', trim($value), $m)) {
            return 0.0;
        }
        $number = (float) $m[1];
        $cm = match ($m[2] ?? 'px') {
            'cm' => $number,
            'mm' => $number / 10,
            'pt' => $number / 28.3465,
            'em', 'rem' => $number * 11 / 28.3465, // 1em = 11pt (ukuran huruf dokumen)
            'in' => $number * 2.54,
            default => $number / 37.7953, // px
        };

        return round($cm * 4) / 4;
    }

    private static function formatCm(float $cm): string
    {
        return rtrim(rtrim(number_format($cm, 2, '.', ''), '0'), '.').'cm';
    }

    /** Pecah paragraf pada <br> beruntun (dua atau lebih) menjadi beberapa paragraf dengan atribut yang sama. */
    private static function splitDoubleBreaks(\DOMElement $p): void
    {
        $segments = [[]];
        $pending = [];
        foreach (iterator_to_array($p->childNodes) as $node) {
            if ($node instanceof \DOMElement && $node->nodeName === 'br') {
                $pending[] = $node;

                continue;
            }
            if ($node instanceof \DOMText && trim($node->nodeValue) === '' && $pending !== []) {
                continue;
            }
            if (count($pending) >= 2) {
                $segments[] = [];
            } elseif (count($pending) === 1) {
                $segments[count($segments) - 1][] = $pending[0];
            }
            $pending = [];
            $segments[count($segments) - 1][] = $node;
        }
        if (count($segments) < 2) {
            return;
        }

        foreach ($segments as $nodes) {
            $paragraph = $p->cloneNode(false);
            foreach ($nodes as $node) {
                $paragraph->appendChild($node);
            }
            $p->parentNode->insertBefore($paragraph, $p);
        }
        $p->parentNode->removeChild($p);
    }

    /** Buang spasi & <br> di awal / akhir blok. */
    private static function trimBlock(\DOMElement $block): void
    {
        foreach (['firstChild', 'lastChild'] as $edge) {
            while ($node = $block->{$edge}) {
                if ($node instanceof \DOMElement && $node->nodeName === 'br') {
                    $block->removeChild($node);
                } elseif ($node instanceof \DOMText && trim($node->nodeValue) === '') {
                    $block->removeChild($node);
                } else {
                    if ($node instanceof \DOMText) {
                        $node->nodeValue = $edge === 'firstChild' ? ltrim($node->nodeValue) : rtrim($node->nodeValue);
                    }
                    break;
                }
            }
        }
    }

    private static function isEmptyNode(\DOMNode $node): bool
    {
        if ($node instanceof \DOMElement && ($node->getElementsByTagName('img')->length || $node->getElementsByTagName('table')->length || $node->getElementsByTagName('hr')->length)) {
            return false;
        }

        return trim(str_replace("\u{00A0}", ' ', $node->textContent ?? '')) === '';
    }

    /** Paragraf kosong tingkat atas: dibuang di awal/akhir & di sekitar daftar/tabel; beruntun disisakan satu (&nbsp;). */
    private static function tidyBlankParagraphs(\DOMElement $root, int $maxBlank = 1): void
    {
        $blocks = array_values(array_filter(iterator_to_array($root->childNodes), function (\DOMNode $node) use ($root) {
            if ($node instanceof \DOMText && trim($node->nodeValue) === '') {
                $root->removeChild($node);

                return false;
            }

            return true;
        }));
        $isBlank = fn ($node) => $node instanceof \DOMElement && $node->nodeName === 'p' && static::isEmptyNode($node);
        $isBlock = fn ($node) => $node instanceof \DOMElement && in_array($node->nodeName, ['ol', 'ul', 'table'], true);

        foreach ($blocks as $index => $node) {
            if (! $isBlank($node)) {
                continue;
            }
            // Blok berisi terdekat sebelum & sesudah paragraf kosong ini
            $prev = null;
            for ($i = $index - 1; $i >= 0; $i--) {
                if ($blocks[$i]->parentNode && ! $isBlank($blocks[$i])) {
                    $prev = $blocks[$i];
                    break;
                }
            }
            $remaining = array_values(array_filter(array_slice($blocks, $index + 1), fn ($n) => ! $isBlank($n)));
            $next = $remaining[0] ?? null;
            // Baris kosong beruntun yang sudah dipertahankan tepat sebelum paragraf ini
            $run = 0;
            for ($i = $index - 1; $i >= 0 && $isBlank($blocks[$i]); $i--) {
                $run += $blocks[$i]->parentNode ? 1 : 0;
            }
            $aroundBlock = $maxBlank <= 1 && ($isBlock($prev) || $isBlock($next));
            if ($prev === null || $next === null || $run >= $maxBlank || $aroundBlock) {
                $root->removeChild($node);

                continue;
            }
            // Pemisah: paragraf kosong polos berisi &nbsp; (tampil satu baris kosong)
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }
            foreach (iterator_to_array($node->attributes) as $attribute) {
                $node->removeAttribute($attribute->nodeName);
            }
            $node->appendChild($node->ownerDocument->createTextNode("\u{00A0}"));
        }
    }

    /** Teks / elemen inline di tingkat atas (mis. sisa <div> yang dilepas) dibungkus paragraf. */
    private static function wrapLooseInline(\DOMElement $root): void
    {
        $blocks = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'table', 'blockquote', 'pre', 'hr'];
        $run = null;
        foreach (iterator_to_array($root->childNodes) as $node) {
            $inline = ($node instanceof \DOMText && trim($node->nodeValue) !== '')
                || ($node instanceof \DOMElement && ! in_array($node->nodeName, $blocks, true));
            if (! $inline) {
                if ($run && $node instanceof \DOMText) {
                    $run->appendChild($node); // spasi di antara elemen inline
                } else {
                    $run = null;
                }

                continue;
            }
            if (! $run) {
                $run = $root->ownerDocument->createElement('p');
                $root->insertBefore($run, $node);
            }
            $run->appendChild($node);
        }
    }

    private static function unwrap(\DOMElement $el): void
    {
        while ($el->firstChild) {
            $el->parentNode->insertBefore($el->firstChild, $el);
        }
        $el->parentNode->removeChild($el);
    }

    private static function renameElement(\DOMElement $el, string $tag): \DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $new->setAttribute($attribute->nodeName, $attribute->nodeValue);
        }
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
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
            'p[style]', 'div[style]', 'br', 'hr', 'span[style|class]', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup',
            'h1[style]', 'h2[style]', 'h3[style]', 'h4[style]', 'blockquote', 'pre', 'code',
            'ul[style]', 'ol[style|start|class]', 'li[style]', 'a[href|class|title]', ...($images ? ['img[src|alt|width|height|style]'] : []),
            'table[style|border]', 'caption', 'colgroup', 'col[style|span]', 'thead', 'tbody', 'tfoot',
            'tr[style]', 'th[style|colspan|rowspan]', 'td[style|colspan|rowspan]',
        ]));
        $config->set('CSS.AllowedProperties', [
            'text-align', 'color', 'background-color', 'font-size', 'font-family', 'font-weight', 'font-style', 'text-decoration',
            'width', 'height', 'border', 'border-collapse', 'border-color', 'border-style', 'border-width',
            'padding', 'padding-left', 'padding-right', 'margin-left', 'margin-right', 'vertical-align', 'list-style-type',
            'text-indent', // indent baris pertama / hanging dari penggaris editor
        ]);
        // ams-fs: ukuran huruf yang dipilih lewat editor (lihat templateFont)
        // ams-continue: daftar bernomor yang melanjutkan nomor daftar sebelumnya (penomoran ala Word di editor)
        $config->set('Attr.AllowedClasses', [self::MENTION_CLASS, 'ams-continue', self::FONT_SIZE_CLASS]);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);

        return self::$purifiers[(int) $images] = new HTMLPurifier($config);
    }
}
