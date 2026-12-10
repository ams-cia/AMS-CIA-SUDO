// Baca .xlsx menjadi data workbook Univer. Berkas asli (zip & XML-nya) disimpan di "source" agar saat menyimpan
// hanya bagian yang diubah yang ditulis ulang (xlsx-write.js): grafik, pivot, gambar, komentar, dll. tetap utuh.
import JSZip from 'jszip';
import { colIndex, parseCell, parseRange, translateFormula } from './refs';

export const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
export const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
export const kids = (el, name) => (el ? [...el.children].filter((child) => child.localName === name) : []);
export const kid = (el, name) => kids(el, name)[0] || null;
export const parseXml = (text) => {
    const doc = new DOMParser().parseFromString(text, 'application/xml');
    if (doc.getElementsByTagName('parsererror').length) throw new Error('Isi berkas Excel rusak.');

    return doc;
};
const num = (el, name, fallback = 0) => (el?.hasAttribute(name) ? Number(el.getAttribute(name)) : fallback);
const flag = (el, name, fallback = false) => (el?.hasAttribute(name) ? !['0', 'false'].includes(el.getAttribute(name)) : fallback);
const on = (parent, name) => { const el = kid(parent, name); return el ? flag(el, 'val', true) : false; };
export const normPath = (base, target) => {
    if (target.startsWith('/')) return target.slice(1);
    const parts = base.split('/').slice(0, -1);
    target.split('/').forEach((part) => { if (part === '..') parts.pop(); else if (part !== '.') parts.push(part); });

    return parts.join('/');
};
export const relsPath = (path) => path.replace(/([^/]+)$/, '_rels/$1.rels');

export const BORDERS = ['none', 'thin', 'hair', 'dotted', 'dashed', 'dashDot', 'dashDotDot', 'double', 'medium', 'mediumDashed', 'mediumDashDot', 'mediumDashDotDot', 'slantDashDot', 'thick'];
export const BUILTIN_FORMATS = {
    1: '0', 2: '0.00', 3: '#,##0', 4: '#,##0.00', 9: '0%', 10: '0.00%', 11: '0.00E+00', 12: '# ?/?', 13: '# ??/??', 14: 'dd/mm/yyyy', 15: 'd-mmm-yy', 16: 'd-mmm', 17: 'mmm-yy',
    18: 'h:mm AM/PM', 19: 'h:mm:ss AM/PM', 20: 'h:mm', 21: 'h:mm:ss', 22: 'dd/mm/yyyy h:mm', 37: '#,##0;(#,##0)', 38: '#,##0;[Red](#,##0)', 39: '#,##0.00;(#,##0.00)', 40: '#,##0.00;[Red](#,##0.00)',
    41: '_(* #,##0_);_(* (#,##0);_(* "-"_);_(@_)', 42: '_($* #,##0_);_($* (#,##0);_($* "-"_);_(@_)', 43: '_(* #,##0.00_);_(* (#,##0.00);_(* "-"??_);_(@_)', 44: '_($* #,##0.00_);_($* (#,##0.00);_($* "-"??_);_(@_)',
    45: 'mm:ss', 46: '[h]:mm:ss', 47: 'mm:ss.0', 48: '##0.0E+0', 49: '@',
};
const INDEXED = ('000000 FFFFFF FF0000 00FF00 0000FF FFFF00 FF00FF 00FFFF 000000 FFFFFF FF0000 00FF00 0000FF FFFF00 FF00FF 00FFFF 800000 008000 000080 808000 800080 008080 C0C0C0 808080 9999FF 993366 FFFFCC CCFFFF 660066 FF8080 0066CC CCCCFF '
    + '000080 FF00FF FFFF00 00FFFF 800080 800000 008080 0000FF 00CCFF CCFFFF CCFFCC FFFF99 99CCFF FF99CC CC99FF FFCC99 3366FF 33CCCC 99CC00 FFCC00 FF9900 FF6600 666699 969696 003366 339966 003300 333300 993300 993366 333399 333333').split(' ');
