<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Temuan Sementara - {{ $finding->engagement->engagement_code ?? $finding->nomor_dts }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /*
         * Margin kertas: atas 8 / kanan-kiri 10 / bawah 12 mm. Margin dipasang pada aturan halaman, bukan padding
         * .dts-page, agar temuan panjang yang tumpah ke halaman berikutnya tetap punya margin, dan nomor halaman footer
         * dihitung dari halaman yang benar-benar tercetak.
         */
        @page {
            size: A4 landscape;
            margin: 8mm 10mm 12mm;
            @bottom-right { content: "PT. CITILINK - Page " counter(page) " of " counter(pages); font-family: "Comic Sans MS", "Comic Neue", cursive; font-size: 8pt; }
        }
        .dts-print-sheet { width: 297mm; margin: 0 auto; }
        .dts-print-sheet .dts-page { box-shadow: 0 10px 30px rgba(0,0,0,.15); }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0 !important; background: #fff !important; }
            .dts-print-sheet { width: auto; }
            /* Posisi kop dikurangi margin atas kertas 8 mm supaya tetap sama seperti tampilan layar */
            .dts-print-sheet .dts-page { box-shadow: none; width: auto; min-height: 189mm; padding: 30mm 0 0; }
            .dts-print-sheet .dts-logo { top: 0; right: 0; }
            .dts-print-sheet .dts-unit { top: 11.7mm; right: 6.2mm; }
            .dts-print-sheet .dts-heading { top: 13.2mm; left: 0; right: 0; }
            .dts-print-sheet .dts-footer { display: none; }
        }
    </style>
</head>
<body class="bg-gray-100 p-6 min-h-screen" onload="window.print()">
    <div class="no-print max-w-[297mm] mx-auto mb-6 flex justify-between items-center bg-white p-4 rounded-xl shadow border border-gray-200">
        <div>
            <h3 class="font-bold text-gray-800 text-sm">Daftar Temuan Sementara (DA-006DTS) · {{ $finding->engagement->engagement_code ?? $finding->nomor_dts }}</h3>
            <p class="text-xs text-gray-500">A4 landscape — gunakan tombol di kanan atau Ctrl+P untuk menyimpan sebagai PDF</p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow">
                <i class="fa-solid fa-print"></i> Cetak / Simpan PDF
            </button>
            <button onclick="window.close()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs rounded-lg transition">Tutup</button>
        </div>
    </div>

    <div class="dts-print-sheet">
        @include('findings.partials.dts-document', ['engagement' => $finding->engagement])
    </div>
</body>
</html>
