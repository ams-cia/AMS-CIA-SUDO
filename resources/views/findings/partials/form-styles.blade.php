{{--
    Tampilan 3D form Edit DTS (findings/form, scope .dts-form). Struktur & urutan isian tidak diubah: hanya gaya
    (kartu timbul berlapis, kepala kartu mengilap, nomor langkah berbentuk bola, isian cekung yang menyala saat aktif,
    editor rich text berbingkai, bar aksi kaca). Warna mengikuti tema aplikasi (hijau Citilink + aksen lime), ada versi gelap.
--}}
<style>
    .dts-form { --dts-green: #005b4f; --dts-green2: #00897b; --dts-lime: #a2d659; --dts-ink: #0f172a; }

    /* ---- Kartu Informasi Penugasan ---- */
    .dts-form .dts-info { position: relative; border-radius: 1rem !important; border-color: rgba(0, 91, 79, .12) !important; overflow: hidden;
        box-shadow: 0 1px 0 rgba(255, 255, 255, .9) inset, 0 1px 2px rgba(15, 23, 42, .05), 0 14px 30px -18px rgba(0, 61, 53, .45) !important; }
    .dts-form .dts-info::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 4px; background: linear-gradient(90deg, var(--dts-green2), var(--dts-green), var(--dts-lime)); }
    .dts-form [data-dts-assignment] > div { padding: .55rem .75rem; border-radius: .7rem; background: linear-gradient(180deg, #ffffff, #f4f9f8);
        border: 1px solid rgba(0, 91, 79, .10); box-shadow: 0 1px 0 #fff inset, 0 6px 14px -12px rgba(0, 61, 53, .55); }
    .dts-form [data-dts-assignment] dt { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; font-weight: 700; }

    .dts-form .dts-section-title { display: flex; align-items: center; gap: .6rem; }
    .dts-form .dts-section-title::after { content: ""; flex: 1; height: 2px; border-radius: 2px; background: linear-gradient(90deg, rgba(0, 91, 79, .35), transparent); }

    /* ---- Kartu temuan: timbul & terangkat saat disorot ---- */
    .dts-form .dts-card { border-radius: 1rem !important; transition: box-shadow .18s ease;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .06), 0 18px 36px -22px rgba(0, 61, 53, .55), 0 2px 0 rgba(255, 255, 255, .8) inset !important; }
    /* Tanpa transform: editor layar penuh (position: fixed) di dalam kartu tetap benar */
    .dts-form .dts-card:hover { box-shadow: 0 2px 4px rgba(15, 23, 42, .06), 0 26px 44px -24px rgba(0, 61, 53, .6) !important; }
    .dts-form .dts-card-head { position: relative; background-image: linear-gradient(135deg, #0a9a6b 0%, #1f7a3c 45%, #145c2c 100%) !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .28), inset 0 -2px 0 rgba(0, 0, 0, .18); text-shadow: 0 1px 1px rgba(0, 0, 0, .25); }
    .dts-form .dts-card-head::after { content: ""; position: absolute; inset: 0 0 50% 0; background: linear-gradient(180deg, rgba(255, 255, 255, .14), transparent); pointer-events: none; }
    .dts-form .dts-card-head > span:first-child > i { width: 1.6rem; height: 1.6rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 999px;
        background: rgba(255, 255, 255, .18); box-shadow: inset 0 1px 0 rgba(255, 255, 255, .35), 0 3px 8px -3px rgba(0, 0, 0, .4); }
    .dts-form .dts-card-head > span:last-child > span { box-shadow: inset 0 1px 0 rgba(255, 255, 255, .25), 0 2px 6px -3px rgba(0, 0, 0, .35); }
    .dts-form .dts-meta { border-radius: .9rem !important; background: linear-gradient(180deg, #f8fbfa, #eff6f4) !important; border-color: rgba(0, 91, 79, .10) !important;
        box-shadow: inset 0 1px 0 #fff, inset 0 -1px 0 rgba(0, 61, 53, .05); }

    /* ---- Langkah isian: panel dengan rel penghubung & bola nomor ---- */
    .dts-form .dts-step { position: relative; padding: .85rem .9rem .9rem; border-radius: .95rem; border: 1px solid transparent; transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease; }
    .dts-form .dts-step + .dts-step::before { content: ""; position: absolute; left: calc(.9rem + .75rem - 1px); top: -1.5rem; height: 1.5rem; width: 2px; background: linear-gradient(180deg, rgba(0, 91, 79, .05), rgba(0, 91, 79, .25)); }
    .dts-form .dts-step:hover { background: rgba(0, 137, 123, .035); }
    .dts-form .dts-step:focus-within, .dts-form .dts-step.is-editing { background: linear-gradient(180deg, #ffffff, #f3faf6); border-color: rgba(0, 137, 123, .25);
        box-shadow: 0 1px 0 #fff inset, 0 16px 30px -22px rgba(0, 61, 53, .6); }
    .dts-form .dts-step > span:first-child { width: 1.75rem !important; height: 1.75rem !important; font-size: 11.5px !important;
        background: radial-gradient(circle at 32% 28%, #3fbf8f 0%, #00897b 38%, #005b4f 78%, #003d35 100%) !important;
        box-shadow: inset 0 -3px 5px rgba(0, 0, 0, .28), inset 0 2px 3px rgba(255, 255, 255, .35), 0 6px 12px -5px rgba(0, 61, 53, .75); transition: transform .15s ease, box-shadow .15s ease; }
    .dts-form .dts-step:focus-within > span:first-child, .dts-form .dts-step.is-editing > span:first-child { transform: scale(1.12);
        box-shadow: inset 0 -3px 5px rgba(0, 0, 0, .28), inset 0 2px 3px rgba(255, 255, 255, .35), 0 0 0 4px rgba(162, 214, 89, .35), 0 8px 16px -6px rgba(0, 61, 53, .8); }

    /* ---- Isian: cekung, menyala hijau saat aktif ---- */
    .dts-form :is(input[type="text"], input[type="number"], select, textarea):not([data-dts-editor]) {
        border-radius: .7rem !important; border-color: #d5dfdc !important; background: linear-gradient(180deg, #fbfdfc, #ffffff);
        box-shadow: inset 0 2px 4px rgba(15, 23, 42, .06), 0 1px 0 rgba(255, 255, 255, .9) !important; transition: box-shadow .15s ease, border-color .15s ease, transform .15s ease; }
    .dts-form :is(input[type="text"], input[type="number"], select, textarea):not([data-dts-editor]):focus {
        border-color: var(--dts-lime) !important; background: #fff; transform: translateY(-1px);
        box-shadow: inset 0 1px 2px rgba(15, 23, 42, .04), 0 0 0 3px rgba(162, 214, 89, .28), 0 10px 18px -12px rgba(0, 61, 53, .6) !important; }
    .dts-form input[readonly] { background: #f3f5f4 !important; }

    /* Pilihan Klasifikasi & Risk Rating: ubin timbul, tertekan saat dipilih */
    .dts-form :is([data-classification-options], [data-risk-options]) > label { border-radius: .8rem !important; background-image: linear-gradient(180deg, #ffffff, #f5f8f7);
        box-shadow: 0 1px 0 #fff inset, 0 6px 14px -10px rgba(15, 23, 42, .45); transition: transform .12s ease, box-shadow .12s ease; }
    .dts-form :is([data-classification-options], [data-risk-options]) > label:hover { transform: translateY(-1px); box-shadow: 0 1px 0 #fff inset, 0 10px 18px -10px rgba(0, 61, 53, .5); }
    .dts-form :is([data-classification-options], [data-risk-options]) > label:has(input:checked) { background-image: none; transform: translateY(1px);
        box-shadow: inset 0 2px 5px rgba(15, 23, 42, .14), 0 0 0 2px rgba(162, 214, 89, .35); }

    /* ---- Editor rich text (TinyMCE) ---- */
    .dts-form .dts-editor .tox-tinymce { border-radius: .85rem !important; border: 1px solid #d5dfdc !important; overflow: hidden;
        box-shadow: inset 0 2px 4px rgba(15, 23, 42, .05), 0 10px 22px -18px rgba(0, 61, 53, .6); transition: box-shadow .15s ease, border-color .15s ease; }
    .dts-form .dts-editor .tox-tinymce:focus-within { border-color: var(--dts-lime) !important; box-shadow: 0 0 0 3px rgba(162, 214, 89, .28), 0 14px 26px -16px rgba(0, 61, 53, .65); }
    .dts-form .dts-editor .tox .tox-editor-header { background: linear-gradient(180deg, #f8fbfa, #eef5f3) !important; box-shadow: inset 0 -1px 0 rgba(0, 61, 53, .08) !important; }
    .dts-form .dts-editor .tox .tox-toolbar, .dts-form .dts-editor .tox .tox-toolbar__primary, .dts-form .dts-editor .tox .tox-toolbar-overlord { background: transparent !important; }
    .dts-form .dts-editor > textarea[data-dts-editor] { min-height: 8rem; font-family: ui-monospace, monospace; font-size: 11px; }
    .dts-form .dts-editor-hint { margin-top: .35rem; font-size: 10.5px; color: #6b7b78; }

    /* Isian yang masih mengikuti KKP (hanya-baca): pratinjau berbingkai */
    .dts-form .dts-rich-view { position: relative; padding: .7rem .85rem; border-radius: .85rem; border: 1px dashed rgba(180, 83, 9, .35);
        background: repeating-linear-gradient(135deg, #fffdf6, #fffdf6 12px, #fffaeb 12px, #fffaeb 24px); font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.45; color: #374151; max-height: 22rem; overflow: auto; }
    .dts-form .dts-rich-view .dtsr-rich p { margin: 0; }
    .dts-form .dts-rich-view .dtsr-rich :is(ul, ol) { margin: 0; padding-left: 1.5em; }
    .dts-form .dts-rich-view .dtsr-rich ul { list-style: disc; }
    .dts-form .dts-rich-view .dtsr-rich ol { list-style: decimal; }
    .dts-form .dts-rich-view .dtsr-rich table { border-collapse: collapse; max-width: 100%; background: #fff; }
    .dts-form .dts-rich-view .dtsr-rich :is(td, th) { border: 1px solid #000; padding: 1px 5px; vertical-align: top; overflow-wrap: break-word; word-break: normal; }
    .dts-form .dts-rich-view .dtsr-rich img { max-width: 100%; height: auto; }
    .dts-form .dts-rich-view:not(:has(.dtsr-rich)) { white-space: pre-line; }

    /* ---- Bar aksi melayang: kaca + tombol timbul ---- */
    .dts-form .dts-actionbar { background-color: rgba(255, 255, 255, .86) !important; backdrop-filter: blur(10px) saturate(1.3); -webkit-backdrop-filter: blur(10px) saturate(1.3);
        border-radius: 1rem 1rem 0 0 !important; box-shadow: 0 -1px 0 rgba(255, 255, 255, .9) inset, 0 -14px 30px -12px rgba(0, 61, 53, .35) !important; }
    .dts-form .dts-actionbar [data-dts-jump] { border-radius: .55rem !important; box-shadow: 0 1px 0 #fff inset, 0 4px 8px -5px rgba(15, 23, 42, .5); transition: transform .12s ease; }
    .dts-form .dts-actionbar [data-dts-jump]:hover { transform: translateY(-1px); }
    .dts-form .dts-save { background-image: linear-gradient(135deg, #00897b 0%, #005b4f 55%, #4d7c0f 120%) !important; border-radius: .8rem !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .3), inset 0 -2px 0 rgba(0, 0, 0, .15), 0 10px 20px -10px rgba(0, 61, 53, .8) !important; transition: transform .12s ease, filter .12s ease; }
    .dts-form .dts-save:hover { transform: translateY(-1px); filter: brightness(1.06); }
    .dts-form .dts-save:active { transform: translateY(1px); box-shadow: inset 0 2px 4px rgba(0, 0, 0, .25) !important; }

    /* ---- Tema gelap ---- */
    html.dark .dts-form [data-dts-assignment] > div { background: linear-gradient(180deg, #1e293b, #172033); border-color: #334155; box-shadow: 0 6px 14px -12px rgba(0, 0, 0, .8); }
    html.dark .dts-form .dts-info::before { opacity: .8; }
    html.dark .dts-form .dts-meta { background: linear-gradient(180deg, #172033, #131c2e) !important; border-color: #334155 !important; box-shadow: none; }
    html.dark .dts-form .dts-step:hover { background: rgba(16, 185, 129, .05); }
    html.dark .dts-form .dts-step:focus-within, html.dark .dts-form .dts-step.is-editing { background: linear-gradient(180deg, #1e293b, #17233a); border-color: rgba(16, 185, 129, .35); box-shadow: 0 16px 30px -22px rgba(0, 0, 0, .9); }
    html.dark .dts-form :is(input[type="text"], input[type="number"], select, textarea):not([data-dts-editor]) { background: #0f172a !important; border-color: #334155 !important; box-shadow: inset 0 2px 4px rgba(0, 0, 0, .4) !important; }
    html.dark .dts-form input[readonly] { background: #1e293b !important; }
    html.dark .dts-form :is([data-classification-options], [data-risk-options]) > label { background-image: linear-gradient(180deg, #1e293b, #172033); box-shadow: 0 6px 14px -10px rgba(0, 0, 0, .8); }
    html.dark .dts-form .dts-editor .tox-tinymce { border-color: #334155 !important; }
    html.dark .dts-form .dts-editor .tox .tox-editor-header { background: linear-gradient(180deg, #1e293b, #172033) !important; }
    html.dark .dts-form .dts-rich-view { background: #1e293b; border-color: rgba(251, 191, 36, .35); color: #e2e8f0; }
    html.dark .dts-form .dts-rich-view .dtsr-rich table { background: transparent; }
    html.dark .dts-form .dts-rich-view .dtsr-rich :is(td, th) { border-color: #64748b; }
    html.dark .dts-form .dts-actionbar { background-color: rgba(15, 23, 42, .85) !important; box-shadow: 0 -14px 30px -12px rgba(0, 0, 0, .8) !important; }
    html.dark .dts-form .dts-editor-hint { color: #94a3b8; }

    @media (prefers-reduced-motion: reduce) {
        .dts-form .dts-card, .dts-form .dts-step > span:first-child, .dts-form :is(input, select, textarea), .dts-form .dts-save { transition: none !important; }

    }
</style>
