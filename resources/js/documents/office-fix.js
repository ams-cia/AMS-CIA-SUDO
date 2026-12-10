// Perapian hasil simpan ONLYOFFICE agar setia pada berkas asli, dan pemeriksaan bagian yang tidak dapat dipertahankannya.
import JSZip from 'jszip';

// Bagian berkas yang akan hilang bila ditulis ulang -> file dibuka dengan editor ringkas yang hanya menambal berkas asli
const RISKS = {
    xlsx: [[/^xl\/activeX\//, 'kontrol ActiveX'], [/^xl\/ctrlProps\//, 'tombol/kontrol formulir'], [/^xl\/connections\.xml$/, 'koneksi data / Power Query'], [/^xl\/model\//, 'model data Power Pivot'], [/^xl\/timelines\//, 'timeline'], [/^xl\/webextensions\//, 'add-in web'], [/^_xmlsignatures\//, 'tanda tangan digital']],
    docx: [[/^word\/activeX\//, 'kontrol ActiveX'], [/^word\/afchunk/i, 'potongan dokumen tertanam'], [/^word\/webextensions\//, 'add-in web'], [/^_xmlsignatures\//, 'tanda tangan digital']],
};

export async function inspect(bytes, extension) {
    if (!RISKS[extension]) return [];
    const zip = await JSZip.loadAsync(bytes); // berkas berkata sandi / rusak melempar galat
    const names = Object.keys(zip.files);

    return RISKS[extension].filter(([pattern]) => names.some((name) => pattern.test(name))).map(([, label]) => label);
}

const DYNAMIC = /_xlfn\._xlws\.(SORT|FILTER)\(|_xlfn\.(UNIQUE|SORTBY|SEQUENCE|RANDARRAY|VSTACK|HSTACK|TOCOL|TOROW|WRAPROWS|WRAPCOLS|TAKE|DROP|CHOOSECOLS|CHOOSEROWS|EXPAND|TEXTSPLIT)\(/;
const decode = (text) => text.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&apos;/g, "'").replace(/&amp;/g, '&');
const BREAK = '(?:&#xA;|&#10;|\\n)';

export async function repairXlsx(bytes, original) {
    const zip = await JSZip.loadAsync(bytes);
    const read = (name) => zip.file(name)?.async('string');
    const files = (pattern) => Object.keys(zip.files).filter((name) => pattern.test(name));

    // Nama bawaan Excel: awalan _xlnm. yang hilang dan nama ganda
    const book = await read('xl/workbook.xml');
    if (book) {
        const seen = new Set();
        zip.file('xl/workbook.xml', book.replace(/<definedName\b([^>]*)>([\s\S]*?)<\/definedName>/g, (whole, attributes, value) => {
            const fixed = attributes.replace(/ name="(Print_Titles|Print_Area|_FilterDatabase|Criteria|Extract)"/, (match, name) => (/localSheetId=/.test(attributes) ? ` name="_xlnm.${name}"` : match));
            const key = (fixed.match(/ name="([^"]*)"/)?.[1] || '').toLowerCase() + '|' + (fixed.match(/localSheetId="(\d+)"/)?.[1] ?? '');
            if (seen.has(key)) return '';
            seen.add(key);

            return `<definedName${fixed}>${value}</definedName>`;
        }));
    }

    // Rumus array dinamis (SORT, FILTER, UNIQUE, …) tetap menyebar otomatis, bukan menjadi array Ctrl+Shift+Enter
    const dynamic = /XLDAPR/.test((await read('xl/metadata.xml')) || '');
    for (const name of files(/^xl\/worksheets\/sheet\d+\.xml$/)) {
        const text = await read(name);
        if (!/<f\b[^>]*t="array"/.test(text)) continue;
        const next = text.replace(/<c\b([^>]*)>(<f\b[^>]*t="array"[^>]*>)([^<]*)<\/f>/g, (whole, attributes, open, formula) => (dynamic && !/ cm="/.test(attributes) && DYNAMIC.test(decode(formula)) ? `<c${attributes} cm="1">${open}${formula}</f>` : whole)).replace(/<f\s*\/>/g, '');
        if (next !== text) zip.file(name, next);
    }

    // Catatan (note) biasa tidak diubah menjadi komentar berutas bila berkas asal memang hanya berisi catatan
    const source = original ? await JSZip.loadAsync(original).catch(() => null) : null;
    const threads = files(/^xl\/threadedComments\/[^/]+\.xml$/);
    const hadThreads = source && Object.keys(source.files).some((name) => name.startsWith('xl/threadedComments/'));
    const hadNotes = source && Object.keys(source.files).some((name) => /^xl\/comments/.test(name));
    if (hadNotes && !hadThreads && threads.length) {
        const all = await Promise.all(threads.map(read));
        if (!all.some((text) => / parentId="/.test(text))) { // ada balasan = memang komentar berutas
            const people = Object.fromEntries([...((await read('xl/persons/person.xml')) || '').matchAll(/<person\b[^>]*>/g)].map(([tag]) => [tag.match(/ id="([^"]*)"/)?.[1], tag.match(/displayName="([^"]*)"/)?.[1] || '']));
            const authors = {};
            all.forEach((text) => [...text.matchAll(/<threadedComment\b[^>]*>/g)].forEach(([tag]) => { authors['tc=' + tag.match(/ id="([^"]*)"/)?.[1]] = people[tag.match(/ personId="([^"]*)"/)?.[1]] || ''; }));
            for (const name of files(/^xl\/comments\d*\.xml$/)) {
                const text = await read(name);
                const list = [...text.matchAll(/<author>([^<]*)<\/author>/g)].map((match) => match[1]);
                const next = text
                    .replace(/<author>([^<]*)<\/author>/g, (whole, id) => (id in authors ? `<author>${authors[id]}</author>` : whole))
                    // "Nama:" yang ditambahkan ONLYOFFICE di depan isi catatan dibuang lagi
                    .replace(/<comment\b([^>]*)>\s*<text>([\s\S]*?)<\/text>/g, (whole, attributes, body) => {
                        const author = authors[list[Number(attributes.match(/authorId="(\d+)"/)?.[1])]];
                        const label = body.match(/^<r>(?:<rPr>(?:(?!<\/rPr>)[\s\S])*<\/rPr>)?<t[^>]*>([^<]*):<\/t><\/r>/);
                        if (author === undefined || !label || label[1] !== author) return whole;
                        const rest = body.slice(label[0].length).replace(new RegExp('(<t[^>]*>)' + BREAK), '$1').replace(new RegExp(BREAK + '(</t></r>)$'), '$1');

                        return `<comment${attributes}><text>${rest}</text>`;
                    });
                zip.file(name, next);
            }
            [...threads, ...files(/^xl\/persons\//)].forEach((name) => zip.remove(name));
            for (const name of files(/\.rels$|^\[Content_Types\]\.xml$/)) {
                const text = await read(name);
                const next = text.replace(/<(?:Relationship|Override)\b[^>]*(?:threadedComments\/|persons\/person)[^>]*\/>/g, '');
                if (next !== text) zip.file(name, next);
            }
        }
    }

    return zip.generateAsync({ type: 'uint8array', compression: 'DEFLATE' });
}

/* ---------------- CSV ---------------- */

// Teks CSV: UTF-8 (dengan/tanpa BOM) atau ANSI; isi dibaca apa adanya (nol di depan tidak hilang)
export async function csvToXlsx(bytes) {
    const XLSX = await import('xlsx');
    let text;
    try { text = new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch (e) { text = new TextDecoder('windows-1252').decode(bytes); }
    const book = XLSX.read(text.replace(/^﻿/, ''), { type: 'string', raw: true });

    return XLSX.write(book, { type: 'array', bookType: 'xlsx' });
}

export function csvSeparator(bytes) {
    const head = new TextDecoder().decode(bytes.slice(0, 4096)).split(/\r?\n/)[0] || '';

    return [';', '\t', ','].sort((x, y) => head.split(y).length - head.split(x).length)[0];
}

export async function xlsxToCsv(bytes, separator) {
    const XLSX = await import('xlsx');
    const book = XLSX.read(bytes, { type: 'array', cellNF: true, cellText: true });
    const sheet = book.Sheets[book.SheetNames[0]];
    const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1');
    const quote = (value) => (/["\r\n]/.test(value) || value.includes(separator) ? '"' + value.replace(/"/g, '""') + '"' : value);
    const rows = [];
    for (let r = 0; r <= range.e.r; r++) {
        const row = [];
        for (let c = 0; c <= range.e.c; c++) {
            const cell = sheet[XLSX.utils.encode_cell({ r, c })];
            if (!cell || cell.v === undefined || cell.v === null) row.push('');
            else if (cell.t === 'b') row.push(cell.v ? 'TRUE' : 'FALSE');
            else if (cell.t === 'n' && cell.z && XLSX.SSF.is_date(cell.z)) row.push(cell.w ?? String(cell.v)); // tanggal sesuai tampilan
            else if (cell.t === 'n') row.push(separator === ';' ? String(cell.v).replace('.', ',') : String(cell.v)); // pemisah ; = desimal koma
            else row.push(cell.t === 'e' ? cell.w ?? '' : String(cell.v));
        }
        rows.push(row);
    }
    while (rows.length && rows[rows.length - 1].every((value) => value === '')) rows.pop();

    return new TextEncoder().encode('﻿' + rows.map((row) => row.map(quote).join(separator)).join('\r\n') + '\r\n');
}