const THEME_DEFAULT = ['FFFFFF', '000000', 'E7E6E6', '44546A', '4472C4', 'ED7D31', 'A5A5A5', 'FFC000', '5B9BD5', '70AD47', '0563C1', '954F72'];

// Warna tema + tint (ECMA-376: terang/gelap pada ruang HLS)
function tinted(hex, tint) {
    if (!tint) return hex;
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    let l = (max + min) / 2;
    const d = max - min;
    const s = d === 0 ? 0 : d / (1 - Math.abs(2 * l - 1));
    let h = 0;
    if (d) h = max === r ? ((g - b) / d + 6) % 6 : (max === g ? (b - r) / d + 2 : (r - g) / d + 4);
    l = tint < 0 ? l * (1 + tint) : l * (1 - tint) + tint;
    const c = (1 - Math.abs(2 * l - 1)) * s;
    const x = c * (1 - Math.abs((h % 2) - 1));
    const m = l - c / 2;
    const rgb = [[c, x, 0], [x, c, 0], [0, c, x], [0, x, c], [x, 0, c], [c, 0, x]][Math.floor(h) % 6];

    return rgb.map((v) => Math.round(Math.min(1, Math.max(0, v + m)) * 255).toString(16).padStart(2, '0')).join('').toUpperCase();
}

/** Gaya sel: elemen styles.xml <-> IStyleData Univer. */
export class Styles {
    constructor(doc, theme) {
        this.doc = doc;
        this.theme = theme;
        const root = doc.documentElement;
        this.part = (name) => kid(root, name);
        this.fonts = kids(this.part('fonts'), 'font');
        this.fills = kids(this.part('fills'), 'fill');
        this.borders = kids(this.part('borders'), 'border');
        this.xfs = kids(this.part('cellXfs'), 'xf');
        this.dxfs = kids(this.part('dxfs'), 'dxf');
        this.formats = new Map(kids(this.part('numFmts'), 'numFmt').map((el) => [num(el, 'numFmtId'), el.getAttribute('formatCode')]));
        const custom = kids(kid(this.part('colors'), 'indexedColors'), 'rgbColor').map((el) => el.getAttribute('rgb').slice(-6));
        this.indexed = custom.length ? custom.concat(INDEXED.slice(custom.length)) : INDEXED;
        this.cache = new Map();
    }

    color(el) {
        if (!el || flag(el, 'auto')) return null;
        if (el.hasAttribute('rgb')) return '#' + tinted(el.getAttribute('rgb').slice(-6).toUpperCase(), num(el, 'tint'));
        if (el.hasAttribute('theme')) return '#' + tinted(this.theme[num(el, 'theme')] || '000000', num(el, 'tint'));
        if (el.hasAttribute('indexed')) return this.indexed[num(el, 'indexed')] ? '#' + tinted(this.indexed[num(el, 'indexed')], num(el, 'tint')) : null;

        return null;
    }

    font(el) {
        const style = {};
        if (!el) return style;
        const name = (kid(el, 'name') || kid(el, 'rFont'))?.getAttribute('val');
        if (name) style.ff = name;
        if (kid(el, 'sz')) style.fs = num(kid(el, 'sz'), 'val', 11);
        if (on(el, 'b')) style.bl = 1;
        if (on(el, 'i')) style.it = 1;
        const u = kid(el, 'u');
        if (u && u.getAttribute('val') !== 'none') style.ul = { s: 1, ...(u.getAttribute('val')?.startsWith('double') ? { t: 10 } : {}) };
        if (on(el, 'strike')) style.st = { s: 1 };
        const color = this.color(kid(el, 'color'));
        if (color && color !== '#000000') style.cl = { rgb: color };
        const va = kid(el, 'vertAlign')?.getAttribute('val');
        if (va === 'subscript') style.va = 2;
        if (va === 'superscript') style.va = 3;

        return style;
    }

