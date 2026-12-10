{{-- Halaman cetak Audit Program DA-004AP (tanpa layout aplikasi): A4 lanskap, halaman sama dengan tampilan review. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Audit Program {{ $procedure->procedure_code }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        html, body { margin: 0; padding: 0; background: #e5e7eb; }
        .ap-toolbar { position: sticky; top: 0; z-index: 10; display: flex; gap: 8px; justify-content: center; padding: 10px; background: #00594f; font-family: Arial, sans-serif; }
        .ap-toolbar button, .ap-toolbar a { padding: 8px 16px; border: 0; border-radius: 8px; background: #b5e61d; color: #00403a; font-size: 12px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .ap-toolbar a { background: rgba(255, 255, 255, .15); color: #fff; }
        .ap-wrap { padding: 8mm 0; display: flex; justify-content: center; }
        .ap-wrap :is(.ap-paper, .fmt-sheet) { box-shadow: 0 1px 8px rgba(0, 0, 0, .18); }
        /* Margin halaman memakai padding kertas (.ap-paper) */
        @page { size: A4 landscape; margin: 0; }
        @media print {
            html, body { background: #fff; }
            .ap-toolbar { display: none; }
            .ap-wrap { padding: 0; display: block; }
        }
    </style>
</head>
<body>
    <div class="ap-toolbar">
        <a href="{{ route('audit-programs.show', $procedure) }}">&larr; Kembali</a>
        <button type="button" onclick="amsPrintWhenReady(this)">Cetak / Simpan PDF</button>
    </div>
    <div class="ap-wrap">
        @include('audit-program.partials.document')
    </div>
    <script>
        // Cetak setelah dokumen dibagi per halaman A4 (resources/js/doc-paginate.js), maksimal menunggu 20 detik
        function amsPrintWhenReady(button) {
            const started = Date.now();
            const label = button.innerHTML;
            (function check() {
                if (!document.querySelector('[data-ap-document].ap-paginated') && Date.now() - started < 20000) {
                    button.textContent = 'Menyiapkan halaman…';
                    return setTimeout(check, 300);
                }
                button.innerHTML = label;
                window.print();
            })();
        }
    </script>
</body>
</html>
