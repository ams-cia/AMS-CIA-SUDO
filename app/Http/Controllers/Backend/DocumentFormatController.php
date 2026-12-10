<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\DocumentFormat;
use App\Models\DocumentFormatActivation;
use App\Support\AuditTrail;
use App\Support\Formats\DocumentFormats;
use App\Support\Formats\DocxImporter;
use App\Support\Formats\FormatType;
use App\Support\Formats\PageSetup;
use App\Support\Formats\Sanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Backend · Perubahan Format Surat (Super Admin): mengubah format kertas SPT, Audit Program, KKP, DTS, dan Laporan.
 * Format disusun sebagai draft, dipratinjau dengan dokumen nyata, lalu diaktifkan sehingga front end ikut berubah.
 */
class DocumentFormatController extends Controller
{
    public const IMAGE_DISK = 'local';

    public const IMAGE_DIR = 'format-images';

    /** Ukuran isi format paling besar (byte). */
    private const MAX_CONTENT = 3 * 1024 * 1024;

    public function index(): View
    {
        return view('backend.formats.index', ['groups' => $this->groups()]);
    }

    /** Cabang menu: satu jenis surat (SPT terdiri dari tiga tipe). */
    public function group(string $group): View
    {
        abort_unless(isset(DocumentFormats::GROUPS[$group]), 404);
        [$label, $icon, $keys] = DocumentFormats::GROUPS[$group];

        return view('backend.formats.group', [
            'group' => $group, 'label' => $label, 'icon' => $icon,
            'types' => collect($keys)->map(fn ($key) => $this->summary($key) + [
                'formats' => DocumentFormat::with(['creator', 'updater'])->where('type', $key)->where('status', 'published')->orderByDesc('version')->get(),
                'history' => DocumentFormatActivation::with(['format', 'activator'])->where('type', $key)->latest('activated_at')->latest('id')->limit(10)->get(),
            ]),
        ]);
    }

    private function groups(): array
    {
        return collect(DocumentFormats::GROUPS)->map(fn ($group, $key) => [
            'key' => $key, 'label' => $group[0], 'icon' => $group[1], 'types' => collect($group[2])->map(fn ($type) => $this->summary($type)),
        ])->all();
    }

    private function summary(string $key): array
    {
        $last = DocumentFormatActivation::with(['format', 'activator'])->where('type', $key)->latest('activated_at')->latest('id')->first();

        return [
            'type' => DocumentFormats::type($key),
            'active' => $last?->format,
            'activation' => $last,
            'draft' => DocumentFormat::with('updater')->where('type', $key)->where('status', 'draft')->first(),
        ];
    }

    /** Buat draft dari format bawaan, format yang sedang aktif, atau salah satu versi; draft yang sudah ada dibuka kembali. */
    public function store(Request $request, string $type): RedirectResponse
    {
        $definition = DocumentFormats::type($type);
        $validated = $request->validate(['source' => ['nullable', 'string', 'max:20']]);
        $draft = DocumentFormat::where('type', $type)->where('status', 'draft')->first();
        if (! $draft) {
            $source = match ($validated['source'] ?? 'active') {
                'bawaan' => null,
                'active' => DocumentFormats::active($type),
                default => DocumentFormat::where('type', $type)->where('status', 'published')->findOrFail((int) $validated['source']),
            };
            $base = $source ? ['settings' => $source->settings, 'content' => $source->content] : $definition->starter();
            $draft = DocumentFormat::create($base + [
                'type' => $type, 'status' => 'draft', 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                'name' => 'Format '.$definition->label().' — '.now()->locale('id')->translatedFormat('d M Y'),
            ]);
            AuditTrail::record('format.draft_created', $draft, ['type' => $type, 'source' => $source ? 'v'.$source->version : 'bawaan']);
        }

        return redirect()->route('backend.formats.edit', $type);
    }

