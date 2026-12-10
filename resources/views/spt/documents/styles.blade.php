{{-- Gaya dokumen: dipakai format bawaan, format hasil menu Perubahan Format Surat, dan editornya --}}
<style>
    .spt-paper { position: relative; width: 210mm; min-height: 297mm; box-sizing: border-box; padding: 37.5mm 20.1mm 17.8mm 21.1mm; background: #fff; color: #000; font-family: Arial, "Liberation Sans", Helvetica, sans-serif; font-size: 10pt; line-height: 1.15; text-align: left; }
    .spt-paper * { font-family: inherit; }
    .spt-paper p { margin: 0; }
    .spt-logo { position: absolute; top: 11.1mm; right: 20.1mm; width: 52.3mm; height: auto; }
    .spt-title { text-align: center; font-size: 12pt; font-weight: 700; text-decoration: underline; }
    .spt-nomor { text-align: center; font-weight: 700; }
    .spt-heading { text-align: center; font-size: 12pt; font-weight: 700; }
    .spt-gap { height: 11.5pt; }
    .spt-gap-12 { height: 13.8pt; }
    .spt-table { border-collapse: collapse; table-layout: fixed; }
    .spt-table td { padding: 0 1.9mm; vertical-align: top; text-align: justify; position: relative; }
    .spt-p { text-align: justify; }
    .spt-blank { height: 11.5pt; }
    .spt-alpha { display: flex; text-align: justify; }
    .spt-alpha-marker { flex: 0 0 5.6mm; }
    .spt-alpha-text { flex: 1 1 auto; min-width: 0; }
    .spt-list-wide .spt-alpha-marker { flex-basis: 6.35mm; } /* daftar Menimbang (indentasi 0,25 inci di template) */
    .spt-sign { margin-left: 76.2mm; }
    .spt-sign-row { display: flex; }
    .spt-sign-label { flex: 0 0 25.4mm; }
    .spt-underline { display: inline-flex; border-bottom: 0.75pt solid #000; line-height: 1.05; }
    /* "Dikeluarkan di" / "Pada tanggal": isi tidak dipatahkan (tahun tetap sebaris walau huruf di perangkat lebih lebar);
       garis bawah ikut selebar teks */
    .spt-sign-row > span, .spt-underline > span { white-space: nowrap; flex-shrink: 0; }
    .spt-edit-btn { position: absolute; right: calc(100% + 2mm); top: 0; white-space: nowrap; }
    @media print { .spt-paper { box-shadow: none !important; border: 0 !important; border-radius: 0 !important; } }
</style>
