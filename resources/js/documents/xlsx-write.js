import JSZip from 'jszip';
// Simpan workbook Univer ke .xlsx dengan menambal berkas asli: hanya sel, gaya, baris/kolom, gabungan sel, pembekuan,
// dan daftar sheet yang berubah yang ditulis ulang. Bagian lain (grafik, pivot, gambar, komentar, conditional
// formatting, validasi, pengaturan cetak) dipertahankan; alamatnya digeser bila ada baris/kolom disisipkan atau dihapus.
import { a1, colName, needsArray, parseCell, quoteSheet, rangeText, renameSheetInFormula, shiftFormula, shiftSpan, shiftSqref, translateFormula } from './refs';
import { BORDERS, BUILTIN_FORMATS, NS, REL, flag, kid, kids, normPath, num, parseXml, relsPath } from './xlsx-read';

const XML = 'http://www.w3.org/XML/1998/namespace';
const PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
const TYPES = 'http://schemas.openxmlformats.org/package/2006/content-types';
const text = (doc) => {
    const out = new XMLSerializer().serializeToString(doc);

    return out.startsWith('<?xml') ? out : '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n' + out;
};
// Elemen baru dengan awalan namespace yang sama dengan dokumennya (sebagian berkas memakai awalan "x:")
const make = (doc, name, attrs = {}) => {
    const prefix = doc.documentElement.prefix;
    const el = doc.createElementNS(doc.documentElement.namespaceURI || NS, prefix ? prefix + ':' + name : name);
    Object.entries(attrs).forEach(([key, value]) => { if (value !== null && value !== undefined) el.setAttribute(key, String(value)); });

    return el;
};
// Karakter kendali tidak sah di XML
const safe = (value) => String(value).replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F￾￿]/g, '');

/* ---------------- Gaya ---------------- */

const rgb = (color) => {
    const value = String(color || '').trim();
    const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec(value);
    if (short) return short.slice(1).map((ch) => ch + ch).join('').toUpperCase();
    const hex = /^#([0-9a-f]{6})/i.exec(value);
    if (hex) return hex[1].toUpperCase();
    const fn = /^rgba?\(([^)]+)\)/i.exec(value);
    if (fn) return fn[1].split(',').slice(0, 3).map((part) => Math.max(0, Math.min(255, Math.round(Number(part)))).toString(16).padStart(2, '0')).join('').toUpperCase();

    return null;
};
const line = (value) => (value && value.s ? (value.t === 10 ? 2 : 1) : 0);
const facets = (style) => {
    const s = style || {};
    const bd = s.bd || {};
    const side = (b) => (b && b.s ? `${b.s}:${rgb(b.cl?.rgb) || '000000'}` : '');

    return {
        font: JSON.stringify([s.ff || null, s.fs || null, s.bl ? 1 : 0, s.it ? 1 : 0, line(s.ul), line(s.st), (s.cl?.rgb && rgb(s.cl.rgb)) || '000000', s.va > 1 ? s.va : 1]),
        fill: (s.bg?.rgb && rgb(s.bg.rgb)) || '',
        border: ['t', 'r', 'b', 'l'].map((key) => side(bd[key])).join('|'),
        format: s.n?.pattern && s.n.pattern !== 'General' ? s.n.pattern : '',
        align: JSON.stringify([s.ht || 0, s.vt || 0, s.tb === 3 ? 1 : 0, s.tr?.v ? 'v' : s.tr?.a || 0, Math.round(((s.ht === 3 ? s.pd?.r : s.pd?.l) || 0) / 9 - 0.2)]),
    };
};

class StyleWriter {
    constructor(styles) {
        this.styles = styles;
        this.doc = styles.doc;
        this.cache = new Map();
        this.byFacet = new Map();
        this.changed = false;
        this.base = styles.xfs.map((_, i) => facets(styles.style(i)));
    }

    append(partName, el) {
        const part = this.styles.part(partName);
        part.appendChild(el);
        const count = part.children.length;
        part.setAttribute('count', String(count));
        this.changed = true;

        return count - 1;
    }

    once(kind, key, build) {
        const id = kind + '\u0001' + key;
        if (!this.byFacet.has(id)) this.byFacet.set(id, build());

        return this.byFacet.get(id);
    }

    font(style, baseId) {
        return this.once('font', baseId + facets(style).font, () => {
            const { doc } = this;
            const old = this.styles.fonts[baseId];
            const keep = (name) => kids(old, name).map((el) => el.cloneNode(true));
            const el = make(doc, 'font');
            const add = (name, attrs) => el.appendChild(make(doc, name, attrs));
            if (style.bl) add('b');
            if (style.it) add('i');
            if (line(style.st)) add('strike');
            ['condense', 'extend', 'outline', 'shadow'].forEach((name) => keep(name).forEach((node) => el.appendChild(node)));
            if (line(style.ul)) add('u', line(style.ul) === 2 ? { val: 'double' } : {});
            if (style.va > 1) add('vertAlign', { val: style.va === 2 ? 'subscript' : 'superscript' });
            add('sz', { val: style.fs || num(kid(old, 'sz'), 'val', 11) });
            const color = style.cl?.rgb && rgb(style.cl.rgb);
            const oldStyle = this.styles.font(old);
            if (color && color !== (oldStyle.cl ? rgb(oldStyle.cl.rgb) : '000000')) add('color', { rgb: 'FF' + color });
            else if (color || !oldStyle.cl) keep('color').forEach((node) => el.appendChild(node));
            const name = style.ff || kid(old, 'name')?.getAttribute('val') || 'Calibri';
            add('name', { val: name });
            keep('family').forEach((node) => el.appendChild(node));
            keep('charset').forEach((node) => el.appendChild(node));
            if (name === kid(old, 'name')?.getAttribute('val')) keep('scheme').forEach((node) => el.appendChild(node));
            this.styles.fonts.push(el);

            return this.append('fonts', el);
        });
    }

    fill(style) {
        const color = style.bg?.rgb && rgb(style.bg.rgb);
        if (!color) return 0;

        return this.once('fill', color, () => {
            const el = make(this.doc, 'fill');
            const pattern = el.appendChild(make(this.doc, 'patternFill', { patternType: 'solid' }));
            pattern.appendChild(make(this.doc, 'fgColor', { rgb: 'FF' + color }));
            pattern.appendChild(make(this.doc, 'bgColor', { indexed: 64 }));
            this.styles.fills.push(el);

            return this.append('fills', el);
        });
    }

