{{-- Gaya dokumen: dipakai format bawaan, format hasil menu Perubahan Format Surat, dan editornya --}}
<style>
    .kkp-paper { position: relative; width: 210mm; min-height: 297mm; box-sizing: border-box; padding: 25.4mm; background: #fff; color: #000; font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif; font-size: 12pt; line-height: 1.17; text-align: left; }
    .kkp-paper + .kkp-paper { margin-top: 8mm; }
    .kkp-paper p { margin: 0; }
    .kkp-arial { font-family: Arial, "Liberation Sans", Helvetica, sans-serif; }
    .kkp-logo { position: absolute; top: 5.1mm; right: 25.4mm; width: 52.3mm; height: auto; }
    .kkp-unit { position: absolute; top: 16.6mm; right: 25.4mm; font-size: 9pt; font-weight: 700; font-style: italic; }
    .kkp-center { text-align: center; }
    .kkp-title { font-weight: 700; text-decoration: underline; }
    .kkp-blank { height: 1.17em; }
    .kkp-row { display: flex; }
    .kkp-row-label { flex: 0 0 50.8mm; font-weight: 700; }
    .kkp-plan .kkp-row-label { flex-basis: 76.2mm; font-weight: 400; }
    .kkp-row-colon { flex: 0 0 auto; white-space: pre; }
    .kkp-row-value { flex: 1 1 auto; min-width: 0; white-space: pre-line; text-align: justify; }
    .kkp-plan .kkp-row-colon { font-weight: 400; }
    .kkp-identity .kkp-row-colon { font-weight: 700; }
    .kkp-plan-block + .kkp-plan-block, .kkp-plan-block + .kkp-row { margin-top: 1.17em; }
    .kkp-plan-value { text-align: justify; }
    /* Baris bernomor: nomor di kiri, baris lanjutan sejajar huruf pertama sesudah nomor */
    .rt-hang { display: flex; }
    .rt-hang-marker { flex: 0 0 auto; margin-right: 0.3em; }
    .rt-hang-text { flex: 1 1 auto; min-width: 0; }
    .rt-line-blank { height: 1.17em; }
    .kkp-table { border-collapse: collapse; table-layout: fixed; width: 159mm; }
    .kkp-table td { border: 0.5pt solid #000; padding: 0 1.9mm; vertical-align: top; overflow-wrap: anywhere; }
    .kkp-text { white-space: pre-line; text-align: justify; }
    /* Nomor urut Judul KKP (1, 2, ...) di margin kiri, di luar tabel, sejajar baris Judul KKP */
    .kkp-numbered { position: relative; }
    .kkp-number { position: absolute; top: 0; right: 100%; margin-right: 2.5mm; font-weight: 700; white-space: nowrap; }
    /* Isian rich text (editor KKP): daftar, tabel, judul, dan tautan di dalam dokumen */
    .kkp-rich { white-space: normal; overflow-wrap: anywhere; }
    .kkp-rich ul, .kkp-rich ol { margin: 0; padding-left: 1.5em; }
    .kkp-rich ul { list-style: disc; }
    .kkp-rich ol { list-style: decimal; }
    .kkp-rich h1, .kkp-rich h2 { font-size: 14pt; font-weight: 700; }
    .kkp-rich h3 { font-size: 13pt; font-weight: 700; }
    .kkp-rich h4 { font-size: 12pt; font-weight: 700; }
    .kkp-rich blockquote { margin: 0 0 0 1.5em; font-style: italic; }
    .kkp-rich pre, .kkp-rich code { font-family: Consolas, "Courier New", monospace; font-size: 10pt; white-space: pre-wrap; }
    .kkp-rich table { border-collapse: collapse; max-width: 100%; }
    .kkp-rich td, .kkp-rich th { border: 0.5pt solid #000; padding: 0 1.5mm; vertical-align: top; text-align: left; }
    /* Angka & kata di sel tabel tidak dipotong di tengah (mis. 7.317.175.352): kolom melebar mengikuti isinya;
       kata yang lebih lebar dari seluruh tabel tetap dipotong agar tidak keluar halaman */
    .kkp-rich td, .kkp-rich th { overflow-wrap: break-word; word-break: normal; }
    .kkp-rich a:not(.kkp-mention) { color: #1d4ed8; text-decoration: underline; }
    /* Pembungkus isi: spacer .kkp-gap (tinggi 0 di layar) berulang di atas & bawah tiap halaman cetak */
    .kkp-flow { width: 100%; border-collapse: collapse; border-spacing: 0; }
    .kkp-flow > thead > tr > td, .kkp-flow > tfoot > tr > td, .kkp-flow > tbody > tr > td { padding: 0; border: 0; }
    .kkp-gap { height: 0; }
    .kkp-label { margin: 0; }
    /* Halaman A4 hasil resources/js/doc-paginate.js — sama di layar & cetak */
    .kkp-paginated > .kkp-paper { height: auto; min-height: 297mm; }
    .kkp-paginated .kkp-gap { height: 0 !important; }
    @media print {
        @page { size: A4 portrait; margin: 0; }
        .kkp-paginated > .kkp-paper { padding: 25.4mm !important; min-height: 296.5mm !important; margin: 0 !important; break-after: page; }
        .kkp-paginated > .kkp-paper:last-child { break-after: auto; }
    }
    @media print {
        /* Belum dibagi halaman (mis. JavaScript nonaktif): isi panjang berlanjut dengan margin atas & bawah 18mm */
        .kkp-doc:not(.kkp-paginated) .kkp-gap { height: 18mm; }
        .kkp-doc:not(.kkp-paginated) > .kkp-paper { padding-top: 7.4mm !important; padding-bottom: 7.4mm !important; min-height: 0 !important; }
        .kkp-paper { box-shadow: none !important; border: 0 !important; border-radius: 0 !important; break-after: page; }
        .kkp-paper:last-child { break-after: auto; }
        .kkp-paper + .kkp-paper { margin-top: 0; }
    }
</style>
