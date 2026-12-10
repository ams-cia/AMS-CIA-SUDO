// Editor spreadsheet (Univer, Apache-2.0) untuk .xlsx, .xls, dan .csv. Seluruh proses berjalan di browser pengguna;
// isi file hanya dikirim ke server AMS. Baca/tulis Excel: xlsx-read.js & xlsx-write.js.
import { createUniver, LocaleType, mergeLocales } from '@univerjs/presets';
import { FormulaDataModel, UniverSheetsCorePreset } from '@univerjs/preset-sheets-core';
import coreLocale from '@univerjs/preset-sheets-core/locales/id-ID';
import { UniverSheetsFilterPreset } from '@univerjs/preset-sheets-filter';
import filterLocale from '@univerjs/preset-sheets-filter/locales/id-ID';
import { UniverSheetsSortPreset } from '@univerjs/preset-sheets-sort';
import sortLocale from '@univerjs/preset-sheets-sort/locales/id-ID';
import { UniverSheetsFindReplacePreset } from '@univerjs/preset-sheets-find-replace';
import findLocale from '@univerjs/preset-sheets-find-replace/locales/id-ID';
import { UniverSheetsDataValidationPreset } from '@univerjs/preset-sheets-data-validation';
import validationLocale from '@univerjs/preset-sheets-data-validation/locales/id-ID';
import { UniverSheetsConditionalFormattingPreset } from '@univerjs/preset-sheets-conditional-formatting';
import conditionalLocale from '@univerjs/preset-sheets-conditional-formatting/locales/id-ID';
import '@univerjs/preset-sheets-core/lib/index.css';
import '@univerjs/preset-sheets-filter/lib/index.css';
import '@univerjs/preset-sheets-sort/lib/index.css';
import '@univerjs/preset-sheets-find-replace/lib/index.css';
import '@univerjs/preset-sheets-data-validation/lib/index.css';
import '@univerjs/preset-sheets-conditional-formatting/lib/index.css';
import { readXlsx } from './xlsx-read';
import { writeXlsx } from './xlsx-write';

// Fitur yang hasilnya tidak tersimpan ke berkas Excel tidak ditampilkan (aturan yang sudah ada di berkas tetap berlaku)
const HIDDEN = [
    'sheet.menu.data-validation', 'sheet.menu.quick-date', 'sheet.menu.quick-dropdown', 'sheet.menu.conditional-formatting',
    'sheet.operation.open.conditional.formatting.panel', 'sheet.menu.paste-conditional-formatting',
    'sheet.command.add-range-protection-from-toolbar', 'sheet.contextMenu.permission', 'sheet.command.change-sheet-protection-from-sheet-bar',
    'sheet.command.add-range-protection-from-sheet-bar', 'sheet.command.view-sheet-permission-from-sheet-bar', 'sheet.command.view-sheet-permission-from-context-menu',
    'sheet.menu.sheets-sort', 'sheet.operation.insert-table-menu',
];
// Mutasi yang bukan perubahan isi (tinggi otomatis, hasil hitung, sheet aktif)
const QUIET = ['sheet.mutation.set-worksheet-row-auto-height', 'sheet.mutation.set-worksheet-active'];

