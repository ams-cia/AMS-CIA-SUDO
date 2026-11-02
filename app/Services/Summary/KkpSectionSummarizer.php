<?php

namespace App\Services\Summary;

use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperAttachment;
use App\Models\WorkingPaperSection;
use App\Support\RichText;
use Throwable;

/**
 * Ringkasan otomatis satu bagian KKP (KKP 1, KKP 2, ...), berbentuk rangkuman deskriptif:
 * uraian hasil analisis dirangkai menjadi paragraf (kriteria → kondisi → sebab → akibat → konfirmasi →
 * rekomendasi), sedangkan isi yang memang berupa rincian (daftar / beberapa rekomendasi, angka, tabel
 * lampiran) disajikan poin per poin. Seluruh lampiran KKP ikut dirangkum; yang di-mention ditandai.
 */
class KkpSectionSummarizer
{
    /** Uraian yang dirangkum, berurutan seperti alur temuan. */
    public const FIELDS = ['kriteria', 'kondisi', 'sebab', 'akibat', 'proses_konfirmasi', 'rekomendasi'];

    /** Dinaikkan bila susunan ringkasan berubah, agar ringkasan lama dibuat ulang. */
    public const VERSION = 2;

    /** Nama unsur dalam kalimat rangkuman. */
    private const NAMES = [
        'kriteria' => 'Kriteria', 'kondisi' => 'Kondisi', 'sebab' => 'Sebab',
        'akibat' => 'Akibat', 'proses_konfirmasi' => 'Hasil konfirmasi', 'rekomendasi' => 'Rekomendasi',
    ];

    /** Kalimat penghubung tiap unsur ("%s" = isi uraian yang dirangkum). */
    private const LEADS = [
        'kriteria' => 'Pemeriksaan ini mengacu pada kriteria bahwa %s.',
        'kondisi' => 'Hasil pemeriksaan menunjukkan bahwa %s.',
        'sebab' => 'Penyebabnya, %s.',
        'akibat' => 'Akibatnya, %s.',
        'proses_konfirmasi' => 'Dari proses konfirmasi diperoleh bahwa %s.',
        'rekomendasi' => 'Sebagai rekomendasi, %s.',
    ];

    /** Kata pembuka uraian yang sudah diwakili kalimat penghubung (agar tidak dobel). */
    private const REDUNDANT_OPENERS = [
        'sebab' => '/^(karena|sebab(nya)?|penyebab(nya)?|disebabkan( oleh)?|hal ini (terjadi )?(karena|disebabkan( oleh)?))[\s,:]+/iu',
        'akibat' => '/^(akibat(nya)?|sehingga|dampak(nya)?|hal ini (mengakibatkan|menyebabkan|berdampak pada))[\s,:]+/iu',
        'rekomendasi' => '/^(rekomendasi(nya)?|disarankan( agar| untuk)?|sebaiknya|agar)[\s,:]+/iu',
        'kriteria' => '/^(kriteria(nya)?|berdasarkan|sesuai( dengan)?)[\s,:]+/iu',
    ];

    /** Paragraf rangkuman: dasar & temuan → sebab & akibat → konfirmasi & tindak lanjut. */
    private const PARAGRAPHS = [['kriteria', 'kondisi'], ['sebab', 'akibat'], ['proses_konfirmasi', 'rekomendasi']];

    public function __construct(private ExtractiveSummarizer $extractor, private AttachmentReader $reader) {}

