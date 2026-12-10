{{-- Pratinjau format dengan dokumen nyata atau data contoh (tanpa layout aplikasi) --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pratinjau {{ $type->label() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        html, body { margin: 0; padding: 0; background: #e5e7eb; }
        .fmt-toolbar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 8px 14px; background: #00594f; color: #fff; font: 600 12px/1.4 Arial, sans-serif; }
        .fmt-toolbar select { padding: 5px 28px 5px 8px; border-radius: 8px; border: 0; font-size: 12px; color: #111827; max-width: 26rem; }
        .fmt-toolbar button { padding: 7px 14px; border: 0; border-radius: 8px; background: #b5e61d; color: #00403a; font-weight: 700; cursor: pointer; }
        .fmt-wrap { padding: 8mm; overflow-x: auto; }
        .fmt-wrap .fmt-sheet { box-shadow: 0 1px 8px rgba(0, 0, 0, .18); }
        @media print {
            html, body { background: #fff; }
            .fmt-toolbar { display: none; }
            .fmt-wrap { padding: 0; overflow: visible; }
        }
    </style>
</head>
<body>
    <div class="fmt-toolbar">
        <span>{{ $source === 'draft' ? 'Pratinjau draft' : ($source === 'bawaan' ? 'Format bawaan' : 'Versi '.$format->version) }} · {{ $type->label() }}</span>
        <form method="GET">
            <input type="hidden" name="format" value="{{ $source }}">
            <select name="doc" onchange="this.form.submit()" aria-label="Dokumen pratinjau">
                <option value="contoh" @selected($selected === 'contoh')>Data contoh</option>
                @foreach ($documents as $id => $name)
                    <option value="{{ $id }}" @selected($selected === $id)>{{ \Illuminate\Support\Str::limit($name, 90) }}</option>
                @endforeach
            </select>
        </form>
        <span data-pages style="margin-left: auto; opacity: .85"></span>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
    <div class="fmt-wrap">{!! $html !!}</div>
    <script>
        document.addEventListener('doc-paginated', function (event) {
            document.querySelector('[data-pages]').textContent = event.target.querySelectorAll('.fmt-page').length + ' halaman';
        });
    </script>
</body>
</html>
