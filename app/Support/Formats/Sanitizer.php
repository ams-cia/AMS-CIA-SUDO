<?php

namespace App\Support\Formats;

use DOMComment;
use DOMElement;
use DOMNode;

/**
 * Pembersih isi format: hanya tag, atribut, dan gaya yang aman. Skrip, tautan javascript:, atribut kejadian (onclick, …),
 * serta atribut Alpine (x-…, @…, :…) selalu dibuang — format ditampilkan apa adanya di halaman front end.
 */
final class Sanitizer
{
    private const TAGS = ['a', 'b', 'blockquote', 'br', 'caption', 'col', 'colgroup', 'div', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'mark',
        'ol', 'p', 'pre', 's', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul'];

    /** Dibuang beserta isinya. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'video', 'audio', 'template', 'noscript', 'link', 'meta', 'base', 'title'];

    private const ATTRIBUTES = ['align', 'alt', 'class', 'colspan', 'height', 'href', 'lang', 'rowspan', 'span', 'src', 'start', 'style', 'title', 'type', 'valign', 'value', 'width'];

    /** Atribut data yang dikenali sistem (kotak data, pengulangan, syarat, dan penanda bagian dokumen). */
    private const DATA = '~^data-(f|empty|opt|repeat|break|if|unless|first-only|section|ap-row|ap-field|ap-sign|ap-item|dts-field|dts-kesimpulan|lhp-page|kkp-page)$~';

    private const STYLES = '~^(background-color|background|border(-(top|right|bottom|left))?(-(width|style|color))?|border-collapse|border-spacing|break-(after|before|inside)|caption-side|color|display|flex(-(basis|direction|grow|shrink|wrap))?|align-(items|self|content)|justify-content|gap|column-gap|row-gap|float|clear|font(-(family|size|style|weight|variant|stretch))?|height|left|letter-spacing|line-height|list-style(-(type|position))?|margin(-(top|right|bottom|left))?|max-height|max-width|min-height|min-width|overflow|overflow-wrap|padding(-(top|right|bottom|left))?|position|right|table-layout|text-align(-last)?|text-decoration(-(line|style|color))?|text-indent|text-transform|text-underline-offset|top|bottom|vertical-align|white-space|width|word-break|word-spacing|word-wrap|z-index|opacity)$~';

    public static function clean(?string $html): string
    {
        $html = trim(str_replace("\r\n", "\n", (string) $html));
        if ($html === '') {
            return '';
        }
        $root = Dom::parse($html);
        self::walk($root);

        return trim(Dom::inner($root));
    }

    private static function walk(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMComment || in_array($node->nodeType, [XML_PI_NODE, XML_CDATA_SECTION_NODE], true)) {
                $parent->removeChild($node);

                continue;
            }
            if (! $node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (in_array($tag, self::DROP, true)) {
                $parent->removeChild($node);

                continue;
            }
            self::walk($node);
            if (! in_array($tag, self::TAGS, true)) {
                Dom::unwrap($node);

                continue;
            }
            self::attributes($node);
        }
    }

    private static function attributes(DOMElement $el): void
    {
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            $value = trim($attribute->value);
            $keep = in_array($name, self::ATTRIBUTES, true) || preg_match(self::DATA, $name);
            if ($name === 'style') {
                $value = self::style($value);
                $keep = $value !== '';
            } elseif ($name === 'class') {
                // Kelas penanda editor (mce-…) tidak ikut disimpan
                $value = implode(' ', array_filter(preg_split('~\s+~', $value), fn ($class) => preg_match('~^[A-Za-z][\w-]*$~', $class) && ! str_starts_with($class, 'mce')));
                $keep = $value !== '';
            } elseif ($name === 'src') {
                $keep = self::safeImage($value);
            } elseif ($name === 'href') {
                $keep = preg_match('~^(https?://|mailto:|#)~i', $value) === 1;
            }
            $keep ? $el->setAttribute($attribute->name, $value) : $el->removeAttribute($attribute->name);
        }
        if (strtolower($el->nodeName) === 'img' && ! $el->getAttribute('src')) {
            $el->parentNode->removeChild($el);
        }
    }

    /** Gambar hanya dari aplikasi ini (logo bawaan / unggahan format) atau data gambar. */
    public static function safeImage(string $src): bool
    {
        return preg_match('~^/(images|format-surat/gambar)/[\w./-]+$~', $src) === 1 && ! str_contains($src, '..')
            || preg_match('~^data:image/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$~', $src) === 1;
    }

    private static function style(string $style): string
    {
        $safe = [];
        foreach (explode(';', $style) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $property = strtolower(trim($property));
            $value = trim($value);
            if ($value === '' || ! preg_match(self::STYLES, $property) || preg_match('~url\s*\(|expression|javascript:|[<>{}\\\\]|/\*|@import~i', $value)) {
                continue;
            }
            if ($property === 'position' && preg_match('~fixed|sticky~i', $value)) {
                continue;
            }
            $safe[] = "{$property}: {$value}";
        }

        return implode('; ', $safe);
    }
}