    public function edit(string $type): View|RedirectResponse
    {
        $definition = DocumentFormats::type($type);
        $draft = DocumentFormat::where('type', $type)->where('status', 'draft')->first();
        if (! $draft) {
            return redirect()->route('backend.formats.group', $definition->group())->with('error', 'Buat draft format terlebih dahulu.');
        }

        return view('backend.formats.editor', [
            'type' => $definition,
            'draft' => $draft,
            'config' => [
                'type' => $type,
                'settings' => $draft->settings,
                'content' => ['header' => $draft->content['header'] ?? '', 'footer' => $draft->content['footer'] ?? '', 'parts' => (object) ($draft->content['parts'] ?? [])],
                'parts' => $definition->parts(),
                'bodyClasses' => collect($definition->parts())->map(fn ($label, $part) => $definition->bodyClass($part))->all(),
                'rootClass' => $definition->rootClass(),
                'fields' => collect($definition->catalog())->map(fn ($field) => collect($field)->only(['label', 'short', 'group', 'block', 'required', 'option', 'empty'])->all())->all(),
                'loops' => $definition->loops(),
                'papers' => PageSetup::PAPERS,
                'fonts' => PageSetup::FONTS,
                'css' => $this->css($definition),
                'urls' => [
                    'save' => route('backend.formats.update', $type),
                    'import' => route('backend.formats.import', $type),
                    'image' => route('backend.formats.image', $type),
                    'preview' => route('backend.formats.preview', $type),
                    'publish' => route('backend.formats.publish', $type),
                    'tinymce' => asset('vendor/tinymce'),
                ],
            ],
            'documents' => $definition->previewDocuments(),
        ]);
    }

    /** Gaya dokumen untuk editor: sama dengan yang dipakai dokumen di front end. */
    private function css(FormatType $type): string
    {
        $html = view($type->styleView())->render().view('formats.styles')->render();
        preg_match_all('~<style>(.*?)</style>~s', $html, $matches);

        return implode("\n", $matches[1]);
    }