async function toXlsx(bytes, extension) {
    if (extension === 'xlsx') return bytes;
    const XLSX = await import('xlsx');
    if (extension === 'csv') {
        // Teks CSV: UTF-8 (dengan/tanpa BOM) atau ANSI; pemisah , ; atau tab. Isi dibaca apa adanya (nol di depan tidak hilang)
        let text;
        try { text = new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch (e) { text = new TextDecoder('windows-1252').decode(bytes); }
        const book = XLSX.read(text.replace(/^﻿/, ''), { type: 'string', raw: true });

        return XLSX.write(book, { type: 'array', bookType: 'xlsx' });
    }

    return XLSX.write(XLSX.read(bytes, { type: 'array', cellStyles: true, cellNF: true }), { type: 'array', bookType: 'xlsx' });
}

function toCsv(snapshot, separator) {
    const sheet = snapshot.sheets[snapshot.sheetOrder[0]];
    const rows = [];
    let width = 0;
    Object.entries(sheet.cellData || {}).forEach(([r, cells]) => Object.entries(cells).forEach(([c, cell]) => {
        const value = cell?.p ? String(cell.p.body?.dataStream || '').replace(/\r\n$/, '').replace(/\r/g, '\n') : cell?.v;
        if (value === undefined || value === null || value === '') return;
        (rows[r] ??= [])[c] = cell.t === 3 ? (Number(value) ? 'TRUE' : 'FALSE') : String(value);
        width = Math.max(width, Number(c) + 1);
    }));
    const quote = (value = '') => (/["\r\n]/.test(value) || value.includes(separator) ? '"' + value.replace(/"/g, '""') + '"' : value);
    const lines = Array.from({ length: rows.length }, (_, r) => Array.from({ length: width }, (__, c) => quote(rows[r]?.[c])).join(separator));

    return new TextEncoder().encode('﻿' + lines.join('\r\n') + '\r\n');
}

export async function mount({ el, bytes, extension, title, canEdit, onDirty, note, outline }) {
    const isCsv = extension === 'csv';
    let separator = ',';
    if (isCsv) {
        const head = new TextDecoder().decode(bytes.slice(0, 4096)).split(/\r?\n/)[0] || '';
        separator = [';', '\t', ','].sort((x, y) => head.split(y).length - head.split(x).length)[0];
    }
    const { data, source, info, activeId } = await readXlsx(await toXlsx(bytes, extension), 'workbook', title);
    const { univer, univerAPI } = createUniver({
        locale: LocaleType.ID_ID,
        locales: { [LocaleType.ID_ID]: mergeLocales(coreLocale, filterLocale, sortLocale, findLocale, validationLocale, conditionalLocale) },
        darkMode: false, // lembar kerja selalu putih: tema gelap membalik warna sel sehingga menyesatkan
        presets: [
            UniverSheetsCorePreset({
                container: el, ribbonType: 'grid',
                menu: Object.fromEntries(HIDDEN.map((id) => [id, { hidden: true }])),
                formula: { initialFormulaComputing: 2 }, // NO_CALCULATION: hasil hitung dari berkas dipakai, dihitung saat ada perubahan
            }),
            UniverSheetsFilterPreset(), UniverSheetsSortPreset(), UniverSheetsFindReplacePreset(),
            UniverSheetsDataValidationPreset({ showEditOnDropdown: false, showSearchOnDropdown: false }), UniverSheetsConditionalFormattingPreset(),
        ],
    });
    data.locale = LocaleType.ID_ID;
    const book = univerAPI.createWorkbook(data);
    const first = book.getSheetBySheetId(activeId);
    if (first) book.setActiveSheet(first);

    // Operasi baris/kolom dicatat agar aturan & objek di berkas (CF, validasi, grafik, komentar) ikut bergeser saat disimpan
    const log = [];
    let tracking = false;
    const record = (id, params) => {
        const range = params?.range;
        if (!range) return;
        const rows = range.endRow - range.startRow + 1;
        const cols = range.endColumn - range.startColumn + 1;
        if (id === 'sheet.mutation.insert-row') log.push({ sheetId: params.subUnitId, dim: 'row', index: range.startRow, count: rows });
        if (id === 'sheet.mutation.remove-rows') log.push({ sheetId: params.subUnitId, dim: 'row', index: range.startRow, count: -rows });
        if (id === 'sheet.mutation.insert-col') log.push({ sheetId: params.subUnitId, dim: 'col', index: range.startColumn, count: cols });
        if (id === 'sheet.mutation.remove-col') log.push({ sheetId: params.subUnitId, dim: 'col', index: range.startColumn, count: -cols });
    };
    univerAPI.addEvent(univerAPI.Event.CommandExecuted, (event) => {
        const { id, params, options } = event;
        if (!/^(sheet|formula|defined-name|data-validation)\.mutation\./.test(id)) return;
        if (tracking) record(id, params);
        if (!tracking || QUIET.includes(id) || id.startsWith('formula.mutation') || options?.applyFormulaCalculationResult || options?.fromFormula || options?.onlyLocal) return;
        if (id.startsWith('sheet.mutation')) onDirty();
        renderOutline();
    });

    /* ---------------- Daftar sheet (panel kiri) ---------------- */
    let outlineTimer = null;
    function renderOutline() {
        clearTimeout(outlineTimer);
        outlineTimer = setTimeout(() => {
            if (!outline) return;
            const active = book.getActiveSheet()?.getSheetId();
            outline.replaceChildren(...book.getSheets().map((sheet) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'dw-node' + (sheet.getSheetId() === active ? ' is-active' : '') + (sheet.isSheetHidden() ? ' is-hidden' : '');
                const icon = document.createElement('i');
                icon.className = sheet.isSheetHidden() ? 'fa-regular fa-eye-slash' : 'fa-solid fa-table';
                button.append(icon, Object.assign(document.createElement('span'), { textContent: sheet.getSheetName() }));
                button.title = sheet.getSheetName() + (sheet.isSheetHidden() ? ' (disembunyikan)' : '');
                button.addEventListener('click', () => { if (!sheet.isSheetHidden()) book.setActiveSheet(sheet); renderOutline(); });

                return button;
            }));
        }, 120);
    }
    univerAPI.addEvent(univerAPI.Event.ActiveSheetChanged, renderOutline);
    renderOutline();

    // Mode baca: izin workbook menolak setiap perubahan (ketik, tempel, format, sheet)
    if (!canEdit) {
        await book.getWorkbookPermission().setMode('viewer');
        await book.getWorkbookPermission().setPoint(univerAPI.Enum.WorkbookPermissionPoint.CopyContent, true);
    }
    setTimeout(() => { tracking = canEdit; }, 800);

    const kept = [[info.charts, 'grafik'], [info.pivots, 'tabel pivot'], [info.images, 'gambar'], [info.comments ? 1 : 0, 'komentar']].filter(([n]) => n).map(([n, label]) => (label === 'komentar' ? label : n + ' ' + label));
    const messages = [];
    if (kept.length) messages.push(`File ini berisi ${kept.join(', ')} yang tidak ditampilkan di editor, tetapi tetap tersimpan di dalam file.`);
    if (info.locked) messages.push(`${info.locked} rumus khusus (array, tabel, atau workbook lain) ditampilkan sebagai nilai dan dihitung ulang saat dibuka di Excel.`);
    if (extension === 'xls' && canEdit) messages.push('Format lama .xls: bila disimpan, file menjadi .xlsx dan grafik, pivot, freeze pane, serta sebagian format akan hilang. Agar utuh, simpan sebagai .xlsx di Excel lalu unggah. File aslinya tetap ada di Riwayat.');
    if (isCsv && canEdit) messages.push('CSV hanya menyimpan nilai sheet pertama (tanpa rumus, warna, dan format).');
    note(messages.join(' '));

    // Rentang tumpahan rumus array yang dihitung editor
    const arrays = () => univer.__getInjector().get(FormulaDataModel).getArrayFormulaRange()?.[data.id] || {};

    return {
        async getBytes() {
            try { await book.endEditingAsync?.(true); } catch (e) { /* tidak sedang mengetik */ }
            await new Promise((resolve) => setTimeout(resolve, 250)); // hasil hitung rumus terakhir
            const snapshot = JSON.parse(JSON.stringify(book.save()));

            return isCsv ? toCsv(snapshot, separator) : writeXlsx(source, snapshot, log, arrays());
        },
        api: univerAPI,
        book,
        log,
    };
}
