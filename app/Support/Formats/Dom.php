<?php

namespace App\Support\Formats;

use DOMDocument;
use DOMElement;
use DOMNode;

/** Baca & tulis potongan HTML (bukan halaman penuh) dengan DOMDocument. */
final class Dom
{
    public static function parse(string $html): DOMElement
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="fmt-root">'.$html.'</div></body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        // Penutup </div> berlebih dapat memindahkan isi keluar dari #fmt-root: seluruh isi body dikumpulkan kembali
        $root = $doc->getElementById('fmt-root');
        while ($root->nextSibling) {
            $root->appendChild($root->nextSibling);
        }

        return $root;
    }

    public static function inner(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument->saveHTML($child);
        }

        return $html;
    }

    /** @return array<int, DOMElement> seluruh elemen di dalam $root (urut dokumen) */
    public static function elements(DOMElement $root): array
    {
        return iterator_to_array($root->getElementsByTagName('*'), false);
    }

    public static function rename(DOMElement $el, string $tag): DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $new->setAttribute($attribute->name, $attribute->value);
        }
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
    }

    public static function unwrap(DOMElement $el): void
    {
        while ($el->firstChild) {
            $el->parentNode->insertBefore($el->firstChild, $el);
        }
        $el->parentNode->removeChild($el);
    }

    public static function addClass(DOMElement $el, string $class): void
    {
        $el->setAttribute('class', trim(implode(' ', array_unique(array_filter([...preg_split('~\s+~', (string) $el->getAttribute('class')), ...preg_split('~\s+~', $class)])))));
    }
}