    /**
     * Buat ulang ringkasan setiap bagian yang isi atau lampirannya berubah sejak ringkasan terakhir.
     * Kegagalan merangkum tidak boleh menggagalkan penyimpanan KKP.
     */
    public function refreshStale(WorkingPaper $paper, ?User $by = null): int
    {
        $paper->unsetRelation('sections')->unsetRelation('attachments');
        $refreshed = 0;

        foreach ($paper->sections as $section) {
            try {
                if ($section->ai_summary_hash !== $this->fingerprint($section, $paper)) {
                    $this->refresh($section, $paper, $by);
                    $refreshed++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $refreshed;
    }

    /** Buat dan simpan ringkasan satu bagian (null bila bagian & lampirannya masih kosong). */
    public function refresh(WorkingPaperSection $section, WorkingPaper $paper, ?User $by = null): ?array
    {
        $summary = $this->summarize($section, $paper);

        $section->forceFill([
            'ai_summary' => $summary,
            'ai_summary_hash' => $this->fingerprint($section, $paper),
            'ai_summary_at' => $summary ? now() : null,
            'ai_summary_by' => $summary ? $by?->id : null,
        ])->saveQuietly();

        return $summary;
    }

    /** Sidik isi yang dirangkum: uraian bagian + daftar lampiran KKP. */
    public function fingerprint(WorkingPaperSection $section, WorkingPaper $paper): string
    {
        return hash('sha256', json_encode([
            self::VERSION,
            config('ai.summary.driver'),
            $section->only(self::FIELDS),
            $paper->attachments->map(fn (WorkingPaperAttachment $a) => [$a->id, $a->file_name, $a->file_size])->all(),
        ]));
    }

    public function summarize(WorkingPaperSection $section, WorkingPaper $paper): ?array
    {
        $labels = WorkingPaper::ANALYSIS_SECTIONS;

        // 1. Tiap uraian: kalimat untuk paragraf rangkuman, atau rincian poin bila isinya memang berupa daftar
        $sentences = [];
        $lists = [];
        $missing = [];
        $allText = '';
        $mentions = [];
        foreach (self::FIELDS as $field) {
            $text = trim(RichText::plain($section->{$field}));
            if ($text === '') {
                $missing[] = self::NAMES[$field];

                continue;
            }
            $allText .= $text."\n";

            $items = $this->listItems($field, $text);
            if ($items) {
                $lists[] = ['field' => $field, 'label' => self::NAMES[$field], 'items' => $items];
                $sentences[$field] = self::NAMES[$field].' dirinci pada poin-poin di bawah.';
            } else {
                $sentences[$field] = $this->describe($field, $text);
            }

            if (preg_match_all('~#lampiran-(\d+)~', (string) $section->{$field}, $found)) {
                foreach (array_unique($found[1]) as $attachmentId) {
                    $mentions[(int) $attachmentId][] = $labels[$field];
                }
            }
        }

        // 2. Seluruh lampiran KKP
        $files = $paper->attachments->map(fn (WorkingPaperAttachment $attachment) => $this->summarizeFile($attachment, $mentions[$attachment->id] ?? []))->all();

        if ($sentences === [] && $files === []) {
            return null;
        }

        // 3. Paragraf rangkuman mengikuti alur temuan
        $narrative = [];
        foreach (self::PARAGRAPHS as $fields) {
            $paragraph = implode(' ', array_filter(array_map(fn ($field) => $sentences[$field] ?? null, $fields)));
            if ($paragraph !== '') {
                $narrative[] = $paragraph;
            }
        }
        if ($missing && $sentences) {
            $narrative[] = 'Uraian '.$this->joinNames($missing).' belum diisi pada bagian ini.';
        }

        return [
            'version' => self::VERSION,
            'driver' => config('ai.summary.driver'),
            'title' => $section->title,
            'narrative' => $narrative,
            'lists' => $lists,
            'missing' => $missing,
            'figures' => $this->extractor->figures($allText),
            'files_intro' => $this->describeFiles($files),
            'files' => $files,
        ];
    }

    /**
     * Rincian poin sebuah uraian, atau null bila uraiannya berupa narasi.
     * Dianggap rincian bila penyusun menulisnya sebagai daftar (bullet / bernomor), atau bila
     * rekomendasinya lebih dari satu (tiap rekomendasi = satu tindak lanjut).
     *
     * @return array<int, string>|null
     */
    private function listItems(string $field, string $text): ?array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($line) => $line !== ''));
        $marker = '/^(?:[-•*·]|\(?\d{1,2}[.)]|[a-z][.)])\s+/u';
        $marked = array_values(array_filter($lines, fn ($line) => preg_match($marker, $line)));

        if (count($marked) >= 2 && count($marked) >= count($lines) * 0.6) {
            $items = array_map(fn ($line) => preg_replace($marker, '', $line), $marked);
        } elseif ($field === 'rekomendasi' && count($all = $this->extractor->sentences($text)) >= 2) {
            $items = $all;
        } else {
            return null;
        }

        return array_slice(array_values(array_filter($items, fn ($item) => trim($item) !== '')), 0, 8);
    }

