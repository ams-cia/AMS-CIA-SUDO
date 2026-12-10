{{--
    Dokumen dengan format hasil menu Perubahan Format Surat (backend).
    $type: App\Support\Formats\FormatType (terikat dokumen / contoh) · $format: DocumentFormat · $paginate: dibagi per halaman.
--}}
@php
    use App\Support\Formats\FormatType;
    use App\Support\Formats\PageSetup;

    $content = $format->content;
    $renderer = new App\Support\Formats\Renderer($type);
    $pages = collect(array_keys($type->parts()))->mapWithKeys(fn ($part) => [$part => FormatType::partSettings($format->settings, $part)]);
    $attributes = fn (array $list) => collect($list)->map(fn ($value, $name) => $value === '' ? $name : $name.'="'.e($value).'"')->implode(' ');
    // Nama halaman cetak unik per ukuran kertas (dokumen dapat memuat kertas potret & lanskap)
    $pageName = fn (array $page) => 'fmt-'.strtolower($page['paper']).'-'.$page['orientation'];
@endphp
@include($type->styleView())
@include('formats.styles')
<style>
    @@media print {
        @foreach ($pages->unique(fn ($page) => $pageName($page)) as $page)
            @php [$width, $height] = PageSetup::size($page); @endphp
            @@page {{ $pageName($page) }} { size: {{ $width }}mm {{ $height }}mm; margin: 0; }
            @if ($loop->first)
                @@page { size: {{ $width }}mm {{ $height }}mm; margin: 0; }
            @endif
        @endforeach
    }
</style>
<div class="fmt-doc {{ $type->rootClass() }}" @if ($paginate) data-fmt-document data-paginated-class="{{ $type->paginatedClass() }}" {!! $attributes($type->rootAttributes()) !!} @endif data-fmt-version="{{ $format->version ?? 'draft' }}">
    @foreach ($pages as $part => $page)
        @php
            [$width, $height] = PageSetup::size($page);
            $margin = $page['margin'];
            $style = "--fmt-w: {$width}mm; --fmt-h: {$height}mm; --fmt-mt: {$margin['top']}mm; --fmt-mr: {$margin['right']}mm; --fmt-mb: {$margin['bottom']}mm; --fmt-ml: {$margin['left']}mm; "
                ."--fmt-ht: {$page['header_top']}mm; --fmt-fb: {$page['footer_bottom']}mm; --fmt-font: ".PageSetup::font($page)."; --fmt-size: {$page['size']}pt; --fmt-line: {$page['line']}; page: ".$pageName($page).';';
            $header = $page['header'] === 'none' ? '' : $renderer->render($content['header'] ?? '');
            $footer = $page['footer'] === 'none' ? '' : $renderer->render($content['footer'] ?? '');
        @endphp
        <section class="fmt-sheet" data-fmt-part="{{ $part }}" data-height="{{ $height }}" data-header="{{ $page['header'] }}" @if (! empty($page['restart'])) data-restart @endif {!! $attributes($type->partAttributes($part)) !!} style="{{ $style }}">
            <div class="fmt-head{{ $header === '' ? ' is-empty' : '' }}">{!! $header !!}</div>
            <div class="fmt-body {{ $type->bodyClass($part) }}">{!! $renderer->render($content['parts'][$part] ?? '') !!}</div>
            <div class="fmt-foot">{!! $footer !!}</div>
        </section>
    @endforeach
</div>
