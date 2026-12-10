{{-- Gaya dokumen: dipakai format bawaan, format hasil menu Perubahan Format Surat, dan editornya --}}
<style>
    .lhp-doc { color: #000; font-family: Calibri, Carlito, 'Segoe UI', Arial, sans-serif; font-size: 11pt; line-height: 1.35; }
    .lhp-doc * { font-family: inherit; }
    .lhp-doc, .lhp-doc * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .lhp-sheet { width: 210mm; margin: 0 auto 8mm; background: #fff; border-collapse: collapse; table-layout: fixed; box-shadow: 0 1px 8px rgba(0, 0, 0, .18); }
    .lhp-sheet > thead > tr > td, .lhp-sheet > tbody > tr > td { padding: 0 25mm 0 30mm; vertical-align: top; }
    .lhp-sheet > tbody > tr > td { padding-bottom: 18mm; }
    .lhp-head { height: 34mm; position: relative; }
    .lhp-head img { position: absolute; top: 12mm; right: -8mm; width: 50mm; height: auto; }
    .lhp-head span { position: absolute; top: 7mm; right: -6mm; width: 46mm; text-align: center; font-size: 10pt; font-weight: 700; letter-spacing: .08em; color: rgba(0, 122, 94, .16); }
    .lhp-address { margin-top: -28mm; margin-left: -12mm; margin-bottom: 8mm; font-family: Tahoma, Verdana, Arial, sans-serif; font-size: 7.5pt; line-height: 1.25; white-space: pre; }
    .lhp-address * { font-family: inherit; }
    .lhp-cover-body { height: 240mm; display: flex; flex-direction: column; text-align: center; font-weight: 700; }
    .lhp-cover-title { margin-top: 14mm; font-size: 14pt; line-height: 1.9; }
    .lhp-cover-foot { margin-top: auto; font-size: 11pt; line-height: 1.5; }
    .lhp-title { text-align: center; font-weight: 700; text-decoration: underline; margin: 2mm 0 9mm; }
    .lhp-toc-title { text-align: center; font-size: 14pt; font-weight: 700; margin: 4mm 0 12mm; }
    .lhp-toc { font-weight: 700; margin: 0 6mm; }
    .lhp-toc div { padding: 1.6mm 0; }
    .lhp-toc .l1 { padding-left: 6mm; }
    .lhp-toc .l2 { padding-left: 14mm; }
    /* Baris daftar isi: judul ....... nomor halaman (dibuat oleh resources/js/doc-paginate.js setelah halaman A4 terbentuk) */
    /* Titik-titik di baris terakhir judul (latar putih teks menutup titik di belakangnya), nomor rata kanan */
    .lhp-toc .lhp-toc-row { position: relative; padding-right: 12mm; overflow: hidden; }
    .lhp-toc-text { position: relative; z-index: 1; background: #fff; padding-right: 1.5mm; }
    .lhp-toc-dots { position: absolute; left: 0; right: 12.5mm; bottom: 1.6mm; overflow: hidden; white-space: nowrap; font-weight: 400; letter-spacing: 1.6pt; }
    .lhp-toc .l1 > .lhp-toc-dots { left: 6mm; }
    .lhp-toc .l2 > .lhp-toc-dots { left: 14mm; }
    .lhp-toc-dots::after { content: "..................................................................................................................................................................................................................................................................................................."; }
    .lhp-toc-no { position: absolute; right: 0; bottom: 1.6mm; }
    .lhp-meta { border-collapse: collapse; margin: 0 0 7mm 10mm; }
    .lhp-meta td { padding: .4mm 0; vertical-align: top; }
    .lhp-meta td:first-child { width: 27mm; }
    .lhp-meta td:nth-child(2) { width: 6mm; text-align: center; }
    .lhp-h1 { font-weight: 700; margin: 5mm 0 2mm; display: flex; gap: 5mm; }
    .lhp-h2 { font-weight: 700; margin: 3mm 0 2mm 8mm; }
    .lhp-h3 { font-weight: 700; margin: 4mm 0 1mm 13mm; }
    .lhp-in1 { margin-left: 10mm; }
    .lhp-in2 { margin-left: 19mm; }
    .lhp-in-b { margin-left: 13mm; }
    .lhp-rich { text-align: justify; overflow-wrap: anywhere; }
    .lhp-rich p { margin: 0; } /* Enter di editor = satu baris, tanpa jarak antarparagraf */
    .lhp-rich ol, .lhp-rich ul { margin: 0 0 3mm; padding-left: 6mm; }
    .lhp-rich ol { list-style: decimal; }
    .lhp-rich ul { list-style: disc; }
    .lhp-rich li { margin-bottom: .8mm; }
    .lhp-rich h2, .lhp-rich h3, .lhp-rich h4 { font-size: 11pt; font-weight: 700; margin: 4mm 0 1.5mm; text-align: left; break-after: avoid; }
    .lhp-rich table { border-collapse: collapse; max-width: 100%; margin: 0 auto 3mm; font-size: 8.5pt; }
    .lhp-rich td, .lhp-rich th { border: 1px solid #6b7280; padding: .6mm 1.6mm; vertical-align: top; text-align: left; }
    .lhp-rich img { max-width: 100%; height: auto; display: block; margin: 0 auto 3mm; }
    .lhp-rich a { color: #1d4ed8; text-decoration: underline; }
    .lhp-empty { color: #9ca3af; font-style: italic; }
    .lhp-sign { margin-top: 10mm; }
    .lhp-sign-title { font-weight: 700; text-transform: uppercase; }
    .lhp-sign-name { margin-top: 22mm; font-weight: 700; text-transform: uppercase; text-decoration: underline; }
    .lhp-frame { border: 1px solid #6b7280; padding: 3mm; overflow: hidden; }
    .lhp-frame .spt-paper { zoom: .7; margin: 0 auto; box-shadow: none; }
    .lhp-frame img.lhp-kuasa { max-width: 100%; height: auto; display: block; margin: 0 auto; }
    .lhp-pdf-pages canvas { display: block; width: 100%; height: auto; margin: 0 auto 3mm; }
    .lhp-pdf-pages canvas + canvas { break-before: page; }
    .lhp-spt-warning { margin: 0 0 3mm; padding: 2mm 3mm; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; font-size: 9pt; }
    .lhp-frame iframe { width: 100%; height: 235mm; border: 0; }
    .lhp-break { break-before: page; }
    /* Lampiran 3: Matriks Tindak Lanjut (lanskap) */
    .lhp-sheet.lhp-mtl { width: 297mm; }
    .lhp-sheet.lhp-mtl > thead > tr > td, .lhp-sheet.lhp-mtl > tbody > tr > td { padding-left: 18mm; padding-right: 18mm; }
    .lhp-mtl .lhp-address { margin-left: 0; }
    .lhp-mtl-title { text-align: center; font-weight: 700; line-height: 1.5; margin-bottom: 4mm; }
    .lhp-mtl-title u { text-underline-offset: 1mm; }
    .lhp-mtl-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; }
    .lhp-mtl-table th { background: #92d050; color: #000; font-weight: 700; font-size: 11pt; text-align: center; vertical-align: middle; border: 1px solid #000; padding: 2mm 1.5mm; }
    .lhp-mtl-table td { border: 1px solid #000; padding: 1.5mm 2mm; vertical-align: top; text-align: justify; overflow-wrap: anywhere; }
    .lhp-mtl-block { break-inside: avoid; margin-bottom: 7mm; }
    .lhp-mtl-gap { height: 4mm; border-left: 1px solid #000; border-right: 1px solid #000; }
    .lhp-mtl-judul { font-weight: 700; margin-bottom: .8mm; }
    /* Kolom pendek (UIC, Direktorat, Status, Target): kata tidak dipotong di tengah, mis. "Information" */
    .lhp-mtl-table td.c { text-align: center; overflow-wrap: normal; word-break: normal; hyphens: none; }
    .lhp-mtl-table ol { margin: 0; padding-left: 5mm; list-style: decimal; }

    /* Halaman A4 hasil resources/js/doc-paginate.js — dipakai untuk review dan cetak (identik) */
    .lhp-page { width: 210mm; min-height: 297mm; margin: 0 auto 8mm; background: #fff; box-shadow: 0 1px 8px rgba(0, 0, 0, .18); position: relative; }
    .lhp-page.lhp-page-landscape { width: 297mm; min-height: 210mm; }
    .lhp-page > .lhp-sheet { margin: 0; box-shadow: none; width: 100%; }
    .lhp-pageno { position: absolute; left: 0; right: 0; bottom: 7mm; text-align: center; font-size: 11pt; }
    .lhp-paginated .lhp-break, .lhp-paginated .lhp-mtl-block { break-before: auto; }

    @media print {
        @page { size: A4 portrait; margin: 0; }
        @page lhp-landscape { size: A4 landscape; margin: 0; }
        .lhp-page { margin: 0; box-shadow: none; min-height: 296.5mm; break-after: page; }
        .lhp-page.lhp-page-landscape { page: lhp-landscape; min-height: 209.5mm; }
        .lhp-page:last-child { break-after: auto; }
        /* Belum dibagi halaman (mis. JavaScript nonaktif): tiap bagian mulai di halaman baru */
        .lhp-doc:not(.lhp-paginated) > .lhp-sheet { box-shadow: none; margin: 0 auto; break-before: page; }
        .lhp-doc:not(.lhp-paginated) > .lhp-sheet:first-child { break-before: auto; }
        .lhp-sheet.lhp-mtl { page: lhp-landscape; }
        .lhp-frame iframe { display: none; }
        .lhp-print-note { display: block !important; }
    }
    .lhp-print-note { display: none; }
</style>
