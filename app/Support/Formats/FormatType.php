<?php

namespace App\Support\Formats;

use App\Models\DocumentFormat;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Satu jenis dokumen pada menu Perubahan Format Surat: bagian-bagian kertas, kotak data yang tersedia, dan cara mengisinya.
 * Tanpa dokumen (bind belum dipanggil) seluruh kotak data diisi contoh — dipakai pratinjau "Data contoh".
 */
abstract class FormatType
{
    protected mixed $doc = null;

    /** @var array<string, mixed> */
    protected array $options = [];

    public function __construct(public readonly string $key) {}

    abstract public function label(): string;

    abstract public function group(): string;

    /** Bagian kertas yang diedit: kunci => nama (Laporan terdiri dari beberapa bagian). */
    public function parts(): array
    {
        return ['isi' => 'Isi Dokumen'];
    }

    /**
     * Kotak data: kunci => ['label', 'group', 'sample', 'block' (isi panjang), 'required' (wajib ada), 'aliases',
     * 'empty' (teks bila kosong), 'emptyClass', 'keepEmpty', 'option' (nama isian tambahan)].
     *
     * @return array<string, array<string, mixed>>
     */
    abstract public function fields(): array;

    /** Seluruh kotak data, termasuk yang berlaku untuk semua jenis dokumen. */
    public function catalog(): array
    {
        return $this->fields() + [
            'halaman' => ['label' => 'Nomor Halaman', 'group' => 'Halaman', 'sample' => '1'],
            'total_halaman' => ['label' => 'Jumlah Halaman', 'group' => 'Halaman', 'sample' => '1'],
        ];
    }

    /** Bagian yang diulang: kunci => ['label', 'required']. */
    public function loops(): array
    {
        return [];
    }

    /** Pengaturan halaman bawaan. */
    abstract public function defaults(): array;

    /** Kelas CSS isi kertas (gaya dokumen yang sama dengan format bawaan). */
    abstract public function bodyClass(string $part): string;

    abstract public function rootClass(): string;

    /** @return array<string, string> atribut pada elemen dokumen */
    abstract public function rootAttributes(): array;

    abstract public function paginatedClass(): string;

    /** View berisi <style> dokumen. */
    abstract public function styleView(): string;

    /** @return array<string, string> atribut tiap bagian kertas */
    public function partAttributes(string $part): array
    {
        return [];
    }

    /** Nama berkas format awal di resources/formats (tanpa .html). */
    public function template(): string
    {
        return $this->key;
    }

    /** Waktu persetujuan akhir dokumen; false = belum disetujui; null = disetujui tanpa catatan waktu (data lama). */
    abstract public function approvedAt(): CarbonInterface|false|null;

    /** Dokumen nyata untuk pratinjau: id => nama. */
    abstract public function previewDocuments(): Collection;

    /** Ikat dokumen nyata berdasarkan id pratinjau. */
    abstract public function bindPreview(int $id): ?static;

    public function bind(mixed $doc, array $options = []): static
    {
        $clone = clone $this;
        $clone->doc = $doc;
        $clone->options = $options;

        return $clone;
    }

    public function isSample(): bool
    {
        return $this->doc === null;
    }

    public function value(string $key, array $items = [], ?string $option = null): Value
    {
        if ($key === 'halaman' || $key === 'total_halaman') {
            return Value::raw($key === 'halaman' ? '<span data-page-no>1</span>' : '<span data-page-total>1</span>', false);
        }
        $definition = $this->fields()[$key] ?? null;
        if (! $definition) {
            return Value::text('');
        }
        if ($this->isSample()) {
            $sample = ($definition['sample'] ?? '') !== '' ? $definition['sample'] : '['.$definition['label'].']';
            $index = $items === [] ? 1 : end($items)['index'] + 1;

            return ($definition['raw'] ?? false) ? Value::raw($this->sampleHtml($key, $option) ?? e($sample), $definition['block'] ?? false)
                : Value::text(str_replace('#', (string) $index, $sample), ['class' => ($definition['block'] ?? false) ? 'fmt-pre' : 'fmt-sample'], $definition['block'] ?? false);
        }

        return $this->resolve($key, $items, $option);
    }

