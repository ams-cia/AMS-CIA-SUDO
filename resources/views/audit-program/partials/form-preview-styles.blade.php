{{-- Form tambah / ubah Audit Program: editor rich text + kertas pratinjau DA-004AP di kolom kanan (audit-program/create) --}}
@include('audit-program.partials.document-styles')
<style>
    /* Editor TinyMCE pada isian */
    .ap-editor .tox-tinymce { border-radius: .65rem; border-color: #d1d5db; transition: border-color .15s, box-shadow .15s; }
    .ap-editor.is-editing .tox-tinymce { border-color: #00897b; box-shadow: 0 0 0 3px rgba(0, 137, 123, .15); }

    /* Panel kertas pratinjau */
    .ap-preview { border-radius: 1rem; overflow: hidden; border: 1px solid rgba(0, 91, 79, .14); background: #fff; box-shadow: 0 16px 32px -20px rgba(0, 61, 53, .5); }
    .ap-preview-bar { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .55rem .9rem; font-size: .72rem; color: #005b4f;
        background: linear-gradient(90deg, #ecfdf5, #f7fee7); border-bottom: 1px solid rgba(0, 91, 79, .12); }
    .ap-preview-state { font-size: .66rem; font-weight: 700; color: #6b7280; }
    .ap-preview-state.loading { color: #b45309; }
    .ap-preview-state.loading::before { content: ''; display: inline-block; width: .55rem; height: .55rem; margin-right: .3rem; border-radius: 999px; border: 2px solid currentColor; border-right-color: transparent; vertical-align: -1px; animation: ap-spin .7s linear infinite; }
    .ap-preview-state.ready { color: #047857; }
    .ap-preview-state.ready::before { content: '\2713  '; }
    .ap-preview-state.error { color: #dc2626; }
    @keyframes ap-spin { to { transform: rotate(360deg); } }
    .ap-preview-scroll { height: calc(100vh - 15rem); min-height: 420px; overflow: auto; padding: 14px; background: #dfe3e6;
        background-image: radial-gradient(circle at 1px 1px, rgba(0, 0, 0, .06) 1px, transparent 0); background-size: 16px 16px; }
    .ap-preview-stage { position: relative; margin: 0 auto; }
    .ap-preview-inner { position: absolute; left: 0; top: 0; width: max-content; transform-origin: 0 0; }
    .ap-preview-inner .ap-paper { box-shadow: 0 2px 4px rgba(0, 0, 0, .12), 0 12px 28px -10px rgba(0, 0, 0, .35); }
    .ap-preview-inner .ap-paginated > .ap-paper + .ap-paper { margin-top: 6mm; }
    .ap-preview-empty { width: 140mm; padding: 30mm 10mm; text-align: center; color: #6b7280; font-size: 13pt; background: #fff; border-radius: 4mm; }
    .ap-preview-empty i { display: block; font-size: 28pt; margin-bottom: 4mm; color: #9ca3af; }
    .ap-preview-note { padding: .45rem .9rem .6rem; font-size: .66rem; color: #6b7280; border-top: 1px solid #eef2f1; }
    /* Bagian kertas yang sedang diisi */
    .ap-preview-inner .ap-preview-mark, .ap-preview-inner tr.ap-preview-mark > td { background: rgba(250, 204, 21, .28) !important; transition: background .3s; }
    .ap-preview-inner span.ap-preview-mark, .ap-preview-inner td.ap-preview-mark { outline: 2px solid rgba(234, 179, 8, .8); outline-offset: 1px; }
    @media (max-width: 1279px) { .ap-preview-scroll { height: 70vh; } }
    html.dark .ap-preview { background: #1f2937; border-color: rgba(255, 255, 255, .08); }
    html.dark .ap-preview-bar { background: #10322c; color: #a7f3d0; border-color: rgba(255, 255, 255, .08); }
    html.dark .ap-preview-scroll { background-color: #111827; }
    html.dark .ap-preview-note { border-color: rgba(255, 255, 255, .06); color: #9ca3af; }
</style>
