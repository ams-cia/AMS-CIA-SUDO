// Shortcut Excel & Word yang belum dikenal (atau dipakai lain oleh) ONLYOFFICE, dipasang di dalam iframe editor.
// Shortcut yang sudah sama dengan Excel/Word dibiarkan ditangani ONLYOFFICE. Ctrl+N / Ctrl+T / Ctrl+W milik browser.

/** Kode tombol fisik + pengubah, mis. "C+KeyD", "CS+Digit9", "AS+ArrowRight", "+F5". */
const combo = (event) => (event.ctrlKey || event.metaKey ? 'C' : '') + (event.shiftKey ? 'S' : '') + (event.altKey ? 'A' : '') + '+' + event.code;
// Tombol yang memicu fungsi browser (muat ulang, bookmark, cari, unduhan, …) tidak pernah sampai ke browser
const BROWSER = new Set(['C+KeyD', 'C+KeyE', 'C+KeyG', 'CS+KeyG', 'C+KeyJ', 'C+KeyO', 'C+KeyR', 'CS+KeyR', 'C+KeyU', 'C+KeyK', 'C+KeyH', 'C+KeyL', '+F1', '+F3', '+F5', 'C+F5', 'S+F5', '+F7', 'S+F7']);

// Jendela sisip/hapus sel hanya dikenal antarmuka ONLYOFFICE lewat Ctrl+Shift+= / Ctrl+Shift+-
function press(win, keyCode) {
    const event = new win.KeyboardEvent('keydown', { ctrlKey: true, shiftKey: true, bubbles: true, cancelable: true });
    Object.defineProperty(event, 'keyCode', { get: () => keyCode });
    win.document.dispatchEvent(event);
}

function sheetShortcuts(win, api) {
    const { Asc } = win;
    const bounds = () => {
        const { r1, c1, r2, c2 } = api.wb.getWorksheet().model.selectionRange.getLast();

        return { r1, c1, r2, c2 };
    };
    const address = ({ r1, c1, r2, c2 }) => new Asc.Range(c1, r1, c2, r2).getName();
    // Isi dari sel sumber: bila hanya satu baris/kolom yang dipilih, sumbernya baris di atas / kolom di kiri (seperti Excel)
    const fill = (type, axis) => {
        const range = bounds();
        const single = axis === 'r' ? range.r1 === range.r2 : range.c1 === range.c2;
        if (!single) { api.asc_FillCells(type); return; }
        if (range[axis + '1'] === 0) return;
        api.asc_findCell(address({ ...range, [axis + '1']: range[axis + '1'] - 1 }));
        api.asc_FillCells(type);
        api.asc_findCell(address(range));
    };
    const borders = (style) => {
        const list = [];
        if (style) ['Left', 'Top', 'Right', 'Bottom'].forEach((side) => { list[Asc.c_oAscBorderOptions[side]] = new Asc.asc_CBorder(Asc.c_oAscBorderStyles.Thin, new Asc.asc_CColor(0, 0, 0)); });
        api.asc_setCellBorders(list);
    };
    const rows = () => api.asc_getCellInfo().asc_getSelectionType() !== Asc.c_oAscSelectionType.RangeCol;
    // null = sel biasa (bukan baris/kolom penuh): dikelompokkan per baris; undefined = tidak dapat
    const outline = (remove) => {
        const axis = api.asc_checkAddGroup(remove);
        if (axis !== undefined) api[remove ? 'asc_ungroup' : 'asc_group'](axis ?? rows());
    };
    const sheet = (step) => {
        let index = api.asc_getActiveWorksheetIndex() + step;
        while (index >= 0 && index < api.asc_getWorksheetsCount() && api.asc_isWorksheetHidden(index)) index += step;
        if (index >= 0 && index < api.asc_getWorksheetsCount()) api.asc_showWorksheet(index);
    };
    const goTo = () => { const box = win.document.getElementById('ce-cell-name'); box?.focus(); box?.select(); };
    const newSheet = () => {
        const names = Array.from({ length: api.asc_getWorksheetsCount() }, (_, index) => api.asc_getWorksheetName(index).toLowerCase());
        let number = names.length + 1;
        while (names.includes('lembar' + number)) number++;
        api.asc_addWorksheet('Lembar' + number);
    };
    const bold = () => api.asc_setCellBold(!api.asc_getCellInfo().asc_getXfs().asc_getFontBold());
    const italic = () => api.asc_setCellItalic(!api.asc_getCellInfo().asc_getXfs().asc_getFontItalic());
    const underline = () => api.asc_setCellUnderline(api.asc_getCellInfo().asc_getXfs().asc_getFontUnderline() ? Asc.EUnderline.underlineNone : Asc.EUnderline.underlineSingle);

    return {
        'C+KeyD': () => fill(Asc.c_oAscFillType.fillDown, 'r'),
        'C+KeyR': () => fill(Asc.c_oAscFillType.fillRight, 'c'),
        'C+Digit9': () => api.asc_hideRows(), 'CS+Digit9': () => api.asc_showRows(),
        'C+Digit0': () => api.asc_hideColumns(), 'CS+Digit0': () => api.asc_showColumns(),
        'C+Digit2': bold, 'C+Digit3': italic, 'C+Digit4': underline,
        'C+Minus': () => press(win, 189), 'C+NumpadSubtract': () => press(win, 189),
        'C+NumpadAdd': () => press(win, 187),
        'CS+Digit7': () => borders(true), 'CS+Minus': () => borders(false),
        'SA+ArrowRight': () => outline(false), 'SA+ArrowLeft': () => outline(true),
        'CS+Digit1': () => api.asc_setCellFormat('#,##0.00'), 'CS+Digit5': () => api.asc_setCellFormat('0%'),
        'C+PageDown': () => sheet(1), 'C+PageUp': () => sheet(-1), 'CS+PageDown': () => sheet(1), 'CS+PageUp': () => sheet(-1),
        'CS+Period': () => api.asc_increaseFontSize(), 'CS+Comma': () => api.asc_decreaseFontSize(),
        '+F5': goTo, 'C+KeyG': goTo,
        'S+F11': newSheet,
    };
}