    fill(el, dxf = false) {
        const pattern = kid(el, 'patternFill');
        if (!pattern) return {};
        const type = pattern.getAttribute('patternType');
        if (dxf) { const color = this.color(kid(pattern, 'bgColor')) || this.color(kid(pattern, 'fgColor')); return color ? { bg: { rgb: color } } : {}; }
        if (!type || type === 'none' || type === 'gray125') return {};
        const color = this.color(kid(pattern, 'fgColor')) || (type === 'solid' ? null : this.color(kid(pattern, 'bgColor')));

        return color ? { bg: { rgb: color } } : {};
    }

    border(el) {
        const bd = {};
        [['t', 'top'], ['r', 'right'], ['b', 'bottom'], ['l', 'left']].forEach(([key, name]) => {
            const side = kid(el, name);
            const style = BORDERS.indexOf(side?.getAttribute('style') || 'none');
            if (style > 0) bd[key] = { s: style, cl: { rgb: this.color(kid(side, 'color')) || '#000000' } };
        });

        return Object.keys(bd).length ? { bd } : {};
    }

    alignment(el) {
        const style = {};
        const h = { left: 1, center: 2, centerContinuous: 2, right: 3, justify: 4, distributed: 6 }[el?.getAttribute('horizontal')];
        if (h) style.ht = h;
        const v = { top: 1, center: 2, justify: 2, distributed: 2, bottom: 3 }[el?.getAttribute('vertical')];
        if (v) style.vt = v;
        if (flag(el, 'wrapText')) style.tb = 3;
        const rotation = num(el, 'textRotation');
        if (rotation === 255) style.tr = { a: 0, v: 1 };
        else if (rotation) style.tr = { a: rotation <= 90 ? -rotation : rotation - 90 };
        const indent = num(el, 'indent');
        if (indent) style.pd = h === 3 ? { r: 2 + indent * 9 } : { l: 2 + indent * 9 };

        return style;
    }

    format(id) {
        const pattern = this.formats.get(id) ?? BUILTIN_FORMATS[id];

        return pattern && pattern !== 'General' ? { n: { pattern } } : {};
    }

    /** IStyleData untuk cellXfs[index]. */
    style(index) {
        if (!this.cache.has(index)) {
            const xf = this.xfs[index];
            this.cache.set(index, xf ? {
                ...this.font(this.fonts[num(xf, 'fontId')]),
                ...this.fill(this.fills[num(xf, 'fillId')]),
                ...this.border(this.borders[num(xf, 'borderId')]),
                ...this.format(num(xf, 'numFmtId')),
                ...this.alignment(kid(xf, 'alignment')),
            } : {});
        }

        return this.cache.get(index);
    }

    /** Gaya conditional formatting (dxf). */
    dxf(index) {
        const el = this.dxfs[index];

        return el ? { ...this.font(kid(el, 'font')), ...this.fill(kid(el, 'fill'), true) } : {};
    }
}

/* ---------------- Teks ---------------- */

// <si> / <is>: teks polos, atau dokumen rich text bila memiliki beberapa format
function readText(el, styles) {
    const runs = kids(el, 'r');
    const text = (runs.length ? runs.map((run) => kid(run, 't')?.textContent || '') : [kid(el, 't')?.textContent || '']).join('').replace(/\r\n?/g, '\n');
    if (!runs.length || !text) return { text };
    let at = 0;
    const textRuns = runs.map((run) => {
        const length = (kid(run, 't')?.textContent || '').replace(/\r\n?/g, '\n').length;
        const item = { st: at, ed: at + length, ts: styles.font(kid(run, 'rPr')) };
        at += length;

        return item;
    }).filter((run) => run.ed > run.st);

    return { text, textRuns };
}

