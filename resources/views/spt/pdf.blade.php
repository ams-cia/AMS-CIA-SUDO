<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Perintah Tugas - {{ $spt->nomor_surat }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page {
            size: A4;
            margin: {{ $spt->hasOfficialLayout() ? '0' : '20mm 15mm 20mm 15mm' }};
        }
        .spt-print-sheet { width: {{ $spt->hasOfficialLayout() ? 'max-content' : '210mm' }}; margin: 0 auto; box-shadow: 0 10px 30px rgba(0,0,0,.15); }
        @media print {
            .spt-print-sheet { box-shadow: none; margin: 0; }
            body:has(.spt-print-sheet) { padding: 0 !important; background: #fff !important; }
        }
        @media print {
            body {
                background: white !important;
                color: black !important;
                font-size: 11pt;
            }
            .no-print {
                display: none !important;
            }
            .page-break {
                page-break-before: always;
            }
        }
    </style>
</head>
<body class="bg-gray-100 font-serif leading-relaxed text-gray-900 p-6 min-h-screen" onload="amsPrintWhenReady()">

    <!-- Print Control Bar (Hidden on print) -->
    <div class="no-print max-w-4xl mx-auto mb-6 flex justify-between items-center bg-white p-4 rounded-xl shadow border border-gray-200">
        <div>
            <h3 class="font-bold text-gray-800 text-sm">Dokumen Resmi SPT ({{ $spt->tipe_spt ?? 'DA-001SPT' }})</h3>
            <p class="text-xs text-gray-500">Gunakan tombol di sebelah kanan atau tekan Ctrl+P untuk menyimpan sebagai PDF</p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow">
                <i class="fa-solid fa-print"></i> Cetak / Simpan PDF
            </button>
            <button onclick="window.close()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs rounded-lg transition">
                Tutup
            </button>
        </div>
    </div>

    @if ($spt->hasOfficialLayout())
        <div class="spt-print-sheet">
            @include('spt.documents.official', ['interactive' => false, 'paginate' => true])
        </div>
    @else
        @include('spt.documents.legacy-print')
    @endif
    <script>
        // Format hasil menu Perubahan Format Surat dibagi per halaman dahulu (resources/js/doc-paginate.js), maksimal menunggu 20 detik
        function amsPrintWhenReady() {
            const started = Date.now();
            (function check() {
                const doc = document.querySelector('[data-fmt-document]');
                if (doc && !doc.classList.contains('spt-paginated') && Date.now() - started < 20000) return setTimeout(check, 200);
                window.print();
            })();
        }
    </script>
</body>
</html>
