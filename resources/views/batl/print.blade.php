{{-- Halaman cetak BATL (tanpa layout aplikasi): Ctrl+P / Simpan sebagai PDF. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $batl->nomor_batl }} — {{ $batl->judul_batl }}</title>
    <style>
        html, body { margin: 0; padding: 0; background: #e5e7eb; }
        .batl-toolbar { position: sticky; top: 0; z-index: 10; display: flex; gap: 8px; justify-content: center; padding: 10px; background: #00594f; font-family: Arial, sans-serif; }
        .batl-toolbar button, .batl-toolbar a { padding: 8px 16px; border: 0; border-radius: 8px; background: #b5e61d; color: #00403a; font-size: 12px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .batl-toolbar a { background: rgba(255, 255, 255, .15); color: #fff; }
        .batl-wrap { padding: 8mm 0; }
        @media print {
            html, body { background: #fff; }
            .batl-toolbar { display: none; }
            .batl-wrap { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="batl-toolbar">
        <a href="{{ route('batls.show', $batl) }}">&larr; Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
    <div class="batl-wrap">
        @include('batl.document')
    </div>
</body>
</html>