    border(style, baseId) {
        return this.once('border', baseId + facets(style).border, () => {
            const old = this.styles.borders[baseId];
            const el = make(this.doc, 'border');
            [['l', 'left'], ['r', 'right'], ['t', 'top'], ['b', 'bottom']].forEach(([key, name]) => {
                const data = style.bd?.[key];
                const node = el.appendChild(make(this.doc, name, data?.s ? { style: BORDERS[data.s] || 'thin' } : {}));
                if (data?.s) node.appendChild(make(this.doc, 'color', { rgb: 'FF' + (rgb(data.cl?.rgb) || '000000') }));
            });
            if (kid(old, 'diagonal')) {
                ['diagonalUp', 'diagonalDown'].forEach((name) => { if (old.hasAttribute(name)) el.setAttribute(name, old.getAttribute(name)); });
                el.appendChild(kid(old, 'diagonal').cloneNode(true));
            } else el.appendChild(make(this.doc, 'diagonal'));
            this.styles.borders.push(el);

            return this.append('borders', el);
        });
    }

    format(style) {
        const pattern = style.n?.pattern;
        if (!pattern || pattern === 'General') return 0;
        const builtin = Object.entries(BUILTIN_FORMATS).find(([, code]) => code === pattern);
        if (builtin) return Number(builtin[0]);

        return this.once('format', pattern, () => {
            const existing = [...this.styles.formats.entries()].find(([, code]) => code === pattern);
            if (existing) return existing[0];
            const id = Math.max(163, ...this.styles.formats.keys()) + 1;
            this.styles.formats.set(id, pattern);
            if (!this.styles.part('numFmts')) this.doc.documentElement.insertBefore(make(this.doc, 'numFmts', { count: 0 }), this.doc.documentElement.firstElementChild);
            this.append('numFmts', make(this.doc, 'numFmt', { numFmtId: id, formatCode: pattern }));

            return id;
        });
    }

    alignment(style, old) {
        const el = old ? old.cloneNode(true) : make(this.doc, 'alignment');
        const set = (name, value) => { if (value === null || value === undefined || value === '') el.removeAttribute(name); else el.setAttribute(name, String(value)); };
        const before = this.styles.alignment(old);
        if ((before.ht || 0) !== (style.ht || 0)) set('horizontal', { 1: 'left', 2: 'center', 3: 'right', 4: 'justify', 5: 'justify', 6: 'distributed' }[style.ht]);
        if ((before.vt || 0) !== (style.vt || 0)) set('vertical', { 1: 'top', 2: 'center', 3: 'bottom' }[style.vt]);
        set('wrapText', style.tb === 3 ? 1 : null);
        if (style.tr?.v) set('textRotation', 255);
        else set('textRotation', style.tr?.a ? (style.tr.a < 0 ? Math.min(90, -style.tr.a) : Math.min(180, 90 + style.tr.a)) : null);
        const indent = Math.max(0, Math.round(((style.ht === 3 ? style.pd?.r : style.pd?.l) || 0) / 9 - 0.2));
        set('indent', indent || null);

        return el;
    }

    /** Indeks cellXfs untuk sebuah gaya, diturunkan dari xf dasar (perlindungan sel, tema huruf, dll. ikut dipertahankan). */
    xf(style, baseIndex) {
        const index = this.base[baseIndex] ? baseIndex : 0;
        const want = facets(style);
        const have = this.base[index];
        const key = JSON.stringify(want);
        if (key === JSON.stringify(have)) return index;
        const id = index + '\u0001' + key;
        if (!this.cache.has(id)) {
            const el = this.styles.xfs[index].cloneNode(true);
            const set = (attr, value, apply) => { el.setAttribute(attr, String(value)); el.setAttribute(apply, '1'); };
            if (want.font !== have.font) set('fontId', this.font(style, num(el, 'fontId')), 'applyFont');
            if (want.fill !== have.fill) set('fillId', this.fill(style), 'applyFill');
            if (want.border !== have.border) set('borderId', this.border(style, num(el, 'borderId')), 'applyBorder');
            if (want.format !== have.format) set('numFmtId', this.format(style), 'applyNumberFormat');
            if (want.align !== have.align) {
                const old = kid(el, 'alignment');
                const next = this.alignment(style, old);
                if (old) el.replaceChild(next, old); else el.insertBefore(next, el.firstElementChild);
                el.setAttribute('applyAlignment', '1');
            }
            this.styles.xfs.push(el);
            this.base.push(want);
            this.cache.set(id, this.append('cellXfs', el));
        }

        return this.cache.get(id);
    }
}

/* ---------------- Sel ---------------- */

