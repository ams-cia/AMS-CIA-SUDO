{{-- Gaya dokumen: dipakai format bawaan, format hasil menu Perubahan Format Surat, dan editornya --}}
<style>
    .dtsr { width: 297mm; box-sizing: border-box; padding: 12mm 10mm 14mm; background: #fff; color: #222; font-family: Arial, Helvetica, "Liberation Sans", sans-serif; font-size: 9.5pt; line-height: 1.35; text-align: left; }
    .dtsr p { margin: 0; }
    .dtsr-kop { display: flex; justify-content: space-between; align-items: flex-start; gap: 10mm; margin-bottom: 7mm; }
    .dtsr-title { font-size: 15pt; font-weight: 700; text-decoration: underline; letter-spacing: .2px; }
    .dtsr-sub { font-size: 10.5pt; font-style: italic; color: #444; margin-top: 1mm !important; }
    .dtsr-brand { flex: none; text-align: right; }
    .dtsr-logo { display: block; width: 52.3mm; height: auto; margin-left: auto; }
    .dtsr-unit { margin-top: 1mm !important; font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif; font-size: 9pt; font-weight: 700; font-style: italic; color: #000; }
    .dtsr-h { color: #1f7a3c; font-weight: 700; font-size: 10pt; margin: 5mm 0 2.5mm !important; }
    .dtsr table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .dtsr td { border: 0.75pt solid #b9b9b9; padding: 1.6mm 2.4mm; vertical-align: top; overflow-wrap: anywhere; }
    .dtsr-info td.l { background: #f1f1f1; font-weight: 700; width: 15%; }
    .dtsr-info td.v { width: 35%; }
    .dtsr-note { font-size: 7.5pt; font-style: italic; color: #666; margin-bottom: 2.5mm !important; }
    .dtsr-finding { margin-bottom: 6mm; }
    .dtsr-finding tr { break-inside: avoid; page-break-inside: avoid; }
    .dtsr-finding td.l { background: #e8f3ea; font-weight: 700; width: 16%; vertical-align: middle; }
    .dtsr-finding td.v { width: 34%; }
    .dtsr-finding td.text { white-space: pre-line; text-align: justify; }
    /* Isian editor (seperti KKP): paragraf, daftar, tabel, gambar/chart; jenis & ukuran huruf pilihan penyusun */
    .dtsr-rich { white-space: normal; }
    .dtsr-rich ul, .dtsr-rich ol { margin: 0; padding-left: 1.5em; }
    .dtsr-rich ul { list-style: disc; }
    .dtsr-rich ol { list-style: decimal; }
    .dtsr-rich h1, .dtsr-rich h2 { font-size: 11.5pt; font-weight: 700; }
    .dtsr-rich h3 { font-size: 10.5pt; font-weight: 700; }
    .dtsr-rich h4 { font-size: 9.5pt; font-weight: 700; }
    .dtsr-rich blockquote { margin: 0 0 0 1.5em; font-style: italic; }
    .dtsr-rich a { color: #1d4ed8; text-decoration: underline; }
    .dtsr-doc .dtsr-rich table { width: auto; max-width: 100%; table-layout: auto; border-collapse: collapse; margin: 1mm 0; }
    /* Angka di sel tabel tidak dipotong di tengah (mis. 7.317.175.352): kolom melebar mengikuti isinya */
    .dtsr-doc .dtsr-rich td, .dtsr-doc .dtsr-rich th { border: 0.5pt solid #000; padding: 0.4mm 1.5mm; vertical-align: top; text-align: left; overflow-wrap: break-word; word-break: normal; }
    .dtsr-rich img { max-width: 100%; height: auto; }
    .dtsr-bar td { background: #1f7a3c; color: #fff; font-weight: 700; border-color: #1f7a3c; font-size: 10pt; padding-top: 2mm; padding-bottom: 2mm; }
    .dtsr-bar .code { font-weight: 700; margin-left: 18mm; font-size: 9pt; }
    .dtsr-muted { color: #888; font-style: italic; }
    .dtsr-kes td { background: #cfe6d5; color: #14532d; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; font-size: 9pt; }
    .dtsr-target { margin-top: 1.5mm !important; font-weight: 700; }
    .dtsr-footnote { font-size: 7.5pt; font-style: italic; color: #666; margin: -3mm 0 8mm !important; }
    .dtsr-sign { width: 100mm; margin-bottom: 7mm; break-inside: avoid; page-break-inside: avoid; }
    .dtsr-sign .role { font-weight: 700; }
    .dtsr-sign .space { height: 15mm; border-bottom: 0.75pt solid #555; }
    .dtsr-sign .name { font-size: 8.5pt; color: #555; margin-top: 1mm !important; }
    .dtsr-hl td { background-color: #fef9c3 !important; }
    .dtsr-hl .dtsr-bar td { background: #1f7a3c !important; }
    .dtsr-side { float: right; display: inline-flex; align-items: center; gap: 2mm; }
    .dtsr-pending { padding: 0.3mm 2mm; border-radius: 1mm; background: #fef3c7; color: #92400e; font-size: 8pt; font-weight: 700; }
    .dtsr-approved { padding: 0.3mm 2mm; border-radius: 1mm; background: #ffffff; color: #1f7a3c; font-size: 8pt; font-weight: 700; }
    .dtsr-rejected { padding: 0.3mm 2mm; border-radius: 1mm; background: #fee2e2; color: #b91c1c; font-size: 8pt; font-weight: 700; }
    .dtsr-act { display: inline-flex; align-items: center; gap: 1.5mm; margin: 0; }
    .dtsr-act button { padding: 0.3mm 2mm; border-radius: 1mm; border: 0; background: #fef3c7; color: #92400e; font-size: 8pt; font-weight: 700; cursor: pointer; box-shadow: 0 0 0 0.3mm #f59e0b; }
    .dtsr-act button:hover { background: #fde68a; }
    .dtsr-act button[disabled] { background: rgba(255, 255, 255, 0.25); color: rgba(255, 255, 255, 0.75); cursor: not-allowed; }
    .dtsr-act .why { font-size: 7.5pt; font-weight: 400; font-style: italic; color: rgba(255, 255, 255, 0.85); }
    .dtsr-empty { padding: 8mm; text-align: center; color: #888; border: 0.75pt dashed #b9b9b9; }
    /* Halaman A4 lanskap hasil resources/js/doc-paginate.js — sama di layar & cetak */
    .dts-paginated > .dtsr { position: relative; min-height: 210mm; }
    .dts-paginated > .dtsr + .dtsr { margin-top: 8mm; }
    .dtsr-pagefoot { position: absolute; right: 10mm; bottom: 5mm; font-family: Arial, Helvetica, sans-serif; font-size: 8pt; line-height: 1; color: #555; }
    @media print {
        @page { size: A4 landscape; margin: 0; }
        .dts-paginated > .dtsr { width: 297mm; padding: 12mm 10mm 14mm !important; min-height: 209.5mm; margin: 0 !important; box-shadow: none !important; break-after: page; }
        .dts-paginated > .dtsr:last-child { break-after: auto; }
        .dtsr-doc:not(.dts-paginated) .dtsr { width: auto; padding: 0; box-shadow: none !important; }
        .dtsr-doc:not(.dts-paginated) .doc-break { break-before: page; page-break-before: always; }
        .dtsr-hl td { background-color: transparent !important; }
        .dtsr-hl td.l { background: #e8f3ea !important; }
        .dtsr-hl .dtsr-bar td { background: #1f7a3c !important; }
        .dtsr td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .dtsr-pending, .dtsr-approved, .dtsr-rejected, .dtsr-act { display: none !important; }
    }
</style>
