{{-- Halaman cetak LHP (tanpa layout aplikasi): Ctrl+P / Simpan sebagai PDF. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $lhp->nomor_lhp }} — {{ $lhp->judul_lhp }}</title>
    {{-- pdf.js (via app.js) untuk menampilkan & mencetak SPT bertanda tangan pada Lampiran --}}
    @vite(['resources/js/app.js'])
    <style>
        html, body { margin: 0; padding: 0; background: #e5e7eb; }
        table { border-spacing: 0; }
        .lhp-toolbar { position: sticky; top: 0; z-index: 10; display: flex; gap: 8px; justify-content: center; padding: 10px; background: #00594f; font-family: Arial, sans-serif; }
        .lhp-toolbar button, .lhp-toolbar a { padding: 8px 16px; border: 0; border-radius: 8px; background: #b5e61d; color: #00403a; font-size: 12px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .lhp-toolbar a { background: rgba(255, 255, 255, .15); color: #fff; }
        .lhp-wrap { padding: 8mm 0; }
        @media print {
            html, body { background: #fff; }
            .lhp-toolbar { display: none; }
            .lhp-wrap { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="lhp-toolbar">
        <a href="{{ route('lhps.show', $lhp) }}">&larr; Kembali</a>
        <button type="button" onclick="amsPrintWhenReady(this)">Cetak / Simpan PDF</button>
    </div>
    <div class="lhp-wrap">
        @include('lhp.document')
    </div>
    <script>
        // Cetak setelah dokumen selesai dibagi per halaman A4 (lampiran PDF sudah digambar), maksimal menunggu 20 detik
        function amsPrintWhenReady(button) {
            const started = Date.now();
            const label = button.textContent;
            (function check() {
                if (!document.querySelector('[data-lhp-document].lhp-paginated') && Date.now() - started < 20000) {
                    button.textContent = 'Menyiapkan halaman…';
                    return setTimeout(check, 300);
                }
                button.textContent = label;
                window.print();
            })();
        }
    </script>
</body>
</html>