// Fungsi baru Excel disimpan dengan awalan _xlfn.
const XLFN = 'ACOT ACOTH AGGREGATE ARABIC BASE BITAND BITOR BITXOR CEILING.MATH CONCAT COT COTH CSC CSCH DAYS DECIMAL FLOOR.MATH FORMULATEXT GAMMA IFNA IFS ISFORMULA ISOWEEKNUM LET MAXIFS MINIFS NUMBERVALUE PDURATION RANDARRAY RRI SEC SECH SEQUENCE SHEET SHEETS SORTBY STDEV.P STDEV.S SWITCH TEXTJOIN TEXTAFTER TEXTBEFORE TEXTSPLIT UNICHAR UNICODE UNIQUE VAR.P VAR.S VSTACK HSTACK TOCOL TOROW TAKE DROP CHOOSECOLS CHOOSEROWS EXPAND WRAPCOLS WRAPROWS XLOOKUP XMATCH XOR'.split(' ');
const XLWS = ['FILTER', 'SORT'];
const DYNAMIC = /(^|[^\w.])(FILTER|SORT|SORTBY|UNIQUE|SEQUENCE|RANDARRAY|TEXTSPLIT|VSTACK|HSTACK|TOCOL|TOROW|TAKE|DROP|CHOOSECOLS|CHOOSEROWS|EXPAND|WRAPCOLS|WRAPROWS)\(/i;
const XLFN_RE = new RegExp('("(?:[^"]|"")*")|(?<![\\w.])(' + [...XLFN, ...XLWS].map((name) => name.replace(/\./g, '\\.')).join('|') + ')(?=\\()', 'gi');
const toExcel = (formula) => safe(formula.replace(/^=/, '')).replace(XLFN_RE, (all, string, name) => {
    if (string !== undefined) return string;

    return (XLWS.includes(name.toUpperCase()) ? '_xlfn._xlws.' : '_xlfn.') + name.toUpperCase();
});

const textNode = (doc, value) => {
    const t = make(doc, 't');
    t.textContent = safe(value);
    t.setAttributeNS(XML, 'xml:space', 'preserve');

    return t;
};

function richNode(doc, cell) {
    const is = make(doc, 'is');
    const stream = String(cell.p.body?.dataStream || '').replace(/\r\n$/, '');
    const plain = stream.replace(/\r/g, '\n');
    const runs = [...(cell.p.body?.textRuns || [])].filter((run) => run.ed > run.st && run.st < plain.length).sort((x, y) => x.st - y.st);
    if (!runs.length) { is.appendChild(textNode(doc, plain)); return { is, plain }; }
    let at = 0;
    const add = (from, to, ts) => {
        if (to <= from) return;
        const r = is.appendChild(make(doc, 'r'));
        if (ts && Object.keys(ts).length) {
            const p = r.appendChild(make(doc, 'rPr'));
            const prop = (name, attrs) => p.appendChild(make(doc, name, attrs));
            if (ts.bl) prop('b');
            if (ts.it) prop('i');
            if (line(ts.st)) prop('strike');
            if (line(ts.ul)) prop('u', line(ts.ul) === 2 ? { val: 'double' } : {});
            if (ts.va > 1) prop('vertAlign', { val: ts.va === 2 ? 'subscript' : 'superscript' });
            if (ts.fs) prop('sz', { val: ts.fs });
            if (ts.cl?.rgb && rgb(ts.cl.rgb)) prop('color', { rgb: 'FF' + rgb(ts.cl.rgb) });
            if (ts.ff) prop('rFont', { val: ts.ff });
        }
        r.appendChild(textNode(doc, plain.slice(from, to)));
    };
    runs.forEach((run) => {
        add(at, Math.max(at, run.st), null);
        add(Math.max(at, run.st), Math.min(run.ed, plain.length), run.ts);
        at = Math.max(at, Math.min(run.ed, plain.length));
    });
    add(at, plain.length, null);

    return { is, plain };
}

const isBlank = (cell) => !cell || ((cell.v === undefined || cell.v === null || cell.v === '') && !cell.f && !cell.p);

// Isi <c>: nilai, rumus, atau rich text. array = rentang hasil bila rumusnya harus dihitung sebagai array
function fillCell(doc, c, cell, formula, array) {
    c.removeAttribute('t');
    ['cm', 'vm'].forEach((name) => c.removeAttribute(name));
    kids(c, 'f').concat(kids(c, 'v'), kids(c, 'is')).forEach((el) => el.remove());
    if (isBlank(cell)) return;
    const { v } = cell;
    if (formula) {
        const f = c.appendChild(make(doc, 'f'));
        f.textContent = toExcel(formula);
        if (array) { f.setAttribute('t', 'array'); f.setAttribute('ref', array); }
        if (v === undefined || v === null || v === '') return;
        const out = make(doc, 'v');
        if (cell.t === 3 || typeof v === 'boolean') { c.setAttribute('t', 'b'); out.textContent = v === true || v === 1 || v === '1' ? '1' : '0'; } else if (typeof v === 'number' && Number.isFinite(v)) out.textContent = String(v);
        else if (/^#(N\/A|REF!|VALUE!|DIV\/0!|NAME\?|NUM!|NULL!|SPILL!|CALC!)$/.test(String(v))) { c.setAttribute('t', 'e'); out.textContent = ['#SPILL!', '#CALC!'].includes(v) ? '#VALUE!' : String(v); } else if (cell.t === 2 && v !== '' && !Number.isNaN(Number(v))) out.textContent = String(Number(v));
        else { c.setAttribute('t', 'str'); out.textContent = safe(v); }
        c.appendChild(out);

        return;
    }
    if (cell.p) {
        const { is, plain } = richNode(doc, cell);
        if (plain === '') return;
        c.setAttribute('t', 'inlineStr');
        c.appendChild(is);

        return;
    }
    if (cell.t === 3 || typeof v === 'boolean') {
        c.setAttribute('t', 'b');
        c.appendChild(make(doc, 'v')).textContent = v === true || Number(v) === 1 || String(v).toUpperCase() === 'TRUE' ? '1' : '0';
    } else if (cell.t !== 1 && cell.t !== 4 && (typeof v === 'number' ? Number.isFinite(v) : v !== '' && !Number.isNaN(Number(v)) && cell.t === 2)) {
        c.appendChild(make(doc, 'v')).textContent = String(Number(v));
    } else {
        c.setAttribute('t', 'inlineStr');
        c.appendChild(make(doc, 'is')).appendChild(textNode(doc, v));
    }
}

const sameValue = (x, y) => {
    const blank = (value) => value === undefined || value === null || value === '';
    if (blank(x) && blank(y)) return true;
    if (typeof x === 'number' && typeof y === 'number') return x === y || Math.abs(x - y) <= Math.abs(x) * 1e-12;

    return String(x) === String(y);
};

/* ---------------- Sheet ---------------- */

const ORDER = ['sheetPr', 'dimension', 'sheetViews', 'sheetFormatPr', 'cols', 'sheetData', 'sheetCalcPr', 'sheetProtection', 'protectedRanges', 'scenarios', 'autoFilter', 'sortState', 'dataConsolidate', 'customSheetViews', 'mergeCells', 'phoneticPr', 'conditionalFormatting', 'dataValidations', 'hyperlinks', 'printOptions', 'pageMargins', 'pageSetup', 'headerFooter', 'rowBreaks', 'colBreaks', 'customProperties', 'cellWatches', 'ignoredErrors', 'smartTags', 'drawing', 'legacyDrawing', 'legacyDrawingHF', 'picture', 'oleObjects', 'controls', 'webPublishItems', 'tableParts', 'extLst'];
const place = (root, el) => {
    const rank = ORDER.indexOf(el.localName);
    const next = [...root.children].find((child) => ORDER.indexOf(child.localName) > rank);
    root.insertBefore(el, next || null);

    return el;
};
const ensure = (doc, name) => kid(doc.documentElement, name) || place(doc.documentElement, make(doc, name));
const mergeKey = (list) => list.map((m) => [m.startRow, m.startColumn, m.endRow, m.endColumn].join()).sort().join(';');
const freezeOf = (sheet) => {
    const f = sheet.freeze || {};

    return { x: Math.max(0, f.xSplit || 0), y: Math.max(0, f.ySplit || 0), row: f.startRow > 0 ? f.startRow : 0, col: f.startColumn > 0 ? f.startColumn : 0 };
};

class SheetWriter {
    constructor(sheet, part, context, ops) {
        this.sheet = sheet;
        this.part = part;
        this.context = context;
        this.ops = ops;
        this.doc = part ? part.doc : parseXml(`<worksheet xmlns="${NS}" xmlns:r="${REL}"><sheetViews><sheetView workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="15"/><sheetData/><pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>`);
        this.root = this.doc.documentElement;
        this.changed = !part;
        this.masters = new Map();
    }

    touch() { this.changed = true; }

    styleOf(value) { return typeof value === 'string' ? this.context.styles[value] : value; }

    // Indeks xf sebuah gaya; "x12" = gaya asli nomor 12 (selama belum berubah)
    xf(value, baseIndex) {
        const id = typeof value === 'string' ? /^x(\d+)$/.exec(value) : null;

        return this.context.writer.xf(this.styleOf(value) || {}, id ? Number(id[1]) : baseIndex);
    }

    formula(cell, row, col) {
        if (cell?.f && (!cell.si || !this.masters.has(cell.si) || this.masters.get(cell.si).row === row)) return cell.f;
        if (cell?.si && this.masters.has(cell.si)) {
            const m = this.masters.get(cell.si);

            return translateFormula(m.f, row - m.row, col - m.col);
        }

        return cell?.f || null;
    }

    // Rentang hasil rumus array (satu sel, atau rentang tumpahannya); null = rumus biasa
    arrayRef(formula, row, col, was = false) {
        if (!formula) return null;
        const spill = this.context.arrays?.[this.sheet.id]?.[row]?.[col];
        const multi = spill && (spill.endRow > spill.startRow || spill.endColumn > spill.startColumn);
        if (!was && !multi && !DYNAMIC.test(formula) && !needsArray(formula)) return null;

        return multi ? rangeText(spill) : a1(row, col);
    }

    cellXf(cell, row, col, baseIndex) {
        if (cell?.s !== undefined && cell.s !== null) return this.xf(cell.s, baseIndex);
        const inherited = this.sheet.rowData?.[row]?.s ?? this.sheet.columnData?.[col]?.s;

        return inherited ? this.xf(inherited, 0) : 0;
    }

    write() {
        const cells = this.sheet.cellData || {};
        Object.entries(cells).forEach(([row, list]) => Object.entries(list).forEach(([col, cell]) => {
            if (cell?.f && cell.si && !this.masters.has(cell.si)) this.masters.set(cell.si, { f: cell.f, row: Number(row), col: Number(col) });
        }));
        const rebuilt = !this.part || this.ops.length > 0;
        if (this.part) this.unshareFormulas();
        if (rebuilt) this.rebuildCells(); else this.patchCells();
        this.columns(rebuilt);
        this.merges(rebuilt);
        this.view();
        if (this.part && this.ops.length) this.shiftParts();
        if (this.changed) kid(this.root, 'dimension')?.remove();

        return this.changed;
    }

    // Rumus bersama dijadikan rumus biasa agar setiap sel dapat diubah sendiri-sendiri
    unshareFormulas() {
        const shared = new Map();
        kids(kid(this.root, 'sheetData'), 'row').forEach((row) => kids(row, 'c').forEach((c) => {
            const f = kid(c, 'f');
            if (f?.getAttribute('t') !== 'shared') return;
            const at = parseCell(c.getAttribute('r'));
            const si = f.getAttribute('si');
            if (f.textContent) shared.set(si, { f: f.textContent, at });
            else if (shared.has(si)) { const m = shared.get(si); f.textContent = translateFormula(m.f, at.row - m.at.row, at.col - m.at.col); }
            ['t', 'si', 'ref'].forEach((name) => f.removeAttribute(name));
        }));
    }

    isSame(base, cell, row, col) {
        if (!base) return isBlank(cell);
        const formula = this.formula(cell, row, col) || undefined;
        if ((formula || '') !== (base.f || '')) return false;
        if (base.p || cell?.p) {
            if (!base.p || !cell?.p) return false;

            return JSON.stringify([cell.p.body?.dataStream, cell.p.body?.textRuns]) === base.p;
        }

        return sameValue(base.v, cell?.v) && ((base.t ?? null) === (cell?.t ?? null) || isBlank(cell) || !!formula);
    }

    patchCells() {
        const { part, doc } = this;
        const cells = this.sheet.cellData || {};
        const data = ensure(doc, 'sheetData');
        const rows = new Map();
        let rowAt = -1;
        kids(data, 'row').forEach((el) => {
            rowAt = el.hasAttribute('r') ? num(el, 'r') - 1 : rowAt + 1;
            el.setAttribute('r', String(rowAt + 1));
            rows.set(rowAt, el);
        });
        // Rumus array beberapa sel: bila salah satu selnya diubah, seluruh array disimpan sebagai nilai
        const broken = new Set();
        (part.arrays || []).forEach((ref) => {
            const [s, e] = ref.replace(/\$/g, '').split(':').map(parseCell);
            const inside = [];
            for (let r = s.row; r <= e.row; r++) for (let c = s.col; c <= e.col; c++) inside.push([r, c]);
            if (inside.some(([r, c]) => !this.isSame(part.base.get(r + ',' + c), cells[r]?.[c], r, c))) inside.forEach(([r, c]) => broken.add(r + ',' + c));
        });
        const rowIds = new Set([...rows.keys(), ...Object.keys(cells).map(Number), ...Object.keys(this.sheet.rowData || {}).map(Number)]);
        [...rowIds].sort((x, y) => x - y).forEach((r) => {
            let rowEl = rows.get(r);
            const list = cells[r] || {};
            const nodes = new Map();
            let colAt = -1;
            kids(rowEl, 'c').forEach((c) => {
                colAt = c.hasAttribute('r') ? parseCell(c.getAttribute('r')).col : colAt + 1;
                c.setAttribute('r', a1(r, colAt));
                nodes.set(colAt, c);
            });
            let dirty = false;
            new Set([...nodes.keys(), ...Object.keys(list).map(Number)]).forEach((col) => {
                const key = r + ',' + col;
                const base = part.base.get(key);
                const cell = list[col];
                const same = !broken.has(key) && this.isSame(base, cell, r, col);
                let xf = base ? base.s : 0;
                if (cell) {
                    if (cell.s !== undefined && cell.s !== null) xf = this.xf(cell.s, base ? base.s : 0);
                    else if (!base) xf = this.cellXf(cell, r, col, 0);
                    else xf = 0;
                }
                const styled = !!cell?.s || !!base;
                if (same && (!base || xf === base.s)) {
                    if (base || !styled || (xf === 0 && isBlank(cell))) return;
                }
                let node = nodes.get(col);
                if (!node) {
                    if (isBlank(cell) && xf === 0) return;
                    node = make(doc, 'c', { r: a1(r, col) });
                    nodes.set(col, node);
                }
                if (xf) node.setAttribute('s', String(xf)); else node.removeAttribute('s');
                if (!same) {
                    // Hanya hasil hitungan yang berubah: rumus aslinya dibiarkan
                    const f = kid(node, 'f');
                    const formula = this.formula(cell, r, col);
                    if (f && base?.f && formula === base.f && !broken.has(key)) {
                        const keep = f.cloneNode(true);
                        fillCell(doc, node, cell, formula, null);
                        if (kid(node, 'f')) node.replaceChild(keep, kid(node, 'f'));
                    } else fillCell(doc, node, cell, formula, this.arrayRef(formula, r, col, base?.array));
                }
                dirty = true;
            });
            const height = this.rowChanged(r);
            if (!dirty && !height) return;
            this.touch();
            if (!rowEl) {
                rowEl = make(doc, 'row', { r: r + 1 });
                const next = [...rows.keys()].filter((key) => key > r).sort((x, y) => x - y)[0];
                data.insertBefore(rowEl, next === undefined ? null : rows.get(next));
                rows.set(r, rowEl);
            }
            if (dirty) {
                rowEl.removeAttribute('spans');
                [...nodes.entries()].sort((x, y) => x[0] - y[0]).forEach(([, node]) => rowEl.appendChild(node));
            }
            if (height) this.rowAttributes(rowEl, r);
        });
    }

    rowChanged(r) {
        const now = this.sheet.rowData?.[r] || {};
        const old = this.part?.rows[r] || {};

        return this.height(now) !== this.height(old) || !!now.hd !== !!old.hd || JSON.stringify(now.s ?? null) !== JSON.stringify(old.s ?? null);
    }

    // Hanya tinggi yang diatur (bukan tinggi otomatis hasil tampilan editor)
    height(row) { return row.ia === 1 || row.h === undefined ? 'auto' : row.h; }

    rowAttributes(el, r) {
        const row = this.sheet.rowData?.[r] || {};
        if (this.height(row) !== 'auto') { el.setAttribute('ht', String(Math.round(row.h * 75) / 100)); el.setAttribute('customHeight', '1'); } else if (this.height(this.part?.rows[r] || {}) !== 'auto') { el.removeAttribute('ht'); el.removeAttribute('customHeight'); }
        if (row.hd) el.setAttribute('hidden', '1'); else el.removeAttribute('hidden');
        if (row.s) { const xf = this.xf(row.s, 0); el.setAttribute('s', String(xf)); el.setAttribute('customFormat', '1'); }
    }

    rebuildCells() {
        const { doc } = this;
        const data = ensure(doc, 'sheetData');
        const carried = this.part ? this.carryLocked(data) : new Map();
        data.replaceChildren();
        this.touch();
        const cells = this.sheet.cellData || {};
        const rowIds = new Set([...Object.keys(cells).map(Number), ...Object.keys(this.sheet.rowData || {}).map(Number)]);
        [...rowIds].sort((x, y) => x - y).forEach((r) => {
            const el = make(doc, 'row', { r: r + 1 });
            const row = this.sheet.rowData?.[r] || {};
            if (row.h !== undefined) { el.setAttribute('ht', String(Math.round(row.h * 75) / 100)); if (row.ia !== 1) el.setAttribute('customHeight', '1'); }
            if (row.hd) el.setAttribute('hidden', '1');
            if (row.s) { el.setAttribute('s', String(this.xf(row.s, 0))); el.setAttribute('customFormat', '1'); }
            Object.keys(cells[r] || {}).map(Number).sort((x, y) => x - y).forEach((col) => {
                const cell = cells[r][col];
                const xf = this.cellXf(cell, r, col, 0);
                if (isBlank(cell) && !xf) return;
                const c = el.appendChild(make(doc, 'c', { r: a1(r, col), ...(xf ? { s: xf } : {}) }));
                const locked = carried.get(r + ',' + col);
                const formula = this.formula(cell, r, col);
                fillCell(doc, c, cell, formula, this.arrayRef(formula, r, col, locked?.array));
                // Rumus yang tidak dihitung editor tetap dipertahankan bila nilainya tidak diubah
                if (locked?.f && !cell.f && sameValue(locked.v, cell.v)) {
                    const { f } = locked;
                    if (kid(c, 'is')) { const v = make(doc, 'v'); v.textContent = safe(cell.v ?? ''); kid(c, 'is').replaceWith(v); c.setAttribute('t', 'str'); }
                    c.insertBefore(f, c.firstElementChild);
                }
            });
            if (el.children.length || el.attributes.length > 1) data.appendChild(el);
        });
    }

    // Sel dengan rumus yang tidak dihitung editor, pada posisi barunya setelah baris/kolom bergeser
    carryLocked(data) {
        const found = new Map();
        kids(data, 'row').forEach((row) => kids(row, 'c').forEach((c) => {
            const at = parseCell(c.getAttribute('r') || '');
            const base = at && this.part.base.get(at.row + ',' + at.col);
            if ((!base?.locked && !base?.array) || !kid(c, 'f')) return;
            const spot = { ...at };
            const gone = this.ops.some((op) => { const moved = shiftSpan(spot[op.dim], spot[op.dim], op.index, op.count); if (moved) spot[op.dim] = moved[0]; return !moved; });
            if (gone) return;
            if (base.array) { found.set(spot.row + ',' + spot.col, { array: true }); return; }
            const f = kid(c, 'f').cloneNode(true);
            if (f.hasAttribute('ref')) { const ref = shiftSqref(f.getAttribute('ref'), this.ops); if (!ref) return; f.setAttribute('ref', ref); }
            f.textContent = this.context.adjust(f.textContent, this.part.name);
            found.set(spot.row + ',' + spot.col, { f, v: base.v });
        }));

        return found;
    }

    columns(rebuilt) {
        const now = this.sheet.columnData || {};
        const old = this.part?.cols || {};
        const pick = (c) => JSON.stringify([c?.w ?? null, c?.hd ? 1 : 0, c?.s ?? null]);
        const ids = [...new Set([...Object.keys(now), ...Object.keys(old)].map(Number))].sort((x, y) => x - y);
        if (!rebuilt && ids.every((c) => pick(now[c]) === pick(old[c]))) return;
        this.touch();
        const originals = new Map();
        const tail = [];
        kids(kid(this.root, 'cols'), 'col').forEach((el) => {
            for (let c = num(el, 'min') - 1; c < Math.min(num(el, 'max'), this.sheet.columnCount); c++) originals.set(c, el);
            if (num(el, 'max') > this.sheet.columnCount) { const copy = el.cloneNode(true); copy.setAttribute('min', String(Math.max(num(el, 'min'), this.sheet.columnCount + 1))); tail.push(copy); }
        });
        const cols = make(this.doc, 'cols');
        const shifted = this.ops.some((op) => op.dim === 'col');
        Object.keys(now).map(Number).sort((x, y) => x - y).forEach((c) => {
            const data = now[c] || {};
            const keep = !shifted && originals.get(c) && pick(data) === pick(old[c]);
            const el = keep ? originals.get(c).cloneNode(true) : make(this.doc, 'col');
            el.setAttribute('min', String(c + 1));
            el.setAttribute('max', String(c + 1));
            if (!keep) {
                el.setAttribute('width', String(Math.round(((data.w ?? this.sheet.defaultColumnWidth ?? 64) / 7) * 10000) / 10000));
                if (data.w !== undefined) el.setAttribute('customWidth', '1');
                if (data.hd) el.setAttribute('hidden', '1');
                if (data.s) el.setAttribute('style', String(this.xf(data.s, 0)));
            }
            cols.appendChild(el);
        });
        if (!shifted) tail.forEach((el) => cols.appendChild(el));
        kid(this.root, 'cols')?.remove();
        if (cols.children.length) place(this.root, cols);
    }

    merges(rebuilt) {
        const list = this.sheet.mergeData || [];
        if (!rebuilt && mergeKey(list) === this.part.merges) return;
        this.touch();
        kid(this.root, 'mergeCells')?.remove();
        if (!list.length) return;
        const el = place(this.root, make(this.doc, 'mergeCells', { count: list.length }));
        list.forEach((range) => el.appendChild(make(this.doc, 'mergeCell', { ref: rangeText(range) })));
    }

    view() {
        const { sheet, part, doc } = this;
        const now = freezeOf(sheet);
        const old = part ? freezeOf({ freeze: JSON.parse(part.freeze) }) : { x: 0, y: 0 };
        const grid = sheet.showGridlines === 0 ? 0 : 1;
        const oldGrid = part ? part.showGridlines : 1;
        const tab = rgb(sheet.tabColor) || '';
        const oldTab = part ? rgb(part.tabColor) || '' : '';
        if (now.x !== old.x || now.y !== old.y || grid !== oldGrid) {
            this.touch();
            const views = ensure(doc, 'sheetViews');
            const view = kid(views, 'sheetView') || views.appendChild(make(doc, 'sheetView', { workbookViewId: 0 }));
            if (grid) view.removeAttribute('showGridLines'); else view.setAttribute('showGridLines', '0');
            if (now.x !== old.x || now.y !== old.y) {
                kids(view, 'pane').concat(kids(view, 'selection')).forEach((el) => el.remove());
                if (now.x || now.y) {
                    const pane = now.x && now.y ? 'bottomRight' : (now.x ? 'topRight' : 'bottomLeft');
                    view.insertBefore(make(doc, 'pane', { ...(now.x ? { xSplit: now.x } : {}), ...(now.y ? { ySplit: now.y } : {}), topLeftCell: a1(now.row || now.y, now.col || now.x), activePane: pane, state: 'frozen' }), view.firstElementChild);
                    view.insertBefore(make(doc, 'selection', { pane }), view.firstElementChild.nextElementSibling);
                }
            }
        }
        if (tab !== oldTab) {
            this.touch();
            const pr = ensure(doc, 'sheetPr');
            kid(pr, 'tabColor')?.remove();
            if (tab) pr.insertBefore(make(doc, 'tabColor', { rgb: 'FF' + tab }), pr.firstElementChild);
        }
    }

    // Aturan & objek di sheet ini yang menunjuk alamat sel: ikut bergeser
    shiftParts() {
        const ops = this.ops;
        kids(this.root, 'conditionalFormatting').forEach((el) => { const ref = shiftSqref(el.getAttribute('sqref') || '', ops); if (ref) el.setAttribute('sqref', ref); else el.remove(); });
        const list = kid(this.root, 'dataValidations');
        kids(list, 'dataValidation').forEach((el) => { const ref = shiftSqref(el.getAttribute('sqref') || '', ops); if (ref) el.setAttribute('sqref', ref); else el.remove(); });
        if (list) { list.setAttribute('count', String(list.children.length)); if (!list.children.length) list.remove(); }
        kids(kid(this.root, 'hyperlinks'), 'hyperlink').forEach((el) => { const ref = shiftSqref(el.getAttribute('ref') || '', ops); if (ref) el.setAttribute('ref', ref); else el.remove(); });
        if (kid(this.root, 'hyperlinks') && !kid(this.root, 'hyperlinks').children.length) kid(this.root, 'hyperlinks').remove();
        const filter = kid(this.root, 'autoFilter');
        if (filter) { const ref = shiftSqref(filter.getAttribute('ref') || '', ops); if (ref) filter.setAttribute('ref', ref); else filter.remove(); }
        kids(this.root, 'sortState').concat(kids(this.root, 'ignoredErrors')).forEach((el) => el.remove());
        [['rowBreaks', 'row'], ['colBreaks', 'col']].forEach(([name, dim]) => kids(kid(this.root, name), 'brk').forEach((brk) => {
            ops.filter((op) => op.dim === dim).forEach((op) => { const moved = shiftSpan(num(brk, 'id'), num(brk, 'id'), op.index, op.count); if (moved) brk.setAttribute('id', String(moved[0])); });
        }));
        [...this.root.getElementsByTagNameNS('http://schemas.microsoft.com/office/excel/2006/main', 'sqref')].forEach((el) => { const ref = shiftSqref(el.textContent.trim(), ops); if (ref) el.textContent = ref; });
        kids(kid(this.root, 'sheetViews'), 'sheetView').forEach((view) => kids(view, 'selection').forEach((el) => { el.removeAttribute('activeCell'); el.removeAttribute('sqref'); }));
    }
}

/* ---------------- Bagian lain berkas ---------------- */

// Posisi objek (grafik, gambar) pada drawing, komentar, dan tabel sheet yang barisnya/kolomnya bergeser
async function shiftRelated(zip, sheetPath, ops) {
    const relFile = zip.file(relsPath(sheetPath));
    if (!relFile) return;
    const rels = parseXml(await relFile.async('string'));
    for (const rel of rels.documentElement.children) {
        if (rel.getAttribute('TargetMode') === 'External') continue;
        const type = rel.getAttribute('Type').split('/').pop();
        const path = normPath(sheetPath, rel.getAttribute('Target'));
        if (!zip.file(path)) continue;
        const raw = await zip.file(path).async('string');
        if (type === 'drawing') {
            const doc = parseXml(raw);
            [...doc.documentElement.children].forEach((anchor) => ops.forEach((op) => {
                const ends = [kid(anchor, 'from'), kid(anchor, 'to')].filter(Boolean).map((el) => kid(el, op.dim));
                if (!ends.length) return;
                const values = ends.map((el) => Number(el.textContent));
                const moved = shiftSpan(values[0], values[values.length - 1], op.index, op.count) || [op.index, op.index + Math.max(0, values[values.length - 1] - values[0])];
                ends[0].textContent = String(Math.max(0, moved[0]));
                if (ends[1]) ends[1].textContent = String(Math.max(0, moved[1]));
            }));
            zip.file(path, text(doc));
        } else if (type === 'comments' || type === 'threadedComment') {
            const doc = parseXml(raw);
            [...doc.getElementsByTagNameNS('*', type === 'comments' ? 'comment' : 'threadedComment')].forEach((el) => { const ref = shiftSqref(el.getAttribute('ref'), ops); if (ref) el.setAttribute('ref', ref); else el.remove(); });
            zip.file(path, text(doc));
        } else if (type === 'vmlDrawing') {
            let out = raw;
            ops.forEach((op) => {
                const tag = op.dim === 'row' ? 'Row' : 'Column';
                out = out.replace(new RegExp(`<x:${tag}>(\\d+)</x:${tag}>`, 'g'), (all, n) => { const moved = shiftSpan(Number(n), Number(n), op.index, op.count); return moved ? `<x:${tag}>${moved[0]}</x:${tag}>` : all; });
                out = out.replace(/<x:Anchor>([^<]+)<\/x:Anchor>/g, (all, list) => {
                    const v = list.split(',').map((n) => Number(n.trim()));
                    const [i, j] = op.dim === 'row' ? [2, 6] : [0, 4];
                    const moved = shiftSpan(v[i], v[j], op.index, op.count);
                    if (moved) { [v[i], v[j]] = moved; }

                    return `<x:Anchor>${v.join(', ')}</x:Anchor>`;
                });
            });
            zip.file(path, out);
        } else if (type === 'table') {
            const doc = parseXml(raw);
            [doc.documentElement, kid(doc.documentElement, 'autoFilter')].filter(Boolean).forEach((el) => { const ref = shiftSqref(el.getAttribute('ref') || '', ops); if (ref) el.setAttribute('ref', ref); });
            zip.file(path, text(doc));
        } else if (type === 'pivotTable') {
            const doc = parseXml(raw);
            const loc = kid(doc.documentElement, 'location');
            const ref = loc && shiftSqref(loc.getAttribute('ref') || '', ops);
            if (ref) { loc.setAttribute('ref', ref); zip.file(path, text(doc)); }
        }
    }
}

/** source = hasil readXlsx().source; snapshot = fWorkbook.save(); log = operasi baris/kolom [{ sheetId, dim, index, count }]. */
export async function writeXlsx(source, snapshot, log = [], arrays = {}) {
    const { book, bookRels, bookPath, styles, parts } = source;
    // Berkas asli tidak diubah: setiap simpan mulai lagi dari berkas yang dibuka
    const work = await JSZip.loadAsync(source.bytes);
    const originalFiles = Object.keys(work.files);
    const bookDoc = book.cloneNode(true);
    const relDoc = bookRels.cloneNode(true);
    const typesDoc = parseXml(await work.file('[Content_Types].xml').async('string'));
    const StylesClass = styles.constructor;
    const writer = new StyleWriter(new StylesClass(styles.doc.cloneNode(true), styles.theme));
    const context = { styles: snapshot.styles || {}, writer, arrays };
    const sheetsEl = kid(bookDoc.documentElement, 'sheets');
    const originalEls = kids(sheetsEl, 'sheet');
    const originalNames = originalEls.map((el) => el.getAttribute('name'));
    const ids = snapshot.sheetOrder.filter((id) => snapshot.sheets[id]);

    // Operasi dicatat per id sheet; alamat di rumus memakai nama sheet aslinya
    const named = log.filter((op) => parts.has(op.sheetId)).map((op) => ({ ...op, sheet: parts.get(op.sheetId).name }));
    const renames = [];
    parts.forEach((part, id) => {
        if (!snapshot.sheets[id]) renames.push([part.name, null]);
        else if (snapshot.sheets[id].name !== part.name) renames.push([part.name, snapshot.sheets[id].name]);
    });
    // Nama sementara agar tukar nama (A <-> B) tidak saling menimpa
    const adjust = (formula, sheetName) => {
        let out = shiftFormula(formula, named, sheetName);
        renames.forEach(([from, to], i) => { out = renameSheetInFormula(out, from, to === null ? null : '__ams' + i); });
        renames.forEach(([, to], i) => { if (to !== null) out = renameSheetInFormula(out, '__ams' + i, to); });

        return out;
    };
    const structural = named.length > 0 || renames.length > 0;
    context.adjust = adjust;

    let nextSheetId = Math.max(0, ...originalEls.map((el) => num(el, 'sheetId')));
    let nextRel = Math.max(0, ...[...relDoc.documentElement.children].map((el) => Number((/\d+/.exec(el.getAttribute('Id')) || [0])[0])));
    let nextFile = Math.max(0, ...originalFiles.map((path) => Number((/worksheets\/sheet(\d+)\.xml$/.exec(path) || [0, 0])[1])));
    const order = [];
    const prefix = (el) => (el.prefix ? el.prefix + ':' : '');

    for (const id of ids) {
        const sheet = snapshot.sheets[id];
        const part = parts.get(id);
        const ops = named.filter((op) => op.sheetId === id);
        const draft = part ? { ...part, doc: part.doc.cloneNode(true) } : null;
        const sheetWriter = new SheetWriter(sheet, draft, context, ops);
        let changed = sheetWriter.write();
        let path = part?.path;
        let el;
        if (part) {
            el = originalEls[Number(id.split('-')[1]) - 1];
            if (structural) {
                // Rumus pada aturan (CF, validasi, sparkline) mengikuti geseran & nama sheet baru
                const root = sheetWriter.root;
                const rule = (node) => { const out = adjust(node.textContent, part.name); if (out !== node.textContent) { node.textContent = out; changed = true; } };
                kids(root, 'conditionalFormatting').forEach((cf) => kids(cf, 'cfRule').forEach((r) => kids(r, 'formula').forEach(rule)));
                kids(kid(root, 'dataValidations'), 'dataValidation').forEach((dv) => [...dv.getElementsByTagNameNS('*', 'formula1'), ...dv.getElementsByTagNameNS('*', 'formula2')].forEach(rule));
                [...root.getElementsByTagNameNS('http://schemas.microsoft.com/office/excel/2006/main', 'f')].forEach(rule);
                kids(kid(root, 'hyperlinks'), 'hyperlink').forEach((h) => { if (h.hasAttribute('location')) { const out = adjust(h.getAttribute('location'), part.name); if (out !== h.getAttribute('location')) { h.setAttribute('location', out); changed = true; } } });
                // Sel yang rumusnya tidak dihitung editor (referensi tabel/workbook lain) tetap mengikuti perubahan alamat
                if (!ops.length) kids(kid(root, 'sheetData'), 'row').forEach((row) => kids(row, 'c').forEach((c) => {
                    const at = parseCell(c.getAttribute('r') || 'A1');
                    if (!part.base.get(at.row + ',' + at.col)?.locked) return;
                    const f = kid(c, 'f');
                    if (f?.textContent) rule(f);
                }));
            }
        } else {
            const file = `sheet${++nextFile}.xml`;
            const folder = bookPath.split('/').slice(0, -1).join('/');
            path = (folder ? folder + '/' : '') + 'worksheets/' + file;
            const rel = relDoc.createElementNS(PKG_REL, 'Relationship');
            rel.setAttribute('Id', 'rId' + (++nextRel));
            rel.setAttribute('Type', REL + '/worksheet');
            rel.setAttribute('Target', 'worksheets/' + file);
            relDoc.documentElement.appendChild(rel);
            const type = typesDoc.createElementNS(TYPES, 'Override');
            type.setAttribute('PartName', '/' + path);
            type.setAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
            typesDoc.documentElement.appendChild(type);
            el = bookDoc.createElementNS(sheetsEl.namespaceURI, prefix(sheetsEl) + 'sheet');
            el.setAttribute('sheetId', String(++nextSheetId));
            el.setAttributeNS(REL, 'r:id', 'rId' + nextRel);
        }
        el.setAttribute('name', sheet.name);
        const state = Number(sheet.hidden) || 0;
        if (state) el.setAttribute('state', state === 2 ? 'veryHidden' : 'hidden'); else el.removeAttribute('state');
        if (changed) {
            const view = kid(kid(sheetWriter.root, 'sheetViews'), 'sheetView');
            if (!part) view?.removeAttribute('tabSelected');
            work.file(path, text(sheetWriter.doc));
        }
        if (part && ops.length) await shiftRelated(work, path, ops);
        order.push({ el, index: part ? Number(id.split('-')[1]) - 1 : null });
    }
    // Chartsheet & jenis lain yang tidak tampil di editor tetap pada urutannya
    source.other.forEach((_, index) => order.splice(Math.min(index, order.length), 0, { el: originalEls[index], index }));

    // Sheet yang dihapus: bagian & relasinya dibuang
    parts.forEach((part, id) => {
        if (snapshot.sheets[id]) return;
        const el = originalEls[Number(id.split('-')[1]) - 1];
        const rel = [...relDoc.documentElement.children].find((node) => node.getAttribute('Id') === (el.getAttributeNS(REL, 'id') || el.getAttribute('r:id')));
        rel?.remove();
        work.remove(part.path);
        work.remove(relsPath(part.path));
        [...typesDoc.documentElement.children].find((node) => node.getAttribute('PartName') === '/' + part.path)?.remove();
    });
    sheetsEl.replaceChildren(...order.map((item) => item.el));

    // Nama terdefinisi: alamat, urutan sheet (localSheetId), dan nama baru yang dibuat di editor
    const position = new Map(order.map((item, at) => [item.index, at]).filter(([index]) => index !== null));
    let names = kid(bookDoc.documentElement, 'definedNames');
    kids(names, 'definedName').forEach((el) => {
        let local = null;
        if (el.hasAttribute('localSheetId')) {
            local = num(el, 'localSheetId');
            if (!position.has(local)) { el.remove(); return; }
            el.setAttribute('localSheetId', String(position.get(local)));
        }
        if (structural) el.textContent = adjust(el.textContent, null);
        if (el.getAttribute('name').startsWith('_xlnm.') && el.textContent.includes('#REF!')) el.remove();
    });
    const resource = (snapshot.resources || []).find((item) => item.name === 'SHEET_DEFINED_NAME_PLUGIN');
    const defined = resource?.data ? JSON.parse(resource.data) : {};
    const known = new Set(kids(names, 'definedName').map((el) => el.getAttribute('name').toLowerCase()));
    Object.values(defined).filter((item) => item?.name && !source.names.has(item.id) && !known.has(item.name.toLowerCase())).forEach((item) => {
        if (!names) {
            names = bookDoc.createElementNS(sheetsEl.namespaceURI, prefix(sheetsEl) + 'definedNames');
            const after = ['externalReferences', 'functionGroups', 'sheets'].map((name) => kid(bookDoc.documentElement, name)).find(Boolean);
            after.after(names);
        }
        const el = bookDoc.createElementNS(sheetsEl.namespaceURI, prefix(sheetsEl) + 'definedName');
        el.setAttribute('name', item.name);
        el.textContent = safe(String(item.formulaOrRefString || '').replace(/^=/, ''));
        names.appendChild(el);
    });
    if (names && !names.children.length) names.remove();

    // Grafik & pivot menunjuk alamat di sheet yang bergeser / berganti nama
    if (structural) {
        for (const path of Object.keys(work.files).filter((name) => /^xl\/charts\/chart[^/]*\.xml$/.test(name))) {
            const doc = parseXml(await work.file(path).async('string'));
            let dirty = false;
            [...doc.getElementsByTagNameNS('*', 'f')].forEach((el) => { const out = adjust(el.textContent, null); if (out !== el.textContent) { el.textContent = out; dirty = true; } });
            if (dirty) work.file(path, text(doc));
        }
        for (const path of Object.keys(work.files).filter((name) => /^xl\/pivotCache\/pivotCacheDefinition[^/]*\.xml$/.test(name))) {
            const doc = parseXml(await work.file(path).async('string'));
            const src = doc.getElementsByTagNameNS('*', 'worksheetSource')[0];
            if (!src?.hasAttribute('sheet')) continue;
            const sheetName = src.getAttribute('sheet');
            const ops = named.filter((op) => op.sheet === sheetName);
            if (src.hasAttribute('ref') && ops.length) src.setAttribute('ref', shiftSqref(src.getAttribute('ref'), ops) || src.getAttribute('ref'));
            const rename = renames.find(([from]) => from === sheetName);
            if (rename?.[1]) src.setAttribute('sheet', rename[1]);
            work.file(path, text(doc));
        }
    }

    // Sheet aktif harus sheet yang terlihat
    const view = kid(kid(bookDoc.documentElement, 'bookViews'), 'workbookView');
    if (view) {
        const activeName = originalNames[num(view, 'activeTab')];
        const kept = order.findIndex((item) => item.index !== null && originalNames[item.index] === activeName && !item.el.hasAttribute('state'));
        const active = kept >= 0 ? kept : Math.max(0, order.findIndex((item) => !item.el.hasAttribute('state')));
        view.setAttribute('activeTab', String(active));
        view.removeAttribute('firstSheet');
    }
    // Excel menghitung ulang saat dibuka; urutan hitung lama dibuang (dibuat ulang oleh Excel)
    let calc = kid(bookDoc.documentElement, 'calcPr');
    if (!calc) {
        calc = bookDoc.createElementNS(sheetsEl.namespaceURI, prefix(sheetsEl) + 'calcPr');
        (kid(bookDoc.documentElement, 'definedNames') || kid(bookDoc.documentElement, 'externalReferences') || kid(bookDoc.documentElement, 'sheets')).after(calc);
    }
    calc.setAttribute('fullCalcOnLoad', '1');
    const chain = [...relDoc.documentElement.children].find((el) => el.getAttribute('Type').endsWith('/calcChain'));
    if (chain) {
        const path = normPath(bookPath, chain.getAttribute('Target'));
        chain.remove();
        work.remove(path);
        [...typesDoc.documentElement.children].find((el) => el.getAttribute('PartName') === '/' + path)?.remove();
    }

    work.file(bookPath, text(bookDoc));
    work.file(relsPath(bookPath), text(relDoc));
    work.file('[Content_Types].xml', text(typesDoc));
    if (writer.changed) work.file(source.stylesPath, text(writer.doc));

    return work.generateAsync({ type: 'uint8array', compression: 'DEFLATE', compressionOptions: { level: 6 } });
}

export { colName, flag, quoteSheet };
