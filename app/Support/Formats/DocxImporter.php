<?php

namespace App\Support\Formats;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Baca berkas Word (.docx) menjadi bahan edit format: teks, gaya huruf, paragraf, daftar bernomor, tabel (lebar, garis, warna,
 * sel gabungan), gambar, kop & kaki halaman, serta ukuran kertas dan margin. Kode {{kunci}} pada teks menjadi kotak data, dan
 * label yang dikenali (mis. "Obyek Pemeriksaan :") otomatis diisi kotak datanya.
 */
class DocxImporter
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const MAX_PART = 40 * 1024 * 1024;

    private ZipArchive $zip;

    /** @var array<string, array{based: ?string, p: array, r: array, table: array}> */
    private array $styles = [];

    private array $defaultRun = [];

    private array $defaultParagraph = [];

    private ?string $defaultStyle = null;

    /** @var array<string, array<int, array>> numId => level => [fmt, text, start, left, hanging] */
    private array $numbering = [];

    /** @var array<string, array<int, int>> */
    private array $counters = [];

    /** @var array<string, string> rel id => target (bagian yang sedang dibaca) */
    private array $rels = [];

    private string $part = 'word/document.xml';

    private DOMXPath $xpath;

    private float $leftMargin = 0;

    /** @param callable(string $bytes, string $extension): ?string $storeImage mengembalikan URL gambar tersimpan */
    public function __construct(private FormatType $type, private $storeImage) {}

    /** @return array{settings: array, header: string, footer: string, body: string, fields: int} */
    public function import(string $path): array
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($path) !== true) {
            throw new RuntimeException('Berkas Word tidak dapat dibuka.');
        }
        try {
            $total = 0;
            for ($i = 0; $i < $this->zip->numFiles; $i++) {
                $total += $this->zip->statIndex($i)['size'];
            }
            if ($total > 200 * 1024 * 1024 || $this->zip->locateName('word/document.xml') === false) {
                throw new RuntimeException('Berkas bukan dokumen Word (.docx) yang dapat dibaca.');
            }
            $this->readStyles();
            $this->readNumbering();

            return $this->readDocument();
        } finally {
            $this->zip->close();
        }
    }

    private function readDocument(): array
    {
        $doc = $this->load('word/document.xml');
        $body = $this->xpath->query('/w:document/w:body')->item(0);
        $sections = iterator_to_array($this->xpath->query('.//w:sectPr', $body), false);
        $section = end($sections) ?: null;
        $settings = $this->type->defaults();
        unset($settings['parts']);
        $refs = ['header' => null, 'footer' => null];
        $titlePage = false;
        if ($section) {
            $settings = $this->pageSettings($section, $settings);
            $this->leftMargin = $settings['margin']['left'];
            $titlePage = $this->xpath->query('./w:titlePg', $section)->length > 0;
            foreach (['header', 'footer'] as $kind) {
                foreach ([$titlePage ? 'first' : 'default', 'default', 'first'] as $wanted) {
                    $ref = $this->xpath->query("./w:{$kind}Reference[@w:type='{$wanted}']", $section)->item(0);
                    if ($ref && ! $refs[$kind]) {
                        $refs[$kind] = $this->rels[$ref->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')] ?? null;
                    }
                }
            }
        }
        $html = $this->blocks($body);
        $out = ['header' => '', 'footer' => ''];
        foreach ($refs as $kind => $target) {
            if ($target && $this->zip->locateName("word/{$target}") !== false) {
                $this->load("word/{$target}");
                $out[$kind] = $this->blocks($this->xpath->document->documentElement);
                if (trim(strip_tags($out[$kind])) === '' && ! str_contains($out[$kind], '<img')) {
                    $out[$kind] = '';
                }
            }
        }
        $settings['header'] = $out['header'] === '' ? 'none' : ($titlePage ? 'first' : 'all');
        [$font, $size] = [$this->defaultRun['font'] ?? null, $this->defaultRun['size'] ?? null];
        if ($font && isset(PageSetup::FONTS[$font])) {
            $settings['font'] = $font;
        }
        if ($size) {
            $settings['size'] = $size;
        }
        $settings['line'] = 1.15;

        $count = 0;
        foreach (['header' => $out['header'], 'footer' => $out['footer'], 'body' => $html] as $name => $content) {
            [$out[$name], $added] = $this->placeFields(Sanitizer::clean($content));
            $count += $added;
        }

        return ['settings' => PageSetup::clean($settings, $this->type), 'header' => $out['header'], 'footer' => $out['footer'], 'body' => $out['body'], 'fields' => $count];
    }

    private function load(string $name): DOMDocument
    {
        $index = $this->zip->locateName($name);
        if ($index === false || $this->zip->statIndex($index)['size'] > self::MAX_PART) {
            throw new RuntimeException('Isi berkas Word terlalu besar atau rusak.');
        }
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $ok = $doc->loadXML((string) $this->zip->getFromName($name), LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $ok || $doc->doctype) {
            throw new RuntimeException('Isi berkas Word rusak.');
        }
        $this->part = $name;
        $this->xpath = new DOMXPath($doc);
        foreach (['w' => self::W, 'r' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
            'wp' => 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing', 'v' => 'urn:schemas-microsoft-com:vml', 'mc' => 'http://schemas.openxmlformats.org/markup-compatibility/2006',
            'rel' => 'http://schemas.openxmlformats.org/package/2006/relationships'] as $prefix => $uri) {
            $this->xpath->registerNamespace($prefix, $uri);
        }
        $this->rels = [];
        $relName = dirname($name).'/_rels/'.basename($name).'.rels';
        if ($this->zip->locateName($relName) !== false) {
            $rels = new DOMDocument;
            if (@$rels->loadXML((string) $this->zip->getFromName($relName), LIBXML_NONET)) {
                foreach ($rels->getElementsByTagName('Relationship') as $rel) {
                    if ($rel->getAttribute('TargetMode') !== 'External') {
                        $this->rels[$rel->getAttribute('Id')] = ltrim(str_replace('/word/', '', $rel->getAttribute('Target')), '/');
                    }
                }
            }
        }

        return $doc;
    }

    private function attr(?DOMElement $el, string $name): ?string
    {
        return $el && $el->hasAttributeNS(self::W, $name) ? $el->getAttributeNS(self::W, $name) : null;
    }

    private function child(?DOMElement $el, string $name): ?DOMElement
    {
        if ($el) {
            foreach ($el->childNodes as $node) {
                if ($node instanceof DOMElement && $node->namespaceURI === self::W && $node->localName === $name) {
                    return $node;
                }
            }
        }

        return null;
    }

    /** Twip (1/1440 inci) → mm */
    private function mm(string|int|float|null $twips): float
    {
        return round((float) $twips / 1440 * 25.4, 2);
    }

    private function pageSettings(DOMElement $section, array $settings): array
    {
        $size = $this->child($section, 'pgSz');
        if ($size) {
            $width = $this->mm($this->attr($size, 'w'));
            $height = $this->mm($this->attr($size, 'h'));
            $settings['orientation'] = $width > $height ? 'landscape' : 'portrait';
            [$short, $long] = [min($width, $height), max($width, $height)];
            $settings['paper'] = collect(PageSetup::PAPERS)->sortBy(fn ($paper) => abs($paper[0] - $short) + abs($paper[1] - $long))->keys()->first();
        }
        $margin = $this->child($section, 'pgMar');
        if ($margin) {
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                $settings['margin'][$side] = abs($this->mm($this->attr($margin, $side)));
            }
            $settings['header_top'] = $this->mm($this->attr($margin, 'header'));
            $settings['footer_bottom'] = $this->mm($this->attr($margin, 'footer'));
        }

        return $settings;
    }

    private function readStyles(): void
    {
        if ($this->zip->locateName('word/styles.xml') === false) {
            return;
        }
        $this->load('word/styles.xml');
        $defaults = $this->xpath->query('/w:styles/w:docDefaults')->item(0);
        if ($defaults) {
            $this->defaultRun = $this->runProps($this->xpath->query('./w:rPrDefault/w:rPr', $defaults)->item(0));
            $this->defaultParagraph = $this->paragraphProps($this->xpath->query('./w:pPrDefault/w:pPr', $defaults)->item(0));
        }
        foreach ($this->xpath->query('/w:styles/w:style') as $style) {
            $id = $this->attr($style, 'styleId');
            $this->styles[$id] = [
                'based' => $this->attr($this->child($style, 'basedOn'), 'val'),
                'p' => $this->paragraphProps($this->child($style, 'pPr')),
                'r' => $this->runProps($this->child($style, 'rPr')),
                'table' => $this->tableProps($this->child($style, 'tblPr')),
            ];
            if ($this->attr($style, 'type') === 'paragraph' && $this->attr($style, 'default') === '1') {
                $this->defaultStyle = $id;
            }
        }
        $normal = $this->style($this->defaultStyle, 'r');
        $this->defaultRun = array_merge($this->defaultRun, $normal);
    }

    private function style(?string $id, string $kind, int $depth = 0): array
    {
        $style = $id !== null ? ($this->styles[$id] ?? null) : null;
        if (! $style || $depth > 12) {
            return [];
        }

        return array_merge($this->style($style['based'], $kind, $depth + 1), $style[$kind]);
    }

    private function readNumbering(): void
    {
        if ($this->zip->locateName('word/numbering.xml') === false) {
            return;
        }
        $this->load('word/numbering.xml');
        $abstract = [];
        foreach ($this->xpath->query('/w:numbering/w:abstractNum') as $node) {
            foreach ($this->xpath->query('./w:lvl', $node) as $level) {
                $indent = $this->xpath->query('./w:pPr/w:ind', $level)->item(0);
                $abstract[$this->attr($node, 'abstractNumId')][(int) $this->attr($level, 'ilvl')] = [
                    'format' => $this->attr($this->child($level, 'numFmt'), 'val') ?? 'decimal',
                    'text' => $this->attr($this->child($level, 'lvlText'), 'val') ?? '%1.',
                    'start' => (int) ($this->attr($this->child($level, 'start'), 'val') ?? 1),
                    'left' => $this->mm($this->attr($indent, 'left') ?? $this->attr($indent, 'start') ?? 720),
                    'hanging' => $this->mm($this->attr($indent, 'hanging') ?? 360),
                ];
            }
        }
        foreach ($this->xpath->query('/w:numbering/w:num') as $node) {
            $this->numbering[$this->attr($node, 'numId')] = $abstract[$this->attr($this->child($node, 'abstractNumId'), 'val')] ?? [];
        }
    }

    private function flag(?DOMElement $parent, string $name): ?bool
    {
        $el = $this->child($parent, $name);

        return $el ? ! in_array($this->attr($el, 'val'), ['0', 'false', 'none', 'off'], true) : null;
    }

    private function runProps(?DOMElement $rPr): array
    {
        if (! $rPr) {
            return [];
        }
        $color = $this->attr($this->child($rPr, 'color'), 'val');
        $fonts = $this->child($rPr, 'rFonts');
        $size = $this->attr($this->child($rPr, 'sz'), 'val');
        $highlight = $this->attr($this->child($rPr, 'highlight'), 'val');
        $shade = $this->attr($this->child($rPr, 'shd'), 'fill');
        $underline = $this->attr($this->child($rPr, 'u'), 'val');

        return array_filter([
            'bold' => $this->flag($rPr, 'b'),
            'italic' => $this->flag($rPr, 'i'),
            'underline' => $this->child($rPr, 'u') ? $underline !== 'none' : null,
            'strike' => $this->flag($rPr, 'strike'),
            'caps' => $this->flag($rPr, 'caps'),
            'color' => $color && preg_match('~^[0-9A-Fa-f]{6}$~', $color) ? '#'.strtolower($color) : null,
            'font' => $this->attr($fonts, 'ascii') ?? $this->attr($fonts, 'hAnsi'),
            'size' => is_numeric($size) ? $size / 2 : null,
            'background' => $highlight && $highlight !== 'none' ? ['darkYellow' => '#808000', 'lightGray' => '#d3d3d3', 'darkGray' => '#a9a9a9'][$highlight] ?? strtolower($highlight)
                : ($shade && preg_match('~^[0-9A-Fa-f]{6}$~', $shade) ? '#'.strtolower($shade) : null),
            'vertical' => $this->attr($this->child($rPr, 'vertAlign'), 'val'),
            'hidden' => $this->flag($rPr, 'vanish'),
        ], fn ($value) => $value !== null);
    }

    private function paragraphProps(?DOMElement $pPr): array
    {
        if (! $pPr) {
            return [];
        }
        $indent = $this->child($pPr, 'ind');
        $spacing = $this->child($pPr, 'spacing');
        $number = $this->child($pPr, 'numPr');
        $line = $this->attr($spacing, 'line');
        $rule = $this->attr($spacing, 'lineRule') ?? 'auto';
        $shade = $this->attr($this->child($pPr, 'shd'), 'fill');

        return array_filter([
            'align' => ['center' => 'center', 'right' => 'right', 'end' => 'right', 'both' => 'justify', 'distribute' => 'justify', 'left' => 'left', 'start' => 'left'][$this->attr($this->child($pPr, 'jc'), 'val')] ?? null,
            'left' => $indent ? ($this->attr($indent, 'left') ?? $this->attr($indent, 'start')) : null,
            'right' => $indent ? ($this->attr($indent, 'right') ?? $this->attr($indent, 'end')) : null,
            'first' => $indent ? ($this->attr($indent, 'firstLine') ?? ($this->attr($indent, 'hanging') !== null ? '-'.$this->attr($indent, 'hanging') : null)) : null,
            'before' => $this->attr($spacing, 'before'),
            'after' => $this->attr($spacing, 'after'),
            'line' => $line !== null ? ($rule === 'auto' ? round($line / 240 * 1.15, 2) : round($line / 20, 2).'pt') : null,
            'num' => $number ? $this->attr($this->child($number, 'numId'), 'val') : null,
            'level' => $number ? (int) ($this->attr($this->child($number, 'ilvl'), 'val') ?? 0) : null,
            'break' => $this->flag($pPr, 'pageBreakBefore') ?: null,
            'background' => $shade && preg_match('~^[0-9A-Fa-f]{6}$~', $shade) ? '#'.strtolower($shade) : null,
            'border' => $this->borders($this->child($pPr, 'pBdr')) ?: null,
        ], fn ($value) => $value !== null);
    }

    /** @return array<string, string> sisi => gaya garis CSS */
    private function borders(?DOMElement $el): array
    {
        $out = [];
        if ($el) {
            foreach ($el->childNodes as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }
                $side = ['start' => 'left', 'end' => 'right'][$node->localName] ?? $node->localName;
                $style = $this->attr($node, 'val');
                $color = $this->attr($node, 'color');
                $out[$side] = in_array($style, [null, 'nil', 'none'], true) ? 'none'
                    : max(0.5, round((int) ($this->attr($node, 'sz') ?? 4) / 8, 2)).'pt '.(['double' => 'double', 'dashed' => 'dashed', 'dotted' => 'dotted'][$style] ?? 'solid').' '
                        .($color && preg_match('~^[0-9A-Fa-f]{6}$~', $color) ? '#'.strtolower($color) : '#000000');
            }
        }

        return $out;
    }

    private function tableProps(?DOMElement $tblPr): array
    {
        if (! $tblPr) {
            return [];
        }
        $cell = $this->child($tblPr, 'tblCellMar');

        return array_filter([
            'borders' => $this->borders($this->child($tblPr, 'tblBorders')) ?: null,
            'padding' => $cell ? collect(['top', 'right', 'bottom', 'left'])->map(fn ($side) => $this->mm($this->attr($this->child($cell, $side) ?? $this->child($cell, ['left' => 'start', 'right' => 'end'][$side] ?? $side), 'w') ?? (in_array($side, ['left', 'right'], true) ? 108 : 0)))->all() : null,
        ], fn ($value) => $value !== null);
    }

    private function blocks(DOMElement $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement || $node->namespaceURI !== self::W) {
                continue;
            }
            $html .= match ($node->localName) {
                'p' => $this->paragraph($node),
                'tbl' => $this->table($node),
                'sdt' => ($content = $this->child($node, 'sdtContent')) ? $this->blocks($content) : '',
                'ins', 'smartTag', 'customXml' => $this->blocks($node),
                default => '',
            };
        }

        return $html;
    }

    private function css(array $rules): string
    {
        return collect($rules)->filter(fn ($value) => $value !== null && $value !== '')->map(fn ($value, $name) => "{$name}: {$value}")->implode('; ');
    }

    private function paragraph(DOMElement $p): string
    {
        $pPr = $this->child($p, 'pPr');
        $styleId = $this->attr($this->child($pPr, 'pStyle'), 'val') ?? $this->defaultStyle;
        $props = array_merge($this->defaultParagraph, $this->style($styleId, 'p'), $this->paragraphProps($pPr));
        $base = array_merge($this->style($styleId, 'r'));
        $marker = '';
        if (! empty($props['num']) && $props['num'] !== '0' && ($level = $this->numbering[$props['num']][$props['level'] ?? 0] ?? null)) {
            $marker = $this->marker($props['num'], $props['level'] ?? 0);
            $own = $this->paragraphProps($pPr);
            $props['left'] = $own['left'] ?? $level['left'] / 25.4 * 1440;
            $props['first'] = $own['first'] ?? -$level['hanging'] / 25.4 * 1440;
        }
        $content = $this->runs($p, $base);
        if ($marker !== '') {
            $width = max(3, abs($this->mm($props['first'] ?? -360)));
            $run = array_merge($this->defaultRun, $base);
            $content = '<span style="'.e($this->css(['display' => 'inline-block', 'width' => $width.'mm', 'text-indent' => '0', 'font-weight' => ! empty($run['bold']) ? '700' : null])).'">'.e($marker).'</span>'.$content;
        }
        $border = $props['border'] ?? [];
        $style = $this->css([
            'text-align' => ($props['align'] ?? 'left') !== 'left' ? $props['align'] : null,
            'margin-left' => ! empty($props['left']) ? $this->mm($props['left']).'mm' : null,
            'margin-right' => ! empty($props['right']) ? $this->mm($props['right']).'mm' : null,
            'text-indent' => ! empty($props['first']) ? $this->mm($props['first']).'mm' : null,
            'margin-top' => ! empty($props['before']) ? round($props['before'] / 20, 1).'pt' : null,
            'margin-bottom' => ! empty($props['after']) ? round($props['after'] / 20, 1).'pt' : null,
            'line-height' => $props['line'] ?? null,
            'background-color' => $props['background'] ?? null,
            'border-top' => $border['top'] ?? null,
            'border-bottom' => $border['bottom'] ?? null,
            'border-left' => $border['left'] ?? null,
            'border-right' => $border['right'] ?? null,
        ]);
        $breaks = substr_count($content, '<!--page-->') > 0 || ! empty($props['break']);
        $content = str_replace('<!--page-->', '', $content);
        $html = '<p'.($style !== '' ? ' style="'.e($style).'"' : '').($breaks && $content !== '' ? ' class="doc-break"' : '').'>'.($content !== '' ? $content : '&nbsp;').'</p>';

        return $html;
    }

    private function marker(string $num, int $level): string
    {
        $levels = $this->numbering[$num];
        $this->counters[$num] ??= [];
        $this->counters[$num][$level] = ($this->counters[$num][$level] ?? ($levels[$level]['start'] - 1)) + 1;
        foreach (array_keys($this->counters[$num]) as $deeper) {
            if ($deeper > $level) {
                unset($this->counters[$num][$deeper]);
            }
        }
        if ($levels[$level]['format'] === 'bullet') {
            return '•';
        }

        return preg_replace_callback('~%(\d)~', function ($m) use ($num, $levels) {
            $index = (int) $m[1] - 1;
            $value = $this->counters[$num][$index] ?? ($levels[$index]['start'] ?? 1);

            return $this->number($value, $levels[$index]['format'] ?? 'decimal');
        }, $levels[$level]['text']);
    }

    private function number(int $value, string $format): string
    {
        $letters = function (int $n): string {
            $text = '';
            for (; $n > 0; $n = intdiv($n - 1, 26)) {
                $text = chr(97 + ($n - 1) % 26).$text;
            }

            return $text;
        };
        $roman = function (int $n): string {
            $text = '';
            foreach (['m' => 1000, 'cm' => 900, 'd' => 500, 'cd' => 400, 'c' => 100, 'xc' => 90, 'l' => 50, 'xl' => 40, 'x' => 10, 'ix' => 9, 'v' => 5, 'iv' => 4, 'i' => 1] as $symbol => $amount) {
                while ($n >= $amount) {
                    $text .= $symbol;
                    $n -= $amount;
                }
            }

            return $text;
        };

        return match ($format) {
            'lowerLetter' => $letters($value),
            'upperLetter' => strtoupper($letters($value)),
            'lowerRoman' => $roman($value),
            'upperRoman' => strtoupper($roman($value)),
            'decimalZero' => str_pad((string) $value, 2, '0', STR_PAD_LEFT),
            'none' => '',
            default => (string) $value,
        };
    }

    private function runs(DOMElement $parent, array $base): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $html .= match ($node->localName) {
                'r' => $this->run($node, $base),
                'hyperlink', 'ins', 'smartTag', 'fldSimple', 'customXml' => $this->runs($node, $base),
                'sdt' => ($content = $this->child($node, 'sdtContent')) ? $this->runs($content, $base) : '',
                default => '',
            };
        }

        return $html;
    }

    private function run(DOMElement $run, array $base): string
    {
        $rPr = $this->child($run, 'rPr');
        $props = array_merge($this->defaultRun, $base, $this->style($this->attr($this->child($rPr, 'rStyle'), 'val'), 'r'), $this->runProps($rPr));
        if (! empty($props['hidden'])) {
            return '';
        }
        $text = '';
        $html = '';
        $flush = function () use (&$text, &$html, $props) {
            if ($text !== '') {
                $html .= $this->styled($text, $props);
                $text = '';
            }
        };
        foreach ($run->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            switch ($node->localName) {
                case 't':
                    // Spasi beruntun dipertahankan
                    $text .= preg_replace('~ (?= )~', "\u{00A0}", $node->textContent);
                    break;
                case 'noBreakHyphen':
                    $text .= '-';
                    break;
                case 'tab':
                    $flush();
                    $html .= '<span style="display: inline-block; width: 12.7mm">&nbsp;</span>';
                    break;
                case 'br':
                    $flush();
                    $html .= $this->attr($node, 'type') === 'page' ? '<!--page-->' : '<br>';
                    break;
                case 'cr':
                    $flush();
                    $html .= '<br>';
                    break;
                case 'sym':
                    $text .= '•';
                    break;
                case 'drawing':
                case 'pict':
                case 'AlternateContent':
                    $flush();
                    $html .= $this->drawing($node);
                    break;
                case 'instrText':
                    $field = strtoupper(trim($node->textContent));
                    if (preg_match('~^(PAGE|NUMPAGES)\b~', $field, $m)) {
                        $flush();
                        $html .= '{{'.($m[1] === 'PAGE' ? 'halaman' : 'total_halaman').'}}';
                    }
                    break;
            }
        }
        $flush();

        // Nilai lama kolom PAGE / NUMPAGES (hasil hitungan Word) tidak ikut
        return $this->insidePageField($run) ? '' : $html;
    }

    /** Teks hasil kolom (antara "separate" dan "end") milik PAGE / NUMPAGES. */
    private function insidePageField(DOMElement $run): bool
    {
        if ($this->xpath->query('./w:t', $run)->length === 0) {
            return false;
        }
        $instruction = '';
        $inside = false;
        for ($node = $run->previousSibling; $node; $node = $node->previousSibling) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            foreach ($this->xpath->query('.//w:fldChar', $node) as $char) {
                $type = $this->attr($char, 'fldCharType');
                if ($type === 'end' || ($type === 'begin' && ! $inside)) {
                    return false;
                }
                if ($type === 'separate') {
                    $inside = true;
                }
                if ($type === 'begin') {
                    return preg_match('~^\s*(PAGE|NUMPAGES)\b~i', $instruction) === 1;
                }
            }
            foreach ($this->xpath->query('.//w:instrText', $node) as $text) {
                $instruction = $text->textContent.$instruction;
            }
        }

        return false;
    }

    private function styled(string $text, array $props): string
    {
        $style = $this->css([
            'font-family' => ! empty($props['font']) && ($props['font'] !== ($this->defaultRun['font'] ?? null)) ? "'".preg_replace('~[^\w \-]~', '', $props['font'])."'" : null,
            'font-size' => ! empty($props['size']) && $props['size'] !== ($this->defaultRun['size'] ?? null) ? $props['size'].'pt' : null,
            'color' => isset($props['color']) && $props['color'] !== '#000000' ? $props['color'] : null,
            'background-color' => $props['background'] ?? null,
            'text-transform' => ! empty($props['caps']) ? 'uppercase' : null,
        ]);
        $html = e($text);
        foreach (['bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strike' => 's'] as $key => $tag) {
            $html = ! empty($props[$key]) ? "<{$tag}>{$html}</{$tag}>" : $html;
        }
        if (in_array($props['vertical'] ?? null, ['superscript', 'subscript'], true)) {
            $tag = $props['vertical'] === 'superscript' ? 'sup' : 'sub';
            $html = "<{$tag}>{$html}</{$tag}>";
        }

        return $style !== '' ? '<span style="'.e($style).'">'.$html.'</span>' : $html;
    }

    private function drawing(DOMElement $node): string
    {
        $html = '';
        $fallbackSkip = $node->localName === 'AlternateContent' ? './mc:Choice' : '.';
        foreach ($this->xpath->query($fallbackSkip, $node) as $scope) {
            foreach ($this->xpath->query('.//a:blip[@r:embed] | .//v:imagedata[@r:id]', $scope) as $blip) {
                $rel = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', $blip->localName === 'blip' ? 'embed' : 'id');
                $target = $this->rels[$rel] ?? null;
                $bytes = $target ? $this->zip->getFromName("word/{$target}") : false;
                $extension = strtolower(pathinfo((string) $target, PATHINFO_EXTENSION));
                if ($bytes === false || ! in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) || ! ($url = ($this->storeImage)($bytes, $extension))) {
                    continue;
                }
                $extent = $this->xpath->query('ancestor::w:drawing//wp:extent', $blip)->item(0);
                $width = $extent instanceof DOMElement ? round((int) $extent->getAttribute('cx') / 36000, 1) : 0;
                $html .= '<img src="'.e($url).'" alt="" style="'.($width ? "width: {$width}mm; " : '').'height: auto'.$this->anchor($blip).'">';
            }
            // Kotak teks: isinya diletakkan setelah gambar
            foreach ($this->xpath->query('.//w:txbxContent', $scope) as $box) {
                $html .= strip_tags($this->blocks($box), '<strong><em><u><s><span><br><img>');
            }
        }

        return $html;
    }

    /** Gambar mengambang di Word: letak mendatarnya dipertahankan. */
    private function anchor(DOMElement $blip): string
    {
        $position = $this->xpath->query('ancestor::wp:anchor/wp:positionH', $blip)->item(0);
        if (! $position instanceof DOMElement) {
            return '';
        }
        $align = trim((string) $this->xpath->evaluate('string(./wp:align)', $position));
        if ($align === 'right' || $align === 'center') {
            return $align === 'right' ? '; float: right' : '; display: block; margin-left: auto; margin-right: auto';
        }
        $offset = (float) $this->xpath->evaluate('string(./wp:posOffset)', $position) / 36000;
        if ($position->getAttribute('relativeFrom') === 'page') {
            $offset -= $this->leftMargin;
        }

        return abs($offset) >= 0.5 ? '; margin-left: '.round($offset, 1).'mm' : '';
    }

    private function table(DOMElement $table): string
    {
        $tblPr = $this->child($table, 'tblPr');
        $props = array_merge($this->style($this->attr($this->child($tblPr, 'tblStyle'), 'val'), 'table'), $this->tableProps($tblPr));
        $borders = $props['borders'] ?? [];
        [$pt, $pr, $pb, $pl] = $props['padding'] ?? [0, 1.9, 0, 1.9];
        $grid = [];
        foreach ($this->xpath->query('./w:tblGrid/w:gridCol', $table) as $col) {
            $grid[] = $this->mm($this->attr($col, 'w'));
        }
        $rows = iterator_to_array($this->xpath->query('./w:tr', $table), false);
        $cells = [];
        foreach ($rows as $r => $row) {
            $c = (int) ($this->attr($this->xpath->query('./w:trPr/w:gridBefore', $row)->item(0), 'val') ?? 0);
            foreach ($this->xpath->query('./w:tc | ./w:sdt/w:sdtContent/w:tc', $row) as $cell) {
                $tcPr = $this->child($cell, 'tcPr');
                $span = max(1, (int) ($this->attr($this->child($tcPr, 'gridSpan'), 'val') ?? 1));
                $merge = $this->child($tcPr, 'vMerge');
                $cells[$r][$c] = ['el' => $cell, 'pr' => $tcPr, 'span' => $span, 'merge' => $merge ? ($this->attr($merge, 'val') ?? 'continue') : null];
                $c += $span;
            }
        }
        $html = '';
        foreach ($rows as $r => $row) {
            $height = $this->xpath->query('./w:trPr/w:trHeight', $row)->item(0);
            $html .= '<tr'.($height ? ' style="height: '.$this->mm($this->attr($height, 'val')).'mm"' : '').'>';
            foreach ($cells[$r] ?? [] as $c => $cell) {
                if ($cell['merge'] === 'continue') {
                    continue;
                }
                $rowspan = 1;
                if ($cell['merge'] === 'restart') {
                    while (($cells[$r + $rowspan][$c]['merge'] ?? null) === 'continue') {
                        $rowspan++;
                    }
                }
                $own = $this->borders($this->child($cell['pr'], 'tcBorders'));
                $fill = $this->attr($this->child($cell['pr'], 'shd'), 'fill');
                $last = $r + $rowspan === count($rows);
                $rules = [
                    'vertical-align' => ['center' => 'middle', 'bottom' => 'bottom'][$this->attr($this->child($cell['pr'], 'vAlign'), 'val')] ?? 'top',
                    'padding' => "{$pt}mm {$pr}mm {$pb}mm {$pl}mm",
                    'background-color' => $fill && preg_match('~^[0-9A-Fa-f]{6}$~', $fill) ? '#'.strtolower($fill) : null,
                    'border-top' => $own['top'] ?? ($r === 0 ? ($borders['top'] ?? 'none') : ($borders['insideH'] ?? 'none')),
                    'border-bottom' => $own['bottom'] ?? ($last ? ($borders['bottom'] ?? 'none') : ($borders['insideH'] ?? 'none')),
                    'border-left' => $own['left'] ?? ($c === 0 ? ($borders['left'] ?? 'none') : ($borders['insideV'] ?? 'none')),
                    'border-right' => $own['right'] ?? ($c + $cell['span'] >= count($grid) ? ($borders['right'] ?? 'none') : ($borders['insideV'] ?? 'none')),
                ];
                $html .= '<td'.($cell['span'] > 1 ? ' colspan="'.$cell['span'].'"' : '').($rowspan > 1 ? ' rowspan="'.$rowspan.'"' : '').' style="'.e($this->css($rules)).'">'.$this->blocks($cell['el']).'</td>';
            }
            $html .= '</tr>';
        }
        $width = array_sum($grid);
        $indent = $this->mm($this->attr($this->child($tblPr, 'tblInd'), 'w'));
        $align = $this->attr($this->child($tblPr, 'jc'), 'val');
        $style = $this->css([
            'border-collapse' => 'collapse', 'table-layout' => 'fixed',
            'width' => $width > 0 ? $width.'mm' : '100%',
            'margin-left' => $align === 'center' ? 'auto' : ($align === 'right' || $align === 'end' ? 'auto' : ($indent != 0 ? $indent.'mm' : null)),
            'margin-right' => $align === 'center' ? 'auto' : null,
        ]);
        $columns = collect($grid)->map(fn ($w) => '<col style="width: '.$w.'mm">')->implode('');

        return '<table class="fmt-import" style="'.e($style).'"><colgroup>'.$columns.'</colgroup><tbody>'.$html.'</tbody></table>';
    }

    /** @return array{0: string, 1: int} HTML dengan kotak data, jumlah kotak yang terpasang */
    private function placeFields(string $html): array
    {
        if ($html === '') {
            return ['', 0];
        }
        // Kode {{kunci}} dapat terpecah ke beberapa potongan gaya di Word: disatukan dahulu
        $html = preg_replace_callback('~\{(?:<[^>]+>)*\{((?:[^{}]|<[^>]+>)*?)\}(?:<[^>]+>)*\}~', fn ($m) => '{{'.trim(html_entity_decode(strip_tags($m[1]))).'}}', $html);
        $html = $this->type->expandShorthand($html);
        $root = Dom::parse($html);
        $aliases = [];
        foreach ($this->type->fields() as $key => $field) {
            foreach ([$field['label'], ...($field['aliases'] ?? [])] as $label) {
                $aliases[$this->plain($label)] ??= $key;
            }
        }
        $used = [];
        $looped = [];
        $place = function (DOMElement $target, string $key) use (&$used) {
            while ($target->firstChild) {
                $target->removeChild($target->firstChild);
            }
            $chip = Dom::parse($this->type->chip($key))->firstChild;
            $target->appendChild($target->ownerDocument->importNode($chip, true));
            $used[$key] = true;
        };
        // Tabel: "Label" | ":" | isi → kotak data pada sel isi (tanpa ":" hanya bila selnya kosong / titik-titik)
        foreach (iterator_to_array($root->getElementsByTagName('tr'), false) as $row) {
            $cells = array_values(array_filter(iterator_to_array($row->childNodes, false), fn ($node) => $node instanceof DOMElement));
            foreach ($cells as $i => $cell) {
                $key = $aliases[$this->plain($cell->textContent)] ?? null;
                if (! $key || isset($used[$key])) {
                    continue;
                }
                $next = $i + 1;
                $colon = isset($cells[$next]) && trim($cells[$next]->textContent) === ':';
                $next += $colon ? 1 : 0;
                // Nama kolom tabel (mis. "Kondisi" di kepala tabel) tidak dianggap label isian
                if (! isset($cells[$next]) || isset($aliases[$this->plain($cells[$next]->textContent)]) || $cells[$next]->getElementsByTagName('img')->length > 0) {
                    continue;
                }
                if ($this->blank($cells[$next]) || ($colon && $row->getElementsByTagName('table')->length === 0)) {
                    $place($cells[$next], $key);
                    // Data yang berulang: barisnya langsung diulang
                    $loop = str_contains($key, '.') ? explode('.', $key)[0] : null;
                    if ($loop && ! isset($looped[$loop])) {
                        $row->setAttribute('data-repeat', $loop);
                        foreach (array_slice($cells, 0, $next) as $label) {
                            $label->setAttribute('data-first-only', '1');
                        }
                        $looped[$loop] = true;
                    }
                }
            }
        }
        // Paragraf: "Label : ........"
        foreach (iterator_to_array($root->getElementsByTagName('p'), false) as $p) {
            if (preg_match('~^\s*([^:]{3,80}?)\s*:\s*(?:[.…_\s\x{00A0}]*|\S*(?:x{3,}|\.{3,}|…|_{3,})\S*)\s*$~iu', $p->textContent, $m) && ($key = $aliases[$this->plain($m[1])] ?? null) && ! isset($used[$key])
                && $p->getElementsByTagName('img')->length === 0) {
                $style = $p->getAttribute('style');
                $label = rtrim($m[1]);
                $block = $this->type->fields()[$key]['block'] ?? false;
                $separator = preg_match('~\s:~u', $p->textContent) ? ' : ' : ': ';
                // Gaya huruf (tebal, ukuran, …) mengikuti teks pertama paragraf
                $inner = $p;
                for ($node = $p->firstChild; $node instanceof DOMElement && in_array($node->nodeName, ['span', 'strong', 'em', 'u'], true); $node = $node->firstChild) {
                    $inner = $inner === $p ? $node : $inner;
                }
                $wrapper = $inner !== $p ? $inner->cloneNode(true) : null;
                $p->nodeValue = '';
                $target = $p;
                if ($wrapper) {
                    $p->appendChild($wrapper);
                    for ($target = $wrapper; $target->firstChild instanceof DOMElement; $target = $target->firstChild) {
                        while ($target->firstChild->nextSibling) {
                            $target->removeChild($target->firstChild->nextSibling);
                        }
                    }
                    $target->nodeValue = '';
                }
                $target->appendChild($p->ownerDocument->createTextNode($label.$separator));
                $holder = $p->ownerDocument->createElement($block ? 'div' : 'span');
                $block ? $p->parentNode->insertBefore($holder, $p->nextSibling) : $target->appendChild($holder);
                $place($holder, $key);
                if ($style !== '') {
                    $p->setAttribute('style', $style);
                }
            }
        }
        $out = Dom::inner($root);

        return [$out, substr_count($out, 'data-f="')];
    }

    private function plain(string $text): string
    {
        return trim(preg_replace('~[^a-z0-9]+~', ' ', mb_strtolower(str_replace("\u{00A0}", ' ', $text))));
    }

    private function blank(DOMElement $cell): bool
    {
        return preg_match('~^[\s\x{00A0}.…_:\-–—]*$~u', $cell->textContent) === 1 || preg_match('~^\s*\([^)]{0,80}\)\s*$~u', $cell->textContent) === 1;
    }
}
