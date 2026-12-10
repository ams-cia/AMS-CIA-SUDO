<?php

namespace App\Support\Formats;

/** Isi satu kotak data pada format: HTML siap tampil beserta atribut pembungkusnya (mis. data-section untuk komentar). */
final class Value
{
    /** @param array<string, string|null> $attrs */
    public function __construct(
        public string $html = '',
        public array $attrs = [],
        public bool $block = false,
        public bool $blank = false,
        /** Isi sudah membawa pembungkusnya sendiri (tidak ditempelkan ke sel / paragraf induk). */
        public bool $raw = false,
    ) {}

    /** @param array<string, string|null> $attrs */
    public static function text(mixed $text, array $attrs = [], bool $block = false): self
    {
        return new self(e((string) $text), $attrs, $block, trim((string) $text) === '');
    }

    /** @param array<string, string|null> $attrs */
    public static function html(?string $html, array $attrs = [], bool $block = true): self
    {
        return new self((string) $html, $attrs, $block, trim((string) $html) === '');
    }

    public static function raw(string $html, bool $block = true): self
    {
        return new self($html, [], $block, trim($html) === '', true);
    }
}