export const richDocument = (text, textRuns) => {
    const stream = text.replace(/\n/g, '\r') + '\r\n';
    const paragraphs = [...stream].map((ch, i) => (ch === '\r' ? { startIndex: i } : null)).filter(Boolean);

    return {
        id: 'd', documentStyle: {}, drawings: {}, drawingsOrder: [], settings: {},
        body: { dataStream: stream, textRuns, paragraphs, sectionBreaks: [{ startIndex: stream.length - 1 }], tables: [], customRanges: [], customDecorations: [], customBlocks: [] },
    };
};

// Rumus dengan referensi tabel / workbook lain tidak dapat dihitung editor: ditampilkan sebagai nilai (rumus aslinya tetap di berkas)
const isOpaque = (formula) => /\[/.test(formula.replace(/"(?:[^"]|"")*"/g, ''));
const cleanFormula = (formula) => formula.replace(/_xlfn\.|_xlws\.|_xlpm\./g, '');

function errorValue(text) { return { v: text, t: 1 }; }

/* ---------------- Sheet ---------------- */

function readSheet(doc, id, name, hidden, styles, strings, info) {
    const root = doc.documentElement;
    const format = kid(root, 'sheetFormatPr');
    const view = kid(kid(root, 'sheetViews'), 'sheetView');
    const pane = kid(view, 'pane');
    const defaultRow = Math.round((num(format, 'defaultRowHeight', 15) * 96) / 72);
    const defaultCol = format?.hasAttribute('defaultColWidth') ? Math.max(8, Math.floor(num(format, 'defaultColWidth') * 7 + 0.5)) : Math.ceil((num(format, 'baseColWidth', 8) * 7 + 5) / 8) * 8;
    const cellData = {};
    const rowData = {};
    const columnData = {};
    const base = new Map();
    const shared = new Map();
    const arrays = [];
    let maxRow = 0;
    let maxCol = 0;

    let rowAt = -1;
    kids(kid(root, 'sheetData'), 'row').forEach((row) => {
        rowAt = row.hasAttribute('r') ? num(row, 'r') - 1 : rowAt + 1;
        const r = rowAt;
        const data = {};
        if (row.hasAttribute('ht')) { data.h = Math.round((num(row, 'ht') * 96) / 72); data.ia = flag(row, 'customHeight') ? 0 : 1; if (data.ia) data.ah = data.h; }
        if (flag(row, 'hidden')) data.hd = 1;
        if (flag(row, 'customFormat') && row.hasAttribute('s')) data.s = 'x' + num(row, 's');
        if (Object.keys(data).length) rowData[r] = data;
        let colAt = -1;
        kids(row, 'c').forEach((c) => {
            const at = c.hasAttribute('r') ? parseCell(c.getAttribute('r')) : { row: r, col: colAt + 1 };
            colAt = at.col;
            const cell = {};
            const type = c.getAttribute('t') || 'n';
            const raw = kid(c, 'v')?.textContent;
            const s = num(c, 's');
            cell.s = 'x' + s;
            if (type === 's' && raw !== undefined) {
                const item = strings[Number(raw)] || { text: '' };
                cell.v = item.text;
                cell.t = 1;
                if (item.textRuns) cell.p = richDocument(item.text, item.textRuns);
            } else if (type === 'inlineStr') {
                const item = readText(kid(c, 'is'), styles);
                cell.v = item.text;
                cell.t = 1;
                if (item.textRuns) cell.p = richDocument(item.text, item.textRuns);
            } else if (raw !== undefined && raw !== '') {
                if (type === 'str') { cell.v = raw; cell.t = 1; } else if (type === 'b') { cell.v = Number(raw); cell.t = 3; } else if (type === 'e') Object.assign(cell, errorValue(raw)); else if (type === 'd') { cell.v = raw; cell.t = 1; } else { cell.v = Number(raw); cell.t = 2; }
            }
            const f = kid(c, 'f');
            if (f) {
                const kind = f.getAttribute('t');
                let formula = f.textContent;
                if (kind === 'shared') {
                    const si = f.getAttribute('si');
                    if (formula) shared.set(si, { formula, row: at.row, col: at.col });
                    else if (shared.has(si)) { const m = shared.get(si); formula = translateFormula(m.formula, at.row - m.row, at.col - m.col); }
                }
                const multi = kind === 'array' && (f.getAttribute('ref') || '').includes(':') && !/^([^:]+):\1$/.test(f.getAttribute('ref'));
                if (multi) arrays.push(f.getAttribute('ref'));
                if (kind === 'dataTable' || multi || !formula || isOpaque(formula)) info.locked++;
                else cell.f = '=' + cleanFormula(formula);
            }
            (cellData[at.row] ??= {})[at.col] = cell;
            base.set(at.row + ',' + at.col, { v: cell.v, t: cell.t, f: cell.f, p: cell.p ? JSON.stringify([cell.p.body.dataStream, cell.p.body.textRuns]) : undefined, s: c.hasAttribute('s') ? s : 0, locked: !!f && !cell.f, array: !!cell.f && f.getAttribute('t') === 'array' });
            maxRow = Math.max(maxRow, at.row);
            maxCol = Math.max(maxCol, at.col);
            info.cells++;
        });
        maxRow = Math.max(maxRow, r);
    });

    const merges = kids(kid(root, 'mergeCells'), 'mergeCell').map((el) => parseRange(el.getAttribute('ref'))).filter(Boolean);
    merges.forEach((range) => { maxRow = Math.max(maxRow, range.endRow); maxCol = Math.max(maxCol, range.endColumn); });
    const cols = kids(kid(root, 'cols'), 'col');
    cols.forEach((el) => { if (num(el, 'max') <= 200) maxCol = Math.max(maxCol, num(el, 'max') - 1); });
    const rowCount = Math.min(1048576, Math.max(200, maxRow + 100));
    const columnCount = Math.min(16384, Math.max(26, maxCol + 10));
    cols.forEach((el) => {
        for (let c = num(el, 'min') - 1; c < Math.min(num(el, 'max'), columnCount); c++) {
            const data = {};
            if (el.hasAttribute('width')) data.w = Math.max(0, Math.floor(((256 * num(el, 'width') + Math.floor(128 / 7)) / 256) * 7));
            if (flag(el, 'hidden')) { data.hd = 1; if (!data.w) data.w = defaultCol; }
            if (el.hasAttribute('style') && num(el, 'style')) data.s = 'x' + num(el, 'style');
            columnData[c] = data;
        }
    });

    const frozen = ['frozen', 'frozenSplit'].includes(pane?.getAttribute('state'));
    const xSplit = frozen ? num(pane, 'xSplit') : 0;
    const ySplit = frozen ? num(pane, 'ySplit') : 0;
    const tab = styles.color(kid(kid(root, 'sheetPr'), 'tabColor'));

    return {
        base,
        arrays,
        sheet: {
            id, name, hidden, tabColor: tab || '', rowCount, columnCount, zoomRatio: Math.min(4, Math.max(0.1, num(view, 'zoomScale', 100) / 100)),
            defaultRowHeight: defaultRow, defaultColumnWidth: defaultCol, scrollTop: 0, scrollLeft: 0,
            freeze: { xSplit, ySplit, startRow: ySplit ? ySplit : -1, startColumn: xSplit ? xSplit : -1 },
            mergeData: merges, cellData, rowData, columnData,
            showGridlines: flag(view, 'showGridLines', true) ? 1 : 0, rowHeader: { width: 46 }, columnHeader: { height: 20 }, rightToLeft: flag(view, 'rightToLeft') ? 1 : 0,
        },
    };
}

/* ---------------- Aturan tampilan: conditional formatting & daftar pilihan ---------------- */

const rangesOf = (sqref) => (sqref || '').split(/\s+/).map(parseRange).filter(Boolean);
const numeric = (text) => (text !== undefined && text !== null && text !== '' && !Number.isNaN(Number(text)) ? Number(text) : null);
const plainText = (text) => (/^"(?:[^"]|"")*"$/.test(text || '') ? text.slice(1, -1).replace(/""/g, '"') : null);

