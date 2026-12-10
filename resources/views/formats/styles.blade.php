{{-- Gaya kertas format hasil menu Perubahan Format Surat: kop, isi, dan kaki halaman dalam satu lembar --}}
<style>
    .fmt-doc { width: max-content; max-width: none; margin: 0 auto; }
    .fmt-sheet { position: relative; display: flex; flex-direction: column; box-sizing: border-box; width: var(--fmt-w); min-height: var(--fmt-h); margin: 0 auto; background: #fff; color: #000; text-align: left; }
    .fmt-sheet + .fmt-sheet { margin-top: 6mm; }
    .fmt-head, .fmt-foot, .fmt-sheet > .fmt-body { box-sizing: border-box; width: 100%; padding: 0 var(--fmt-mr) 0 var(--fmt-ml) !important; font-family: var(--fmt-font); font-size: var(--fmt-size); line-height: var(--fmt-line); }
    .fmt-head { min-height: var(--fmt-mt); flex: 0 0 auto; }
    .fmt-sheet > .fmt-head { padding-top: var(--fmt-ht) !important; }
    .fmt-sheet > .fmt-head.is-empty { padding-top: 0 !important; }
    .fmt-sheet > .fmt-body { flex: 1 0 auto; min-height: 0 !important; margin: 0 !important; background: transparent; box-shadow: none !important; break-after: auto !important; break-inside: auto; }
    .fmt-foot { min-height: var(--fmt-mb); flex: 0 0 auto; display: flex; flex-direction: column; justify-content: flex-end; }
    .fmt-sheet > .fmt-foot { padding-bottom: var(--fmt-fb) !important; }
    .fmt-head p, .fmt-foot p { margin: 0; }
    /* Dasar yang sama di semua halaman (review, cetak, editor); kekhususan rendah agar gaya dokumen tetap menang */
    :where(.fmt-sheet) * { box-sizing: border-box; }
    :where(.fmt-sheet) p { margin: 0; }
    :where(.fmt-sheet) :is(h1, h2, h3, h4, h5, h6) { margin: 0; font-size: inherit; font-weight: 700; }
    :where(.fmt-sheet) img { display: inline-block; max-width: 100%; vertical-align: baseline; }
    :where(.fmt-sheet) ul { list-style: disc; margin: 0; padding-left: 1.5em; }
    :where(.fmt-sheet) ol { list-style: decimal; margin: 0; padding-left: 1.5em; }
    :where(.fmt-sheet) table { border-collapse: collapse; }
    :where(.fmt-sheet) blockquote { margin: 0 0 0 1.5em; }
    .fmt-pre { white-space: pre-line; }
    .fmt-sample { color: #1d4ed8; }
    .fmt-doc .ap-table { border-bottom: 1px solid #000; }
    .fmt-doc table.fmt-plain td, .dtsr table.fmt-plain td { border: 0; background: transparent; }
    /* Halaman dibagi oleh resources/js/doc-paginate.js */
    .fmt-ghost { visibility: hidden; }
    .spt-fmt .spt-edit-anchor .spt-edit-btn { right: 0; top: -5mm; z-index: 2; }
    @media print {
        .fmt-doc { width: auto; }
        .fmt-sheet { margin: 0 !important; box-shadow: none !important; border: 0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .fmt-sheet * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .fmt-doc > .fmt-sheet { min-height: calc(var(--fmt-h) - .5mm); break-after: page; }
        .fmt-doc > .fmt-sheet:last-child { break-after: auto; }
    }
</style>
