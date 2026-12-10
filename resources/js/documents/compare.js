// Bandingkan dua file (resources/views/documents/compare.blade.php): Word per paragraf, spreadsheet per sel (nilai & rumus).
// Dihitung di browser; yang dibandingkan adalah isi tersimpan, bukan warna / format tampilan.
import JSZip from 'jszip';

const root = document.querySelector('[data-doc-compare]');
const LIMIT = 2000;

async function load(side) {
    const response = await fetch(side.content, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    if (!response.ok) throw new Error(`${side.title}: file tidak dapat dimuat.`);

    return response.arrayBuffer();
}

async function paragraphs(buffer) {
    const zip = await JSZip.loadAsync(buffer);
    const doc = new DOMParser().parseFromString(await zip.file('word/document.xml').async('string'), 'application/xml');

    return [...doc.getElementsByTagNameNS('*', 'p')].map((p) => [...p.getElementsByTagNameNS('*', '*')].map((el) => {
        if (el.localName === 't') return el.textContent;
        if (el.localName === 'tab' && el.parentNode.localName === 'r') return '\t';

        return el.localName === 'br' ? '\n' : '';
    }).join('')).filter((line) => line.trim());
}

async function cells(buffer, extension) {
    const XLSX = await import('xlsx');
    const book = extension === 'csv' ? XLSX.read(new TextDecoder().decode(buffer).replace(/^﻿/, ''), { type: 'string', raw: true }) : XLSX.read(buffer, { type: 'array', cellFormula: true });
    const out = new Map();
    book.SheetNames.forEach((name) => Object.entries(book.Sheets[name]).forEach(([ref, cell]) => {
        if (ref.startsWith('!') || (cell.v === undefined && !cell.f)) return;
        out.set(name + '!' + ref, { text: cell.f ? '=' + cell.f + (cell.w ?? cell.v ?? '' ? '\n→ ' + (cell.w ?? cell.v) : '') : String(cell.w ?? cell.v), key: cell.f ? '=' + cell.f : String(cell.v) });
    }));

    return out;
}

// LCS baris; dibatasi agar dokumen sangat besar tidak membekukan browser
function diff(a, b, same = (x, y) => x === y) {
    let start = 0;
    while (start < a.length && start < b.length && same(a[start], b[start])) start++;
    let endA = a.length;
    let endB = b.length;
    while (endA > start && endB > start && same(a[endA - 1], b[endB - 1])) { endA--; endB--; }
    const A = a.slice(start, endA);
    const B = b.slice(start, endB);
    const ops = a.slice(0, start).map((line) => ['=', line]);
    if (A.length * B.length > 16000000) { A.forEach((line) => ops.push(['-', line])); B.forEach((line) => ops.push(['+', line])); } else {
        const width = B.length + 1;
        const table = new Uint32Array((A.length + 1) * width);
        for (let i = A.length - 1; i >= 0; i--) for (let j = B.length - 1; j >= 0; j--) table[i * width + j] = same(A[i], B[j]) ? table[(i + 1) * width + j + 1] + 1 : Math.max(table[(i + 1) * width + j], table[i * width + j + 1]);
        let i = 0;
        let j = 0;
        while (i < A.length || j < B.length) {
            if (i < A.length && j < B.length && same(A[i], B[j])) { ops.push(['=', A[i]]); i++; j++; } else if (j >= B.length || (i < A.length && table[(i + 1) * width + j] >= table[i * width + j + 1])) ops.push(['-', A[i++]]);
            else ops.push(['+', B[j++]]);
        }
    }

    return ops.concat(a.slice(endA).map((line) => ['=', line]));
}

function words(a, b, left, right) {
    diff(a.split(/(\s+)/), b.split(/(\s+)/)).forEach(([op, text]) => {
        if (op !== '+') left.append(op === '-' ? Object.assign(document.createElement('del'), { textContent: text }) : text);
        if (op !== '-') right.append(op === '+' ? Object.assign(document.createElement('ins'), { textContent: text }) : text);
    });
}

const body = root.querySelector('tbody');
function row(ref, a, b) {
    const tr = document.createElement('tr');
    const [r, left, right] = [0, 1, 2].map(() => tr.appendChild(document.createElement('td')));
    r.className = 'is-ref';
    r.textContent = ref;
    if (a !== null && b !== null && a !== b) words(a, b, left, right);
    else { left.textContent = a ?? ''; right.textContent = b ?? ''; }
    if (a !== null && b === null) left.className = 'is-del';
    if (b !== null && a === null) right.className = 'is-add';
    body.append(tr);
}

(async () => {
    const message = root.querySelector('[data-message]');
    try {
        const left = JSON.parse(root.dataset.left);
        const right = JSON.parse(root.dataset.right);
        const [a, b] = await Promise.all([load(left), load(right)]);
        let changes = 0;
        if (root.dataset.kind === 'word') {
            const ops = diff(await paragraphs(a), await paragraphs(b));
            for (let i = 0; i < ops.length; i++) {
                if (ops[i][0] === '=') continue;
                const del = [];
                const add = [];
                const at = i;
                while (i < ops.length && ops[i][0] !== '=') { (ops[i][0] === '-' ? del : add).push(ops[i][1]); i++; }
                for (let k = 0; k < Math.max(del.length, add.length); k++) { changes++; if (changes <= LIMIT) row('Paragraf ' + (at + k + 1), del[k] ?? null, add[k] ?? null); }
            }
        } else {
            const [A, B] = [await cells(a, left.extension), await cells(b, right.extension)];
            root.querySelector('[data-ref]').textContent = 'Sel';
            [...new Set([...A.keys(), ...B.keys()])].forEach((ref) => {
                if (A.get(ref)?.key === B.get(ref)?.key) return;
                changes++;
                if (changes <= LIMIT) row(ref, A.get(ref)?.text ?? null, B.get(ref)?.text ?? null);
            });
        }
        root.querySelector('[data-summary]').textContent = changes ? `— ${changes} perbedaan` + (changes > LIMIT ? ` (ditampilkan ${LIMIT} pertama)` : '') : '';
        message.textContent = changes ? '' : 'Isi kedua file sama.';
        message.hidden = changes > 0;
        root.querySelector('table').hidden = changes === 0;
    } catch (error) {
        message.textContent = error.message || 'File tidak dapat dibandingkan.';
    }
})();
