<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Temuan Sementara - {{ $finding->engagement->engagement_code ?? $finding->nomor_dts }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /*
         * Template DTS revisi: A4 landscape, margin 12 / 10 / 14 mm. Footer tiap halaman dibuat aturan @page
         * agar nomor "Halaman x dari y" mengikuti halaman yang benar-benar tercetak.
         */
        @page { size: A4 landscape; margin: 0; }
        .dts-print-sheet { width: max-content; margin: 0 auto; }
        .dts-print-sheet :is(.dtsr, .fmt-sheet) { box-shadow: 0 10px 30px rgba(0,0,0,.15); }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0 !important; background: #fff !important; }
            .dts-print-sheet { width: auto; }
        }
    </style>
</head>
{{-- Dialog cetak otomatis hanya bila ada temuan yang dicetak --}}
<body class="bg-gray-100 p-6 min-h-screen">
    <div class="no-print max-w-[297mm] mx-auto mb-6 flex justify-between items-center bg-white p-4 rounded-xl shadow border border-gray-200">
        <div>
            <h3 class="font-bold text-gray-800 text-sm">Daftar Temuan Sementara · {{ \App\Models\Finding::documentNumber($finding->engagement) }} · {{ $finding->engagement->engagement_code ?? $finding->nomor_dts }}</h3>
            <p class="text-xs text-gray-500">
                @if ($dtsScope)
                    Seluruh DTS — hanya temuan yang sudah disetujui Penyelia ({{ $documentFindings->count() }} temuan).
                @else
                    Temuan {{ $finding->nomor_dts }} saja.
                @endif
                A4 landscape — gunakan tombol di kanan atau Ctrl+P untuk menyimpan sebagai PDF.
            </p>
        </div>
        <div class="flex gap-2">
            <button onclick="amsPrintWhenReady(this)" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow">
                <i class="fa-solid fa-print"></i> Cetak / Simpan PDF
            </button>
            <button onclick="window.close()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs rounded-lg transition">Tutup</button>
        </div>
    </div>

    <div class="dts-print-sheet">
        @include('findings.partials.dts-document', [
            'engagement' => $finding->engagement,
            'emptyMessage' => 'Belum ada temuan yang disetujui Penyelia. DTS baru dapat dicetak setelah temuannya disetujui sampai Penyelia.',
        ])
    </div>
    <script>
        // Cetak setelah DTS dibagi per halaman A4 lanskap (resources/js/doc-paginate.js), maksimal menunggu 20 detik
        function amsPrintWhenReady(button) {
            const started = Date.now();
            const label = button ? button.innerHTML : '';
            (function check() {
                if (!document.querySelector('[data-dts-document].dts-paginated') && Date.now() - started < 20000) {
                    if (button) button.textContent = 'Menyiapkan halaman…';
                    return setTimeout(check, 300);
                }
                if (button) button.innerHTML = label;
                window.print();
            })();
        }
        @if ($documentFindings->isNotEmpty())
            // Dialog cetak otomatis (hanya bila ada temuan) setelah halaman siap
            window.addEventListener('load', () => amsPrintWhenReady(null));
        @endif
    </script>
</body>
</html>