    /** Kalimat rangkuman sebuah uraian berbentuk narasi. */
    private function describe(string $field, string $text): string
    {
        $key = $this->extractor->keySentences($text, (int) config('ai.summary.sentences_per_field'));

        // Isian sangat singkat (bukan kalimat) dikutip apa adanya
        if ($key === [] || mb_strlen($text) < 25) {
            return self::NAMES[$field].' dicatat sebagai "'.rtrim(preg_replace('/\s+/u', ' ', $text), '.').'".';
        }

        $first = rtrim(trim($key[0]), '.;:');
        if (isset(self::REDUNDANT_OPENERS[$field])) {
            $first = preg_replace(self::REDUNDANT_OPENERS[$field], '', $first) ?: $first;
        }
        $sentence = sprintf(self::LEADS[$field], $this->lowerFirst($first));

        // Kalimat inti berikutnya menyusul sebagai kalimat tersendiri
        foreach (array_slice($key, 1) as $more) {
            $sentence .= ' '.rtrim(trim($more), ';:').(preg_match('/[.!?…]$/u', trim($more)) ? '' : '.');
        }

        return $sentence;
    }

    /** Huruf awal dikecilkan agar menyambung dengan kalimat penghubung; singkatan & nama diri dibiarkan. */
    private function lowerFirst(string $sentence): string
    {
        $words = preg_split('/\s+/u', $sentence, 3);
        $first = $words[0] ?? '';
        $isAcronym = mb_strlen($first) > 1 && mb_strtoupper($first) === $first;
        $isName = isset($words[1]) && preg_match('/^\p{Lu}/u', $words[1]);

        return $isAcronym || $isName || preg_match('/\d/', $first)
            ? $sentence
            : mb_strtolower(mb_substr($sentence, 0, 1)).mb_substr($sentence, 1);
    }

    /** @param  array<int, string>  $names */
    private function joinNames(array $names): string
    {
        $last = array_pop($names);

        return $names ? implode(', ', $names).' dan '.$last : (string) $last;
    }

    /** Kalimat pengantar lampiran: jumlah, yang di-mention, dan yang tidak terbaca. */
    private function describeFiles(array $files): string
    {
        if ($files === []) {
            return 'KKP ini belum memiliki lampiran.';
        }

        $mentioned = array_column(array_filter($files, fn ($file) => $file['mentioned_in'] !== []), 'name');
        $unreadable = count(array_filter($files, fn ($file) => ! $file['readable']));

        $text = 'KKP ini didukung '.count($files).' lampiran';
        $text .= $mentioned ? '; '.count($mentioned).' di antaranya dirujuk langsung pada uraian bagian ini ('.implode(', ', $mentioned).').' : ', namun belum ada yang dirujuk (di-mention) pada uraian bagian ini.';
        if ($unreadable) {
            $text .= " Isi {$unreadable} lampiran tidak dapat dibaca otomatis.";
        }

        return $text;
    }

    /** @param  array<int, string>  $mentionedIn  label uraian yang me-mention lampiran ini */
    private function summarizeFile(WorkingPaperAttachment $attachment, array $mentionedIn): array
    {
        $file = [
            'id' => $attachment->id,
            'name' => $attachment->file_name,
            'kind' => $attachment->kind,
            'mentioned_in' => array_values(array_unique($mentionedIn)),
            'readable' => true,
            'note' => null,
            'description' => null,   // dokumen teks: rangkuman deskriptif
            'figures' => [],
            'sheets' => [],          // tabel: rincian per sheet
        ];

        $content = $this->reader->read($attachment);

        if ($content['type'] === 'text') {
            $key = $this->extractor->keySentences($content['text'], (int) config('ai.summary.sentences_per_file'));
            $file['description'] = implode(' ', array_map(fn ($sentence) => rtrim($sentence, ';:').(preg_match('/[.!?…]$/u', $sentence) ? '' : '.'), $key));
            $file['figures'] = $this->extractor->figures($content['text'], 6);
            $file['note'] = number_format(count(preg_split('/\s+/u', $content['text'], -1, PREG_SPLIT_NO_EMPTY)), 0, ',', '.').' kata';
        } elseif ($content['type'] === 'sheets') {
            $file['sheets'] = $content['sheets'];
        } else {
            $file['readable'] = false;
            $file['note'] = $content['reason'];
        }

        return $file;
    }
}