function readConditional(doc, styles, sheetId) {
    const rules = [];
    kids(doc.documentElement, 'conditionalFormatting').forEach((block) => {
        const ranges = rangesOf(block.getAttribute('sqref'));
        kids(block, 'cfRule').forEach((el) => {
            const type = el.getAttribute('type');
            const formulas = kids(el, 'formula').map((f) => f.textContent);
            const style = el.hasAttribute('dxfId') ? styles.dxf(num(el, 'dxfId')) : {};
            const highlight = (extra) => ({ type: 'highlightCell', style, ...extra });
            let rule = null;
            if (type === 'cellIs') {
                const values = formulas.map(numeric);
                const operator = el.getAttribute('operator');
                if (values.length && values.every((v) => v !== null)) rule = highlight({ subType: 'number', operator, value: /etween$/.test(operator) ? values.slice(0, 2) : values[0] });
                else if (plainText(formulas[0]) !== null && ['equal', 'notEqual'].includes(operator)) rule = highlight({ subType: 'text', operator, value: plainText(formulas[0]) });
                else if (formulas.length && ranges.length && !/etween$/.test(operator) && !isOpaque(formulas[0])) {
                    const sign = { equal: '=', notEqual: '<>', greaterThan: '>', lessThan: '<', greaterThanOrEqual: '>=', lessThanOrEqual: '<=' }[operator];
                    const cell = block.getAttribute('sqref').split(/[\s:]/)[0];
                    if (sign) rule = highlight({ subType: 'formula', value: `=${cell}${sign}(${cleanFormula(formulas[0])})` });
                }
            } else if (type === 'expression' && formulas[0] && !isOpaque(formulas[0])) rule = highlight({ subType: 'formula', value: '=' + cleanFormula(formulas[0]) });
            else if (['containsText', 'notContainsText', 'beginsWith', 'endsWith'].includes(type) && el.hasAttribute('text')) rule = highlight({ subType: 'text', operator: type === 'notContainsText' ? 'notContainsText' : type, value: el.getAttribute('text') });
            else if (type === 'containsBlanks') rule = highlight({ subType: 'text', operator: 'containsBlanks' });
            else if (type === 'notContainsBlanks') rule = highlight({ subType: 'text', operator: 'notContainsBlanks' });
            else if (type === 'duplicateValues') rule = highlight({ subType: 'duplicateValues' });
            else if (type === 'uniqueValues') rule = highlight({ subType: 'uniqueValues' });
            else if (type === 'top10') rule = highlight({ subType: 'rank', isBottom: flag(el, 'bottom'), isPercent: flag(el, 'percent'), value: num(el, 'rank', 10) });
            else if (type === 'colorScale' || type === 'dataBar') {
                const box = kid(el, type);
                const values = kids(box, 'cfvo').map((v) => ({ type: v.getAttribute('type'), value: numeric(v.getAttribute('val')) ?? v.getAttribute('val') ?? undefined }));
                const colors = kids(box, 'color').map((c) => styles.color(c) || '#FFFFFF');
                if (type === 'colorScale' && values.length === colors.length) rule = { type, config: values.map((value, index) => ({ index, color: colors[index], value })) };
                if (type === 'dataBar' && values.length === 2) rule = { type, isShowValue: flag(box, 'showValue', true), config: { min: values[0], max: values[1], isGradient: true, positiveColor: colors[0], nativeColor: '#FF0000' } };
            }
            if (rule && ranges.length) rules.push({ cfId: `${sheetId}-cf${rules.length}`, ranges, stopIfTrue: flag(el, 'stopIfTrue'), rule, priority: num(el, 'priority', 1) });
        });
    });

    return rules.sort((a, b) => a.priority - b.priority).map(({ priority, ...rule }) => rule);
}

