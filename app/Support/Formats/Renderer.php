<?php

namespace App\Support\Formats;

use DOMElement;
use DOMNode;
use DOMText;

/**
 * Menyusun dokumen dari isi format: kotak data (data-f) diganti isi sebenarnya, bagian berulang (data-repeat) digandakan
 * per butir, dan bagian bersyarat (data-if / data-unless) ditampilkan bila datanya ada / kosong.
 */
final class Renderer
{
    private const INLINE_ONLY = ['p', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'small', 'sub', 'sup', 'a'];

    /** @var array<string, string> isi kotak data yang disisipkan setelah HTML ditulis kembali */
    private array $tokens = [];

    private string $salt;

    public function __construct(private FormatType $type)
    {
        $this->salt = bin2hex(random_bytes(6));
    }

    public function render(?string $html): string
    {
        if (trim((string) $html) === '') {
            return '';
        }
        $root = Dom::parse($html);
        $this->expand($root, [], 0);

        return strtr(Dom::inner($root), $this->tokens);
    }

    /** @param array<string, mixed> $items butir yang sedang diulang: nama pengulangan => ['item', 'index', 'count'] */
    private function expand(DOMNode $parent, array $items, int $depth): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if (! $node instanceof DOMElement || $node->parentNode !== $parent) {
                continue;
            }
            if (($key = $node->getAttribute('data-if')) !== '' && ! $this->filled($key, $items)
                || ($key = $node->getAttribute('data-unless')) !== '' && $this->filled($key, $items)) {
                $parent->removeChild($node);

                continue;
            }
            $loop = $node->getAttribute('data-repeat');
            if ($loop !== '') {
                // Pengulangan yang tidak dikenal (format jenis dokumen lain) / terlalu dalam: ditampilkan sekali
                isset($this->type->loops()[$loop]) && $depth < 4 && ! isset($items[$loop])
                    ? $this->repeat($node, $loop, $items, $depth)
                    : $node->removeAttribute('data-repeat');
                if (! $node->parentNode || $node->hasAttribute('data-repeat')) {
                    continue;
                }
            }
            if ($node->hasAttribute('data-first-only')) {
                $index = $items === [] ? 0 : end($items)['index'];
                $node->removeAttribute('data-first-only');
                if ($index > 0) {
                    $node->nodeValue = '';

                    continue;
                }
            }
            $node->removeAttribute('data-if');
            $node->removeAttribute('data-unless');
            $node->hasAttribute('data-f') ? $this->field($node, $items) : $this->expand($node, $items, $depth);
        }
    }

    private function filled(string $key, array $items): bool
    {
        return isset($this->type->loops()[$key])
            ? count($this->type->loopItems($key, $items)) > 0
            : ! $this->type->value($key, $items)->blank;
    }

    private function repeat(DOMElement $node, string $loop, array $items, int $depth): void
    {
        $list = array_values($this->type->loopItems($loop, $items));
        $break = $node->getAttribute('data-break') === 'between';
        foreach (['data-repeat', 'data-break'] as $name) {
            $node->removeAttribute($name);
        }
        foreach ($list as $index => $item) {
            $clone = $node->cloneNode(true);
            foreach ($this->type->loopAttributes($loop, $item, $index) as $name => $value) {
                $name === 'class' ? ($value !== '' && Dom::addClass($clone, $value)) : $clone->setAttribute($name, $value);
            }
            if ($break && $index > 0) {
                Dom::addClass($clone, 'doc-break');
            }
            $node->parentNode->insertBefore($clone, $node);
            // Pembungkus sementara tidak diperlukan: klon diproses di tempatnya
            $this->expandClone($clone, $items + [$loop => ['item' => $item, 'index' => $index, 'count' => count($list)]], $depth + 1);
        }
        $node->parentNode->removeChild($node);
    }

    private function expandClone(DOMElement $clone, array $items, int $depth): void
    {
        $clone->hasAttribute('data-f') ? $this->field($clone, $items) : $this->expand($clone, $items, $depth);
    }

    private function field(DOMElement $node, array $items): void
    {
        $value = $this->type->value($node->getAttribute('data-f'), $items, $node->getAttribute('data-opt') ?: null);
        $definition = $this->type->catalog()[$node->getAttribute('data-f')] ?? [];
        $empty = $node->hasAttribute('data-empty') ? $node->getAttribute('data-empty') : ($definition['empty'] ?? '');
        $html = $value->html;
        $attrs = $value->attrs;
        if ($value->blank && $empty !== '' && ! $value->raw) {
            $tag = $value->block ? 'p' : 'span';
            $html = isset($definition['emptyClass']) ? '<'.$tag.' class="'.e($definition['emptyClass']).'">'.e($empty).'</'.$tag.'>' : e($empty);
            // Teks pengganti bukan isi dokumen: tidak dapat dikomentari
            if (! ($definition['keepEmpty'] ?? false)) {
                $attrs = [];
            }
        }
        $token = "FMT{$this->salt}N".count($this->tokens).'E';
        $this->tokens[$token] = $html;
        $text = $node->ownerDocument->createTextNode($token);

        $parent = $node->parentNode;
        if ($value->block && in_array(strtolower($parent->nodeName), self::INLINE_ONLY, true)) {
            $parent = Dom::rename($parent, 'div'); // isi blok di dalam paragraf: paragraf menjadi div
        }
        $style = $node->getAttribute('style');
        $class = trim(preg_replace('~\b(fmt-field|fmt-block)\b~', '', $node->getAttribute('class')));

        // Kotak data mengisi satu-satunya isi induknya: atribut ditempelkan ke induk (susunan sama dengan format bawaan)
        if (! $value->raw && $attrs !== [] && $style === '' && $class === '' && $this->alone($node) && $parent->getAttribute('id') !== 'fmt-root') {
            foreach ($attrs as $name => $attribute) {
                $name === 'class' ? Dom::addClass($parent, (string) $attribute) : $parent->setAttribute($name, (string) $attribute);
            }
            while ($parent->firstChild) {
                $parent->removeChild($parent->firstChild);
            }
            $parent->appendChild($text);

            return;
        }
        if ($attrs === [] && $style === '' && $class === '') {
            $node->parentNode->replaceChild($text, $node);

            return;
        }
        $wrapper = $node->ownerDocument->createElement($value->block ? 'div' : 'span');
        foreach ($attrs as $name => $attribute) {
            $wrapper->setAttribute($name, (string) $attribute);
        }
        if ($class !== '') {
            Dom::addClass($wrapper, $class);
        }
        if ($style !== '') {
            $wrapper->setAttribute('style', $style);
        }
        $wrapper->appendChild($text);
        $node->parentNode->replaceChild($wrapper, $node);
    }

    private function alone(DOMElement $node): bool
    {
        foreach ($node->parentNode->childNodes as $sibling) {
            if ($sibling !== $node && ! ($sibling instanceof DOMText && trim(str_replace("\u{00A0}", ' ', $sibling->nodeValue)) === '')
                && ! ($sibling instanceof DOMElement && strtolower($sibling->nodeName) === 'br')) {
                return false;
            }
        }

        return true;
    }
}
