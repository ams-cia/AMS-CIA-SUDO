{{-- Gaya dokumen: dipakai format bawaan, format hasil menu Perubahan Format Surat, dan editornya --}}
<style>
    .ap-paper { width: 297mm; min-height: 210mm; box-sizing: border-box; padding: 12mm 22mm 14mm 24mm; background: #fff; color: #000; font-family: Aptos, Calibri, Carlito, 'Segoe UI', Arial, sans-serif; font-size: 11pt; line-height: 1.3; }
    .ap-paper * { font-family: inherit; }
    .ap-logo { text-align: right; height: 22mm; }
    .ap-logo img { width: 52mm; height: auto; display: inline-block; }
    .ap-logo div { margin-top: -1.5mm; font-size: 8pt; font-weight: 700; font-style: italic; }
    .ap-title { font-size: 20pt; font-weight: 700; color: #375623; text-decoration: underline; line-height: 1.1; }
    .ap-sub { font-style: italic; }
    .ap-info { margin: 6mm 0 6mm; border-collapse: collapse; width: 100%; font-weight: 700; }
    .ap-info td { padding: .3mm 0; vertical-align: top; }
    .ap-info td.v { font-weight: 400; }
    .ap-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    /* Garis penutup tabel di dasar tiap halaman sehingga tabel tidak terbuka saat terpotong halaman */
    .ap-doc .ap-table { border-bottom: 1px solid #000; }
    .ap-table th { background: #92d050; border: 1px solid #000; padding: .6mm 1.5mm; font-weight: 700; text-align: center; }
    /* Garis mendatar hanya di awal tiap bagian (I–V); butir di dalamnya tanpa garis pemisah */
    .ap-table td { border-left: 1px solid #000; border-right: 1px solid #000; padding: .8mm 2mm; vertical-align: top; overflow-wrap: anywhere; }
    .ap-table tr.ap-head td { border-top: 1px solid #000; }
    .ap-table td.no { text-align: center; font-weight: 700; }
    .ap-table td.c { text-align: center; }
    .ap-row-title { font-weight: 700; }
    .ap-name { white-space: nowrap; }
    .ap-hint { font-style: italic; color: #6b7280; }
    .ap-text { white-space: pre-line; }
    /* Isian editor rich text (TinyMCE): paragraf, daftar, tabel, penggaris (margin / indent dalam cm) */
    .ap-text.ap-rich { white-space: normal; }
    .ap-rich p, .ap-rich h2, .ap-rich h3, .ap-rich h4 { margin: 0; }
    .ap-rich h2 { font-size: 13pt; } .ap-rich h3 { font-size: 12pt; } .ap-rich h4 { font-size: 11pt; }
    .ap-rich ul, .ap-rich ol { margin: 0; padding-left: 1.5em; }
    .ap-rich ul { list-style: disc; } .ap-rich ol { list-style: decimal; }
    .ap-rich table { border-collapse: collapse; max-width: 100%; margin: 1mm 0; }
    .ap-rich td, .ap-rich th { border: 1px solid #000; padding: .4mm 1.5mm; vertical-align: top; overflow-wrap: break-word; }
    .ap-rich a { color: #1d4ed8; text-decoration: underline; }
    .ap-item { display: flex; gap: 2mm; }
    .ap-item > span { flex: 0 0 5mm; }
    .ap-item > div { flex: 1 1 auto; min-width: 0; }
    .ap-sign { margin: 14mm auto 0; width: 78%; border-collapse: collapse; table-layout: fixed; font-weight: 700; text-align: center; break-inside: avoid; }
    .ap-sign td { border: 1px solid #000; padding: 1mm 2mm 1.5mm; vertical-align: top; }
    .ap-sign .space { height: 26mm; }
    .ap-paginated > .ap-paper + .ap-paper { margin-top: 8mm; }
    @media print {
        .ap-paper { box-shadow: none !important; }
        .ap-table tr { break-inside: avoid; }
        .ap-table th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .ap-paginated > .ap-paper { min-height: 209.5mm; margin: 0 !important; break-after: page; }
        .ap-paginated > .ap-paper:last-child { break-after: auto; }
        .ap-doc:not(.ap-paginated) > .ap-paper { padding-top: 8mm; padding-bottom: 0; min-height: 0; }
    }
</style>