function readValidations(doc, sheetId) {
    return kids(kid(doc.documentElement, 'dataValidations'), 'dataValidation').map((el, i) => {
        // Excel dapat membungkus formula1 di dalam mc:AlternateContent
        const formula1 = (kid(el, 'formula1') || el.getElementsByTagNameNS('*', 'formula1')[0])?.textContent || '';
        if (el.getAttribute('type') !== 'list' || flag(el, 'showDropDown') || !formula1 || isOpaque(formula1)) return null;
        const list = plainText(formula1);

        return {
            uid: `${sheetId}-dv${i}`, type: 'list', ranges: rangesOf(el.getAttribute('sqref')), formula1: list === null ? '=' + cleanFormula(formula1) : list,
            allowBlank: flag(el, 'allowBlank', true), showDropDown: true, showErrorMessage: false, errorStyle: 2, renderMode: 1,
        };
    }).filter((rule) => rule && rule.ranges.length);
}

/* ---------------- Workbook ---------------- */

export async function readXlsx(buffer, id, name) {
    const zip = await JSZip.loadAsync(buffer);
    const text = async (path) => (zip.file(path) ? zip.file(path).async('string') : null);
    const rootRels = parseXml((await text('_rels/.rels')) || '<r/>');
    const bookPath = normPath('', [...rootRels.documentElement.children].find((el) => /\/officeDocument$/.test(el.getAttribute('Type')))?.getAttribute('Target') || 'xl/workbook.xml');
    const bookXml = await text(bookPath);
    if (!bookXml) throw new Error('Berkas ini bukan workbook Excel yang sah (mungkin dilindungi kata sandi).');
    const book = parseXml(bookXml);
    const bookRels = parseXml((await text(relsPath(bookPath))) || '<r/>');
    const rels = new Map([...bookRels.documentElement.children].map((el) => [el.getAttribute('Id'), { type: el.getAttribute('Type'), path: normPath(bookPath, el.getAttribute('Target')) }]));
    const byType = (suffix) => [...rels.values()].find((rel) => rel.type.endsWith('/' + suffix))?.path;

    const themeXml = byType('theme') ? await text(byType('theme')) : null;
    let theme = THEME_DEFAULT;
    if (themeXml) {
        const scheme = parseXml(themeXml).getElementsByTagNameNS('*', 'clrScheme')[0];
        const pick = (key) => { const el = kid(scheme, key)?.firstElementChild; return (el?.getAttribute('lastClr') || el?.getAttribute('val') || '000000').slice(-6).toUpperCase(); };
        if (scheme) theme = ['lt1', 'dk1', 'lt2', 'dk2', 'accent1', 'accent2', 'accent3', 'accent4', 'accent5', 'accent6', 'hlink', 'folHlink'].map(pick);
    }
    const stylesPath = byType('styles') || 'xl/styles.xml';
    const stylesDoc = parseXml((await text(stylesPath)) || `<styleSheet xmlns="${NS}"><fonts><font><sz val="11"/><name val="Calibri"/></font></fonts><fills><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders><border/></borders><cellStyleXfs><xf/></cellStyleXfs><cellXfs><xf/></cellXfs></styleSheet>`);
    const styles = new Styles(stylesDoc, theme);
    const sst = byType('sharedStrings') ? await text(byType('sharedStrings')) : null;
    const strings = sst ? kids(parseXml(sst).documentElement, 'si').map((si) => readText(si, styles)) : [];

    const info = { cells: 0, locked: 0, charts: 0, pivots: 0, images: 0, comments: 0 };
    Object.keys(zip.files).forEach((path) => {
        if (/^xl\/charts\/chart[^/]*\.xml$|^xl\/charts\/chartEx/.test(path)) info.charts++;
        if (/^xl\/pivotTables\/pivotTable[^/]*\.xml$/.test(path)) info.pivots++;
        if (/^xl\/media\//.test(path)) info.images++;
        if (/^xl\/comments[^/]*\.xml$|^xl\/threadedComments\/[^/]+\.xml$/.test(path)) info.comments++;
    });

    const sheets = {};
    const sheetOrder = [];
    const source = { bytes: buffer, bookPath, book, bookRels, stylesPath, styles, parts: new Map(), other: new Map() };
    const conditional = {};
    const validations = {};
    for (const [i, el] of kids(kid(book.documentElement, 'sheets'), 'sheet').entries()) {
        const rel = rels.get(el.getAttributeNS(REL, 'id') || el.getAttribute('r:id'));
        const sheetId = 'sheet-' + (i + 1);
        const title = el.getAttribute('name');
        const state = { hidden: 1, veryHidden: 2 }[el.getAttribute('state')] || 0;
        const xml = rel && rel.type.endsWith('/worksheet') ? await text(rel.path) : null;
        if (!xml) { source.other.set(i, el); continue; } // chartsheet / dialogsheet: tidak tampil di editor, tetap disimpan
        const doc = parseXml(xml);
        const part = readSheet(doc, sheetId, title, state, styles, strings, info);
        sheets[sheetId] = part.sheet;
        sheetOrder.push(sheetId);
        source.parts.set(sheetId, {
            path: rel.path, doc, el, name: title, base: part.base, arrays: part.arrays, hidden: state, tabColor: part.sheet.tabColor, freeze: JSON.stringify(part.sheet.freeze), showGridlines: part.sheet.showGridlines,
            merges: part.sheet.mergeData.map((m) => [m.startRow, m.startColumn, m.endRow, m.endColumn].join()).sort().join(';'),
            rows: JSON.parse(JSON.stringify(part.sheet.rowData)), cols: JSON.parse(JSON.stringify(part.sheet.columnData)), defaultCol: part.sheet.defaultColumnWidth,
        });
        const cf = readConditional(doc, styles, sheetId);
        if (cf.length) conditional[sheetId] = cf;
        const dv = readValidations(doc, sheetId);
        if (dv.length) validations[sheetId] = dv;
    }
    if (!sheetOrder.length) throw new Error('Workbook ini tidak memiliki sheet yang dapat dibuka.');

    const defined = {};
    kids(kid(book.documentElement, 'definedNames'), 'definedName').forEach((el, i) => {
        const key = el.getAttribute('name');
        if (key.startsWith('_xlnm.') || flag(el, 'hidden') || isOpaque(el.textContent) || el.textContent.includes('#REF!')) return;
        const local = el.hasAttribute('localSheetId') ? 'sheet-' + (num(el, 'localSheetId') + 1) : 'AllDefaultWorkbook';
        defined['dn' + i] = { id: 'dn' + i, name: key, formulaOrRefString: el.textContent, comment: '', localSheetId: local, hidden: false };
    });
    source.names = new Set(Object.keys(defined));

    const styleMap = {};
    styles.xfs.forEach((_, i) => { styleMap['x' + i] = { ...styles.style(i) }; });
    const active = num(kid(kid(book.documentElement, 'bookViews'), 'workbookView'), 'activeTab');
    const activeId = sheets['sheet-' + (active + 1)] ? 'sheet-' + (active + 1) : sheetOrder.find((key) => !sheets[key].hidden) || sheetOrder[0];

    return {
        info, source, activeId,
        data: {
            id, name, appVersion: '1.5.2', locale: 'idID', styles: styleMap, sheetOrder, sheets, defaultStyle: { ...styles.style(0), vt: 3 },
            ...(flag(kid(book.documentElement, 'workbookPr'), 'date1904') ? { dateSystem: 1 } : {}),
            resources: [
                { name: 'SHEET_CONDITIONAL_FORMATTING_PLUGIN', data: JSON.stringify(conditional) },
                { name: 'SHEET_DATA_VALIDATION_PLUGIN', data: JSON.stringify(validations) },
                { name: 'SHEET_DEFINED_NAME_PLUGIN', data: JSON.stringify(defined) },
            ],
        },
    };
}

export { colIndex, flag, num };
