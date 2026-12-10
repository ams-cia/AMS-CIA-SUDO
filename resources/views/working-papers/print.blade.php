<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kertas Kerja Pemeriksaan - {{ $paper->wp_code }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4; margin: 0; }
        .kkp-print-sheet { width: max-content; margin: 0 auto; }
        .kkp-print-sheet :is(.kkp-paper, .fmt-sheet) { box-shadow: 0 10px 30px rgba(0,0,0,.15); }
        @media print {
            .no-print { display: none !important; }
            .kkp-print-sheet { margin: 0; }
            .kkp-print-sheet .kkp-paper { box-shadow: none; }
            body { padding: 0 !important; background: #fff !important; }
        }
    </style>
</head>
<body class="bg-gray-100 p-6 min-h-screen">
    <div class="no-print max-w-[210mm] mx-auto mb-6 flex justify-between items-center bg-white p-4 rounded-xl shadow border border-gray-200">
        <div>
            <h3 class="font-bold text-gray-800 text-sm">Kertas Kerja Pemeriksaan (DA-005KKP) · {{ $paper->wp_code }}</h3>
            <p class="text-xs text-gray-500">Gunakan tombol di sebelah kanan atau tekan Ctrl+P untuk menyimpan sebagai PDF</p>
        </div>
        <div class="flex gap-2">
            <button onclick="amsPrintWhenReady(this)" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow">
                <i class="fa-solid fa-print"></i> Cetak / Simpan PDF
            </button>
            <button onclick="window.close()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs rounded-lg transition">Tutup</button>
        </div>
    </div>

    <div class="kkp-print-sheet">
        @include('working-papers.partials.document')
    </div>
    <script>
        // Cetak setelah KKP selesai dibagi per halaman A4 (resources/js/doc-paginate.js), maksimal menunggu 20 detik
        function amsPrintWhenReady(button) {
            const started = Date.now();
            const label = button ? button.innerHTML : '';
            (function check() {
                if (!document.querySelector('[data-kkp-document].kkp-paginated') && Date.now() - started < 20000) {
                    if (button) button.textContent = 'Menyiapkan halaman…';
                    return setTimeout(check, 300);
                }
                if (button) button.innerHTML = label;
                window.print();
            })();
        }
        // Dibuka dari tombol "Cetak KKP": dialog cetak muncul otomatis setelah halaman siap
        window.addEventListener('load', () => amsPrintWhenReady(null));
    </script>
</body>
</html>
