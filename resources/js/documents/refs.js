// Alamat sel & rumus Excel: A1 <-> indeks, geser referensi karena sisip/hapus baris/kolom, ganti nama sheet,
// dan terjemahan rumus bersama (shared formula). Dipakai resources/js/documents/xlsx-read.js & xlsx-write.js.

export const colName = (index) => {
    let name = '';
    for (let n = index + 1; n > 0; n = Math.floor((n - 1) / 26)) name = String.fromCharCode(65 + ((n - 1) % 26)) + name;

    return name;
};
export const colIndex = (name) => [...name].reduce((sum, ch) => sum * 26 + ch.charCodeAt(0) - 64, 0) - 1;
export const a1 = (row, col) => colName(col) + (row + 1);
export const parseCell = (ref) => {
    const m = /^\$?([A-Z]{1,3})\$?(\d+)$/.exec(ref);

    return m ? { row: Number(m[2]) - 1, col: colIndex(m[1]) } : null;
};
export const parseRange = (ref) => {
    const [from, to] = ref.replace(/\$/g, '').split(':');
    const start = parseCell(from);
    const end = to ? parseCell(to) : start;

    return start && end ? { startRow: start.row, startColumn: start.col, endRow: end.row, endColumn: end.col } : null;
};
export const rangeText = (r) => (r.startRow === r.endRow && r.startColumn === r.endColumn
    ? a1(r.startRow, r.startColumn)
    : a1(r.startRow, r.startColumn) + ':' + a1(r.endRow, r.endColumn));
export const quoteSheet = (name) => (/^[A-Za-z_][A-Za-z0-9_.]*$/.test(name) && !/^[A-Za-z]{1,3}\d+$/.test(name) ? name : "'" + name.replace(/'/g, "''") + "'");

// Teks "..." | awalan sheet opsional + alamat (A1, A1:B2, A:A, 1:1)
const REF = /("(?:[^"]|"")*")|(?<![\w.$\]])((?:'(?:[^']|'')+'|[A-Za-z_À-￿][\w.À-￿]*)!)?(\$?[A-Z]{1,3}\$?\d{1,7}(?::\$?[A-Z]{1,3}\$?\d{1,7})?|\$?[A-Z]{1,3}:\$?[A-Z]{1,3}|\$?\d{1,7}:\$?\d{1,7})(?![\w(.!])/g;
const sheetOf = (prefix) => {
    if (!prefix) return null;
    const name = prefix.slice(0, -1);

    return name.startsWith("'") ? name.slice(1, -1).replace(/''/g, "'") : name;
};

/**
 * Rumus yang harus dihitung sebagai array: rentang beberapa sel dipakai langsung dalam operasi, mis. =SUM(A1:A5*B1:B5)
 * atau =IF(A1:A5>0,...). Tanpa tanda array, Excel hanya memakai satu sel dari rentang itu sehingga hasilnya salah.
 */
export function needsArray(formula) {
    const body = formula.replace(/^=/, '');

    return [...body.matchAll(REF)].some((m) => {
        if (m[1] !== undefined || !m[3].includes(':')) return false;
        const before = body.slice(0, m.index).replace(/\s+$/, '').slice(-1);
        const after = body.slice(m.index + m[0].length).replace(/^\s+/, '')[0] || '';

        return /[-+*/^&=<>]/.test(after) || /[-+*/^&=<>]/.test(before);
    });
}

// Satu ujung alamat: { colAbs, col, rowAbs, row } (col / row null bila tidak ada)
const parseEnd = (text) => {
    const m = /^(\$?)([A-Z]{1,3})?(\$?)(\d+)?$/.exec(text);
    if (!m) return null;
    if (m[2] === undefined) return { col: null, row: Number(m[4]) - 1, rowAbs: m[1] || m[3], colAbs: '' };

    return { colAbs: m[1], col: colIndex(m[2]), rowAbs: m[3], row: m[4] === undefined ? null : Number(m[4]) - 1 };
};
const endText = (end) => (end.col === null ? '' : end.colAbs + colName(end.col)) + (end.row === null ? '' : end.rowAbs + (end.row + 1));

/** Geser rentang [from, to] karena sisip (count > 0) / hapus (count < 0) mulai index; null bila seluruhnya terhapus. */
export function shiftSpan(from, to, index, count) {
    if (count > 0) return [from >= index ? from + count : from, to >= index ? to + count : to];
    const removed = -count;
    const last = index + removed - 1;
    if (from >= index && to <= last) return null;
    const start = from > last ? from - removed : (from >= index ? index : from);
    const end = to > last ? to - removed : (to >= index ? index - 1 : to);

    return [start, end];
}

function shiftAddress(text, op) {
    const parts = text.split(':').map(parseEnd);
    if (parts.some((part) => !part)) return text;
    const key = op.dim;
    if (parts[0][key] === null) return text;
    const [a, b] = [parts[0], parts[1] || parts[0]];
    const moved = shiftSpan(a[key], b[key], op.index, op.count);
    if (!moved) return '#REF!';

    return parts.length === 1
        ? endText({ ...a, [key]: moved[0] })
        : endText({ ...a, [key]: moved[0] }) + ':' + endText({ ...b, [key]: moved[1] });
}

/** Rumus setelah operasi baris/kolom. context = nama sheet tempat rumus berada (untuk alamat tanpa awalan sheet). */
export function shiftFormula(formula, ops, context) {
    return ops.reduce((text, op) => text.replace(REF, (all, string, prefix, address) => {
        if (string !== undefined) return all;
        const sheet = sheetOf(prefix) ?? context;
        if (sheet === null || sheet === undefined || sheet.toLowerCase() !== op.sheet.toLowerCase()) return all;

        return (prefix || '') + shiftAddress(address, op);
    }), formula);
}

/** Daftar alamat dipisah spasi (sqref) pada sheet yang sama. */
export const shiftSqref = (sqref, ops) => ops.reduce((text, op) => text.split(/\s+/).map((ref) => shiftAddress(ref, op)).filter((ref) => ref !== '#REF!').join(' '), sqref);

/** Ganti nama sheet pada rumus; to = null berarti sheet dihapus (#REF!). */
export function renameSheetInFormula(formula, from, to) {
    return formula.replace(REF, (all, string, prefix, address) => {
        if (string !== undefined || !prefix || sheetOf(prefix).toLowerCase() !== from.toLowerCase()) return all;

        return to === null ? '#REF!' : quoteSheet(to) + '!' + address;
    });
}

/** Rumus bersama: rumus induk digeser relatif sejauh (dr, dc). */
export function translateFormula(formula, dr, dc) {
    if (!dr && !dc) return formula;

    return formula.replace(REF, (all, string, prefix, address) => {
        if (string !== undefined) return all;
        const moved = address.split(':').map((text) => {
            const end = parseEnd(text);
            if (!end) return text;
            if (end.row !== null && !end.rowAbs) end.row += dr;
            if (end.col !== null && !end.colAbs) end.col += dc;

            return (end.row !== null && end.row < 0) || (end.col !== null && end.col < 0) ? '#REF!' : endText(end);
        });

        return (prefix || '') + (moved.includes('#REF!') ? '#REF!' : moved.join(':'));
    });
}