    public function update(Request $request, string $type): JsonResponse
    {
        $definition = DocumentFormats::type($type);
        $draft = $this->draft($type);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:2000'],
            'settings' => ['required', 'array'],
            'content' => ['required', 'array'],
            'content.header' => ['nullable', 'string'],
            'content.footer' => ['nullable', 'string'],
            'content.parts' => ['required', 'array'],
            'content.parts.*' => ['nullable', 'string'],
        ], ['name.required' => 'Nama format wajib diisi.']);
        abort_if(strlen((string) json_encode($validated['content'])) > self::MAX_CONTENT, 422, 'Isi format terlalu besar. Unggah gambar lewat tombol gambar, jangan ditempel langsung.');

        $draft->update([
            'name' => $validated['name'],
            'note' => $validated['note'] ?? null,
            'settings' => PageSetup::clean($validated['settings'], $definition),
            'content' => [
                'header' => Sanitizer::clean($validated['content']['header'] ?? ''),
                'footer' => Sanitizer::clean($validated['content']['footer'] ?? ''),
                'parts' => collect(array_keys($definition->parts()))->mapWithKeys(fn ($part) => [$part => Sanitizer::clean($validated['content']['parts'][$part] ?? '')])->all(),
            ],
            'updated_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Draft tersimpan.', 'missing' => $definition->missing($draft->content), 'saved_at' => now()->toIso8601String()]);
    }

    public function destroy(string $type): RedirectResponse
    {
        $draft = $this->draft($type);
        AuditTrail::record('format.draft_deleted', $draft, ['type' => $type, 'name' => $draft->name]);
        $draft->delete();

        return redirect()->route('backend.formats.group', DocumentFormats::type($type)->group())->with('status', 'Draft format dihapus. Format yang sedang dipakai tidak berubah.');
    }

    /** Aktifkan draft: front end langsung memakai format ini untuk dokumen yang belum disetujui. */
    public function publish(Request $request, string $type): RedirectResponse
    {
        $definition = DocumentFormats::type($type);
        $draft = $this->draft($type);
        $missing = $definition->missing($draft->content);
        if ($missing !== []) {
            return redirect()->route('backend.formats.edit', $type)->with('error', 'Format belum dapat diaktifkan. Yang wajib ada di dokumen: '.implode('; ', $missing).'.');
        }
        DocumentFormats::activate($type, $draft, $request->user());
        AuditTrail::record('format.activated', $draft, ['type' => $type, 'version' => $draft->version, 'name' => $draft->name]);

        return redirect()->route('backend.formats.group', $definition->group())
            ->with('status', "Format {$definition->label()} versi {$draft->version} aktif. Dokumen yang belum disetujui kini memakai format ini.");
    }

    /** Pakai lagi versi lama, atau kembali ke format bawaan AMS. */
    public function activate(Request $request, string $type): RedirectResponse
    {
        $definition = DocumentFormats::type($type);
        $validated = $request->validate(['format' => ['nullable', 'integer', Rule::exists('document_formats', 'id')->where('type', $type)->where('status', 'published')]]);
        $format = isset($validated['format']) ? DocumentFormat::findOrFail($validated['format']) : null;
        if (DocumentFormats::active($type)?->id !== $format?->id) {
            DocumentFormats::activate($type, $format, $request->user());
            AuditTrail::record('format.activated', $format, ['type' => $type, 'version' => $format->version ?? 'bawaan']);
        }

        return redirect()->route('backend.formats.group', $definition->group())
            ->with('status', $format ? "Format {$definition->label()} versi {$format->version} dipakai kembali." : "{$definition->label()} kembali memakai format bawaan.");
    }

    /** Pratinjau draft / satu versi / format bawaan dengan dokumen nyata atau data contoh. */
    public function preview(Request $request, string $type): View
    {
        $definition = DocumentFormats::type($type);
        $source = (string) $request->query('format', 'draft');
        $format = match ($source) {
            'draft' => $this->draft($type),
            'bawaan' => new DocumentFormat($definition->starter() + ['type' => $type, 'name' => 'Format bawaan', 'status' => 'published']),
            default => DocumentFormat::where('type', $type)->findOrFail((int) $source),
        };
        $documents = $definition->previewDocuments();
        // Bawaan: dokumen nyata terbaru; "contoh" = data contoh
        $selected = $request->query('doc', $documents->keys()->first() ?? 'contoh');
        $bound = $selected !== 'contoh' ? $definition->bindPreview((int) $selected) : null;

        return view('backend.formats.preview', [
            'type' => $definition, 'format' => $format, 'source' => $source, 'documents' => $documents, 'selected' => $bound ? (int) $selected : 'contoh',
            'html' => ($bound ?? $definition)->html($format),
        ]);
    }

    /** Baca berkas Word menjadi bahan edit (belum disimpan; hasilnya dimuat ke editor). */
    public function import(Request $request, string $type): JsonResponse
    {
        $definition = DocumentFormats::type($type);
        $this->draft($type);
        $request->validate(['file' => ['required', 'file', 'max:20480', 'mimes:docx,zip', 'extensions:docx']], [
            'file.required' => 'Pilih berkas Word (.docx).',
            'file.mimes' => 'Berkas harus berformat Word .docx (bukan .doc atau PDF).',
            'file.extensions' => 'Berkas harus berformat Word .docx (bukan .doc atau PDF).',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
        ]);

        try {
            $result = (new DocxImporter($definition, fn (string $bytes, string $extension) => $this->storeImage($bytes)))->import($request->file('file')->getRealPath());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function image(Request $request, string $type): JsonResponse
    {
        DocumentFormats::type($type);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:png,jpg,jpeg,gif,webp']], [
            'file.mimes' => 'Gambar harus berformat PNG, JPG, GIF, atau WebP.',
            'file.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);
        $url = $this->storeImage((string) file_get_contents($request->file('file')->getRealPath()));

        return $url ? response()->json(['location' => $url]) : response()->json(['message' => 'Berkas bukan gambar yang dapat dibaca.'], 422);
    }

    private function storeImage(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        $extension = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if (! $extension) {
            return null;
        }
        $name = Str::lower(Str::random(40)).'.'.$extension;
        Storage::disk(self::IMAGE_DISK)->put(self::IMAGE_DIR.'/'.$name, $bytes);

        return '/format-surat/gambar/'.$name;
    }

    /** Gambar pada format (logo, kop): dapat dibuka seluruh user yang login karena tampil di dokumen front end. */
    public function showImage(string $name)
    {
        $path = self::IMAGE_DIR.'/'.$name;
        abort_unless(preg_match('~^[a-z0-9]{40}\.(png|jpg|gif|webp)$~', $name) && Storage::disk(self::IMAGE_DISK)->exists($path), 404);

        return response()->file(Storage::disk(self::IMAGE_DISK)->path($path), ['Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function draft(string $type): DocumentFormat
    {
        DocumentFormats::type($type);

        return DocumentFormat::where('type', $type)->where('status', 'draft')->firstOrFail();
    }
}