    abstract protected function resolve(string $key, array $items, ?string $option): Value;

    protected function sampleHtml(string $key, ?string $option): ?string
    {
        return null;
    }

    public function loopItems(string $loop, array $items = []): array
    {
        if ($this->isSample()) {
            return [1, 2];
        }

        return $this->list($loop, $items);
    }

    protected function list(string $loop, array $items): array
    {
        return [];
    }

    /** @return array<string, string> atribut elemen yang diulang */
    public function loopAttributes(string $loop, mixed $item, int $index): array
    {
        return [];
    }

    /** Opsi pengaturan satu bagian kertas (pengaturan umum ditimpa pengaturan khusus bagian). */
    public static function partSettings(array $settings, string $part): array
    {
        $specific = $settings['parts'][$part] ?? [];
        unset($settings['parts']);

        return array_replace_recursive($settings, $specific);
    }

    /** Format awal (salinan format bawaan) sebagai bahan edit. */
    public function starter(): array
    {
        $read = function (string $name): string {
            $path = resource_path("formats/{$this->template()}/{$name}.html");

            return is_file($path) ? $this->expandShorthand(trim((string) file_get_contents($path))) : '';
        };

        return [
            'settings' => $this->defaults(),
            'content' => [
                'header' => $read('kop'),
                'footer' => $read('kaki'),
                'parts' => collect($this->parts())->map(fn ($label, $part) => $read($part))->all(),
            ],
        ];
    }

    /** Kode {{kunci}}, {{kunci|teks bila kosong}}, {{kunci:isian tambahan}} menjadi kotak data. */
    public function expandShorthand(string $html): string
    {
        return preg_replace_callback('~\{\{\s*([a-z_]+(?:\.[a-z_]+)?)\s*(?:\|([^}:]*))?(?::([^}]*))?\}\}~', fn ($m) => isset($this->catalog()[$m[1]])
            ? $this->chip($m[1], isset($m[2]) && trim($m[2]) !== '' ? trim($m[2]) : null, isset($m[3]) ? trim($m[3]) : null)
            : $m[0], $html);
    }

    public function chip(string $key, ?string $empty = null, ?string $option = null): string
    {
        $definition = $this->catalog()[$key];
        $tag = ($definition['block'] ?? false) ? 'div' : 'span';

        return '<'.$tag.' class="fmt-field" data-f="'.e($key).'"'.($empty !== null ? ' data-empty="'.e($empty).'"' : '')
            .($option !== null && $option !== '' ? ' data-opt="'.e($option).'"' : '').'>'.e($definition['short'] ?? $definition['label']).'</'.$tag.'>';
    }

    /** Kotak data & pengulangan wajib yang belum ada pada isi format. */
    public function missing(array $content): array
    {
        $html = ($content['header'] ?? '').($content['footer'] ?? '').implode('', $content['parts'] ?? []);
        preg_match_all('~\bdata-f="([^"]+)"~', $html, $fields);
        preg_match_all('~\bdata-repeat="([^"]+)"~', $html, $loops);
        $missing = [];
        foreach ($this->loops() as $key => $loop) {
            if (($loop['required'] ?? false) && ! in_array($key, $loops[1], true)) {
                $missing[] = 'Pengulangan: '.$loop['label'];
            }
        }
        foreach ($this->fields() as $key => $field) {
            if (($field['required'] ?? false) && ! in_array($key, $fields[1], true)) {
                $missing[] = 'Data: '.$field['group'].' · '.$field['label'];
            }
        }

        return $missing;
    }

    protected function date(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->locale('id')->translatedFormat('d F Y') : null;
    }

    /** HTML dokumen dengan format $format. */
    public function html(DocumentFormat $format, bool $paginate = true): string
    {
        return view('formats.document', ['type' => $this, 'format' => $format, 'paginate' => $paginate])->render();
    }
}
