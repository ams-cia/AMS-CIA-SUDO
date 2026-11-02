<?php

namespace App\Models\Concerns;

/**
 * Komentar review yang menempel pada potongan teks dokumen (quote + start/end offset), ala Google Docs.
 */
trait AnchorsToText
{
    /**
     * Sesuaikan posisi highlight setelah teks bagian dokumen diubah:
     * cari kembali potongan teks yang dikomentari; jika sudah tidak ada,
     * komentar ditandai "terlepas" (offset null) seperti di Google Docs.
     */
    public function reanchor(string $text): void
    {
        if ($this->quote === null || $this->quote === '') {
            return;
        }

        $start = $this->start_offset;
        $stillThere = $start !== null && mb_substr($text, $start, mb_strlen($this->quote)) === $this->quote;

        if (! $stillThere) {
            $found = mb_strpos($text, $this->quote);
            $start = $found === false ? null : $found;
        }

        $this->forceFill([
            'start_offset' => $start,
            'end_offset' => $start === null ? null : $start + mb_strlen($this->quote),
        ])->save();
    }
}