function wordShortcuts(win, api) {
    const { Asc } = win;
    const key = (type) => () => api.executeShortcut(Asc.c_oAscDocumentShortcutType[type]);
    const spacing = (value) => () => api.put_PrLineSpacing(1, value); // 1 = kelipatan baris
    let letters = 0;
    const changeCase = () => {
        const { LowerCase, UpperCase, CapitalizeWords } = Asc.c_oAscChangeTextCaseType;
        api.asc_ChangeTextCase([LowerCase, UpperCase, CapitalizeWords][letters++ % 3]);
    };

    return {
        'C+Digit1': spacing(1), 'C+Digit2': spacing(2), 'C+Digit5': spacing(1.5),
        'C+Equal': key('Subscript'), 'CS+Equal': key('Superscript'),
        'CS+Period': key('IncreaseFontSize'), 'CS+Comma': key('DecreaseFontSize'),
        'CA+Digit1': key('ApplyHeading1'), 'CA+Digit2': key('ApplyHeading2'), 'CA+Digit3': key('ApplyHeading3'),
        'CS+KeyC': key('CopyFormat'),
        'CS+KeyE': () => api.asc_SetLocalTrackRevisions(!api.asc_IsTrackRevisions()),
        'S+F3': changeCase,
        '+F5': () => win.document.querySelector('#id-search button, #slot-btn-search button')?.click(),
    };
}

export function attachShortcuts(win, api, isSheet, onSave) {
    const table = isSheet ? sheetShortcuts(win, api) : wordShortcuts(win, api);
    win.addEventListener('keydown', (event) => {
        const pressed = combo(event);
        if (pressed === 'C+KeyS') { event.preventDefault(); event.stopImmediatePropagation(); onSave(); return; }
        if (BROWSER.has(pressed)) event.preventDefault();
        const target = event.target;
        const typing = target?.matches?.('input, textarea, [contenteditable="true"]') && !['area_id', 'ce-cell-content'].includes(target.id);
        const action = table[pressed];
        if (!action || typing || (isSheet && api.asc_getCellEditMode())) return;
        if (win.document.querySelector('.modals-mask:not([style*="display: none"])')) return; // dialog sedang terbuka
        event.preventDefault();
        event.stopImmediatePropagation();
        try { action(); } catch (error) { console.error(error); }
    }, true);
}
