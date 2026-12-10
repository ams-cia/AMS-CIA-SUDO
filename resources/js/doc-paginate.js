// Pembagi halaman A4 untuk dokumen review (LHP: resources/views/lhp/document.blade.php;
// KKP: resources/views/working-papers/partials/document.blade.php; DTS: findings/partials/dts-document.blade.php;
// Audit Program: audit-program/partials/document.blade.php).
// Setiap "lembar" sumber (LHP: .lhp-sheet; KKP: .kkp-paper) dipecah menjadi halaman A4 sungguhan. Halaman yang sama
// dipakai untuk tampilan review dan untuk cetak / Simpan PDF, sehingga keduanya identik.
//
// Aturan pemotongan (mirip Word):
// - blok yang tidak muat di sisa halaman dipecah ke bagian-bagiannya (paragraf, butir daftar, baris tabel) agar
//   sisa halaman terisi; hanya blok terkecil (paragraf, gambar, baris tabel) yang dipindah utuh;
// - daftar bernomor yang terpotong tetap melanjutkan nomornya; tabel yang terpotong mengulang judul kolomnya;
// - judul tidak ditinggal sendirian di bawah halaman; .lhp-break / .doc-break (mis. tiap temuan DTS) selalu mulai di halaman baru;
// - blok "jangan dipotong" pindah utuh bila muat di satu halaman.
//
// Elemen yang dipecah diberi data-lhp-split (ikut ter-clone) sehingga halaman dapat digabung kembali
// (amsUnpaginateDoc) — dipakai mode "Edit di Review" (resources/js/inline-review-edit.js).

const HEADING = '.lhp-h1, .lhp-h2, .lhp-h3, .lhp-title, .lhp-toc-title, .lhp-mtl-title, h2, h3, h4, .kkp-label, .dtsr-h, .dtsr-note, .dtsr-kes, .ap-rowhead';
const KEEP_TOGETHER = '.lhp-mtl-block, .lhp-sign, .lhp-cover-body, .lhp-meta, .lhp-address, .spt-paper, .kkp-numbered, .kkp-identity, .kkp-table, .dtsr-kop, .dtsr-sign, .dtsr-info, .ap-info, .ap-sign';
const ATOMIC = 'tr, img, canvas, p, li, h2, h3, h4, hr, .lhp-pageno, .rt-hang';

let splitSeq = 0;

/* ---------------- Potong isi pada posisi teks (format hasil menu) ---------------- */

// Potong elemen pada huruf ke-n: sisa isinya menjadi salinan elemen itu. Leluhur yang ikut terpotong diberi tanda
// data-fmt-cut yang sama pada kedua potongan sehingga dapat digabung kembali tanpa kehilangan apa pun (mergeCuts).
function cutAt(el, offset) {
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    let node = null;
    let left = offset;
    while (walker.nextNode()) {
        node = walker.currentNode;
        if (left <= node.nodeValue.length) break;
        left -= node.nodeValue.length;
    }
    const rest = el.cloneNode(false);
    if (!node) return rest;
    const chain = [];
    for (let up = node.parentElement; up && up !== el; up = up.parentElement) chain.push(up);
    chain.forEach((up) => {
        if (up.tagName === 'OL') lockListNumbers(up);
        up.dataset.fmtCut = up.dataset.fmtCut || String(++splitSeq);
    });
    const range = document.createRange();
    range.setStart(node, left);
    range.setEnd(el, el.childNodes.length);
    rest.append(range.extractContents());
    // Butir daftar yang terpotong tidak bernomor lagi; baris flex (nomor + isi) tetap menjorok di halaman berikutnya
    chain.forEach((up) => {
        const copy = rest.querySelector('[data-fmt-cut="' + up.dataset.fmtCut + '"]');
        if (!copy) return;
        if (copy.tagName === 'LI') { copy.style.listStyleType = 'none'; copy.dataset.fmtPart = '1'; }
        if (getComputedStyle(up).display === 'flex') {
            [...up.children].slice(0, -1).reverse().forEach((before) => {
                const ghost = before.cloneNode(true);
                ghost.classList.add('fmt-ghost');
                ghost.removeAttribute('data-section');
                copy.prepend(ghost);
            });
        }
    });

    return rest;
}

// Posisi potong terjauh yang masih muat, mundur ke batas kata
function fitOffset(el, apply, overflows) {
    const full = el.textContent;
    let low = 0;
    let high = full.length;
    while (low < high) {
        const middle = Math.ceil((low + high) / 2);
        apply(middle);
        if (overflows()) high = middle - 1; else low = middle;
    }
    if (low >= full.length) return full.length;

    return full.slice(0, low).search(/\s\S*$/) + 1;
}

// Gabungkan kembali seluruh potongan (dipanggil setelah halaman disatukan)
function mergeCuts(root) {
    root.querySelectorAll('.fmt-ghost').forEach((ghost) => ghost.remove());
    for (let cut = root.querySelector('[data-fmt-cut]'); cut; cut = root.querySelector('[data-fmt-cut]')) {
        const id = cut.dataset.fmtCut;
        cut.removeAttribute('data-fmt-cut');
        root.querySelectorAll('[data-fmt-cut="' + id + '"]').forEach((piece) => {
            if (cut.tagName === 'TR' && piece.tagName === 'TR') [...piece.cells].forEach((cell, i) => cut.cells[i]?.append(...cell.childNodes));
            else cut.append(...piece.childNodes);
            piece.remove();
        });
        cut.normalize();
    }
}

// 1 mm dalam px, diukur di dalam dokumen (ikut skala zoom tampilan, mis. panel tinjauan KKP)
function mmToPx(doc) {
    const probe = document.createElement('div');
    probe.style.cssText = 'position:absolute;visibility:hidden;width:100mm;height:0;left:0;top:0';
    doc.appendChild(probe);
    const px = probe.getBoundingClientRect().width / 100;
    probe.remove();

    return px;
}

// Nomor butir daftar dikunci (li[value]) sebelum dipecah agar penomoran tetap berlanjut di halaman berikutnya
function lockListNumbers(list) {
    if (list.tagName !== 'OL') return;
    let number = parseInt(list.getAttribute('start') || '1', 10);
    [...list.children].forEach((item) => {
        if (item.tagName !== 'LI') return;
        if (item.hasAttribute('value')) number = parseInt(item.getAttribute('value'), 10);
        item.setAttribute('value', String(number));
        number++;
    });
}

function hasOwnText(el) {
    return [...el.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '');
}

// Blok dapat dipecah ke anak-anaknya (bukan paragraf / baris / gambar, tanpa teks langsung)
function canSplit(el, pageAvailable) {
    if (!el.children.length || hasOwnText(el) || el.matches(ATOMIC)) return false;
    if (el.matches(KEEP_TOGETHER) && el.getBoundingClientRect().height <= pageAvailable) return false;

    return true;
}

// Anak-anak sebuah blok yang dipecah (tabel: bagian tbody/tfoot; judul kolom diulang oleh pembungkusnya)
function splitParts(el) {
    if (!el.dataset.lhpSplit) el.dataset.lhpSplit = String(++splitSeq);
    if (el.tagName === 'OL') lockListNumbers(el);
    if (el.tagName === 'TABLE') {
        return [...el.children].filter((child) => !['THEAD', 'COLGROUP', 'CAPTION'].includes(child.tagName));
    }

    return [...el.children];
}

/* ---------------- Jenis dokumen ---------------- */

const LHP = {
    selector: '[data-lhp-document]',
    paginatedClass: 'lhp-paginated',
    event: 'lhp-paginated',
    sheets: (doc) => [...doc.querySelectorAll(':scope > .lhp-sheet')],
    cell: (sheet) => sheet.tBodies[0]?.rows[0]?.cells[0],
    pageHeight: (sheet, mm) => (sheet.classList.contains('lhp-mtl') ? 210 : 297) * mm,
    available(sheet, mm, cell) {
        const padBottom = parseFloat(getComputedStyle(cell).paddingBottom) || 0;

        return this.pageHeight(sheet, mm) - (sheet.tHead ? sheet.tHead.getBoundingClientRect().height : 0) - padBottom - 2;
    },
    newPage(sheet, cell, index, first) {
        const wrap = document.createElement('div');
        wrap.className = 'lhp-page' + (sheet.classList.contains('lhp-mtl') ? ' lhp-page-landscape' : '') + (sheet.classList.contains('lhp-plain') ? ' lhp-page-plain' : '');
        wrap.dataset.docSheet = String(index);
        if (sheet.classList.contains('lhp-first') && first) wrap.classList.add('lhp-page-first');
        const table = sheet.cloneNode(false);
        if (sheet.tHead) table.appendChild(sheet.tHead.cloneNode(true));
        const tbody = document.createElement('tbody');
        const body = tbody.insertRow().insertCell();
        body.className = cell.className;
        if (cell.getAttribute('style')) body.setAttribute('style', cell.getAttribute('style'));
        table.appendChild(tbody);
        wrap.appendChild(table);
        sheet.parentNode.insertBefore(wrap, sheet);

        return { wrap, body, height: () => table.getBoundingClientRect().height };
    },
    pages: (doc) => [...doc.querySelectorAll(':scope > .lhp-page')],
    // Halaman digabung kembali: tabel lembar dikeluarkan dari pembungkus halaman
    restore(first) {
        const table = first.querySelector(':scope > .lhp-sheet');
        first.parentNode.insertBefore(table, first);
        first.remove();

        return table.tBodies[0].rows[0].cells[0];
    },
    pageCell: (page) => page.querySelector(':scope > .lhp-sheet').tBodies[0].rows[0].cells[0],
    // "Halaman x dari y" di kanan bawah; sampul tanpa nomor, halaman 1 = Daftar Isi (permintaan pengguna 2026-12-08)
    pageNo: (page) => ({ right: page.classList.contains('lhp-page-landscape') ? '18mm' : '25mm', bottom: '7mm' }),
    unnumbered: (page) => isCoverPage(page),
    after() {},
    clean() {},
};

const KKP = {
    selector: '[data-kkp-document]',
    paginatedClass: 'kkp-paginated',
    event: 'kkp-paginated',
    sheets: (doc) => [...doc.querySelectorAll(':scope > .kkp-paper')],
    cell: (sheet) => sheet.querySelector(':scope > .kkp-flow > tbody > tr > td'),
    pageHeight: (sheet, mm) => 297 * mm,
    available(sheet, mm) {
        const style = getComputedStyle(sheet);

        return this.pageHeight(sheet, mm) - (parseFloat(style.paddingTop) || 0) - (parseFloat(style.paddingBottom) || 0) - 2;
    },
    // Halaman KKP: kertas A4 dengan logo & "Satuan Pengawasan Intern" di setiap halaman
    newPage(sheet, cell, index) {
        const page = sheet.cloneNode(false);
        page.classList.add('kkp-page');
        page.dataset.docSheet = String(index);
        sheet.querySelectorAll(':scope > .kkp-logo, :scope > .kkp-unit').forEach((el) => page.appendChild(el.cloneNode(true)));
        const flow = sheet.querySelector(':scope > .kkp-flow').cloneNode(false);
        const source = sheet.querySelector(':scope > .kkp-flow');
        [source.tHead, source.tFoot].forEach((part) => { if (part) flow.appendChild(part.cloneNode(true)); });
        const tbody = document.createElement('tbody');
        const body = tbody.insertRow().insertCell();
        flow.appendChild(tbody);
        page.appendChild(flow);
        sheet.parentNode.insertBefore(page, sheet);

        return { wrap: page, body, height: () => page.getBoundingClientRect().height };
    },
    pages: (doc) => [...doc.querySelectorAll(':scope > .kkp-page')],
    restore(first) {
        first.classList.remove('kkp-page');

        return KKP.cell(first);
    },
    pageCell: (page) => KKP.cell(page),
    pageNo: () => ({ right: '25.4mm', bottom: '12mm' }),
    after() {},
    clean() {},
};

// DTS (template revisi, A4 lanskap): satu kertas .dtsr dipecah per halaman; kop hanya di halaman pertama,
// bar "TEMUAN NO. n" (thead) diulang bila temuan terpotong, footer "Halaman x dari y" di setiap halaman
const DTS = {
    selector: '[data-dts-document]',
    paginatedClass: 'dts-paginated',
    splitRows: true,
    event: 'dts-paginated',
    sheets: (doc) => [...doc.querySelectorAll(':scope > .dtsr')],
    cell: (sheet) => sheet,
    pageHeight: (sheet, mm) => 210 * mm,
    available(sheet, mm) {
        const style = getComputedStyle(sheet);

        return this.pageHeight(sheet, mm) - (parseFloat(style.paddingTop) || 0) - (parseFloat(style.paddingBottom) || 0) - 2;
    },
    newPage(sheet, cell, index) {
        const page = sheet.cloneNode(false);
        page.classList.add('dtsr-page');
        page.dataset.docSheet = String(index);
        sheet.parentNode.insertBefore(page, sheet);

        return { wrap: page, body: page, height: () => page.getBoundingClientRect().height };
    },
    pages: (doc) => [...doc.querySelectorAll(':scope > .dtsr-page')],
    restore(first) {
        first.classList.remove('dtsr-page');

        return first;
    },
    pageCell: (page) => page,
    after(doc) {
        const pages = this.pages(doc);
        pages.forEach((page, index) => {
            const foot = document.createElement('div');
            foot.className = 'dtsr-pagefoot';
            foot.textContent = (doc.dataset.footer ? doc.dataset.footer + '  |  ' : '') + 'Halaman ' + (index + 1) + ' dari ' + pages.length;
            page.appendChild(foot);
        });
    },
    clean: (doc) => doc.querySelectorAll('.dtsr-pagefoot').forEach((foot) => foot.remove()),
};

// Audit Program DA-004AP (A4 lanskap): kop logo hanya di halaman pertama, judul kolom tabel diulang di setiap halaman
const AP = {
    selector: '[data-ap-document]',
    paginatedClass: 'ap-paginated',
    splitText: true,
    event: 'ap-paginated',
    sheets: (doc) => [...doc.querySelectorAll(':scope > .ap-paper')],
    cell: (sheet) => sheet,
    pageHeight: (sheet, mm) => 210 * mm,
    available(sheet, mm) {
        const style = getComputedStyle(sheet);

        return this.pageHeight(sheet, mm) - (parseFloat(style.paddingTop) || 0) - (parseFloat(style.paddingBottom) || 0) - 2;
    },
    newPage(sheet, cell, index) {
        const page = sheet.cloneNode(false);
        page.classList.add('ap-page');
        page.dataset.docSheet = String(index);
        sheet.parentNode.insertBefore(page, sheet);

        return { wrap: page, body: page, height: () => page.getBoundingClientRect().height };
    },
    pages: (doc) => [...doc.querySelectorAll(':scope > .ap-page')],
    restore(first) {
        first.classList.remove('ap-page');

        return first;
    },
    pageCell: (page) => page,
    pageNo: () => ({ right: '22mm', bottom: '5mm' }),
    after() {},
    clean() {},
};

// Format hasil menu Perubahan Format Surat (resources/views/formats/document.blade.php), untuk semua jenis dokumen:
// tiap .fmt-sheet (kop, isi, kaki) dipecah per halaman sesuai ukuran kertasnya; kop & kaki diulang menurut pengaturan.
// Kelas & kejadian "…-paginated" mengikuti jenis dokumennya (data-paginated-class).
const FMT = {
    selector: '[data-fmt-document]',
    splitRange: true,
    sheets: (doc) => [...doc.querySelectorAll(':scope > .fmt-sheet')],
    cell: (sheet) => sheet.querySelector(':scope > .fmt-body'),
    pageHeight: (sheet, mm) => parseFloat(sheet.dataset.height) * mm,
    available(sheet, mm) {
        const part = (name) => sheet.querySelector(':scope > .' + name)?.getBoundingClientRect().height || 0;

        return this.pageHeight(sheet, mm) - part('fmt-head') - part('fmt-foot') - 2;
    },
    newPage(sheet, cell, index, first) {
        const page = sheet.cloneNode(false);
        page.classList.add('fmt-page');
        page.dataset.docSheet = String(index);
        if (!first) page.removeAttribute('data-restart');
        const head = sheet.querySelector(':scope > .fmt-head');
        const keepHead = first || sheet.dataset.header === 'all';
        const headCopy = head.cloneNode(keepHead);
        if (!keepHead) headCopy.classList.add('is-empty');
        const body = cell.cloneNode(false);
        page.append(headCopy, body, sheet.querySelector(':scope > .fmt-foot').cloneNode(true));
        sheet.parentNode.insertBefore(page, sheet);

        return { wrap: page, body, height: () => page.getBoundingClientRect().height };
    },
    pages: (doc) => [...doc.querySelectorAll(':scope > .fmt-page')],
    restore(first) {
        first.classList.remove('fmt-page');

        return FMT.cell(first);
    },
    pageCell: (page) => FMT.cell(page),
    // Nomor halaman (kotak data Nomor / Jumlah Halaman); bagian bertanda data-restart memulai dari 1 lagi
    // dan jumlah halamannya dihitung dari situ (mis. Laporan: sampul tanpa nomor, Daftar Isi = halaman 1)
    after(doc) {
        let number = 0;
        const runs = [];
        const set = (page, selector, text) => page.querySelectorAll(selector).forEach((el) => { el.textContent = text; });
        this.pages(doc).forEach((page) => {
            const restart = page.hasAttribute('data-restart');
            if (restart || !runs.length) runs.push([]);
            number = restart ? 1 : number + 1;
            runs[runs.length - 1].push([page, number]);
        });
        runs.forEach((run) => {
            const total = String(run[run.length - 1][1]);
            run.forEach(([page, no]) => {
                page.dataset.printedNo = String(no);
                set(page, '[data-page-no]', String(no));
                set(page, '[data-page-total]', total);
            });
        });
    },
    clean() {},
    merged: mergeCuts,
    pageNo: () => ({ right: 'var(--fmt-mr)', bottom: 'max(2mm, calc(var(--fmt-fb) / 2 - 1.5mm))' }),
    unnumbered: (page) => isCoverPage(page),
};

const TYPES = [FMT, LHP, KKP, DTS, AP];
const typeOf = (doc) => TYPES.find((type) => doc?.matches?.(type.selector));

// Nomor halaman "Halaman x dari y" di kanan bawah setiap halaman Audit Program, KKP, DTS, dan Laporan Audit
// (DTS bawaan sudah memilikinya di footer .dtsr-pagefoot). Gaya ditulis langsung agar sama di review, cetak, dan pratinjau.
const PAGE_NO_DOCS = '[data-ap-document], [data-kkp-document], [data-dts-document], [data-lhp-document]';

// Sampul Laporan (bawaan: tabel data-lhp-page="cover" di dalam halaman; format surat: bagian sampul)
function isCoverPage(page) {
    return page.matches('[data-lhp-page="cover"]') || !!page.querySelector(':scope > [data-lhp-page="cover"]');
}

function numberPages(doc, type) {
    if (!type.pageNo || !doc.matches(PAGE_NO_DOCS)) return;
    if (doc.querySelector('[data-page-no]')) return; // format surat sudah memuat nomor halaman sendiri
    const pages = type.pages(doc).filter((page) => !type.unnumbered?.(page));
    pages.forEach((page, index) => {
        page.dataset.printedNo = String(index + 1);
        const label = document.createElement('div');
        label.className = 'doc-pageno';
        label.textContent = 'Halaman ' + (index + 1) + ' dari ' + pages.length;
        Object.assign(label.style, {
            position: 'absolute', margin: '0', fontFamily: 'Arial, Helvetica, sans-serif', fontSize: '8pt', fontWeight: '400',
            fontStyle: 'normal', lineHeight: '1', color: '#555', whiteSpace: 'nowrap', pointerEvents: 'none', userSelect: 'none',
        }, type.pageNo(page));
        if (getComputedStyle(page).position === 'static') page.style.position = 'relative';
        page.appendChild(label);
    });
}

// Daftar Isi Laporan: setiap baris .lhp-toc diberi titik-titik dan nomor halaman judul yang sama di isi laporan
// (dicocokkan menurut teks judul tanpa penomoran, berurutan; nomor = nomor halaman yang tercetak di halaman itu)
const TOC_HEADINGS = '.lhp-h1, .lhp-h2, .lhp-h3, h2, h3';
const tocKey = (text) => String(text || '').replace(/\u00a0/g, ' ').trim()
    .replace(/^([ivxlc]+|\d+|[a-z])[.)]\s*/i, '').toLowerCase().normalize('NFKD').replace(/[^a-z0-9]/g, '');

function fillToc(doc, type) {
    const tocs = [...doc.querySelectorAll('.lhp-toc')];
    if (!tocs.length) return;
    const pages = type.pages(doc);
    const headings = [...doc.querySelectorAll(TOC_HEADINGS)].filter((el) => !el.closest('.lhp-toc')
        && tocs.every((toc) => toc.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING)
        && !(el.parentElement?.closest(TOC_HEADINGS)));
    const keys = headings.map((el) => tocKey(el.textContent));
    let from = 0;
    tocs.forEach((toc) => [...toc.children].forEach((row) => {
        if (!row.querySelector(':scope > .lhp-toc-no')) {
            const text = document.createElement('span');
            text.className = 'lhp-toc-text';
            text.append(...row.childNodes);
            const dots = document.createElement('span');
            dots.className = 'lhp-toc-dots';
            dots.setAttribute('aria-hidden', 'true');
            const no = document.createElement('span');
            no.className = 'lhp-toc-no';
            row.append(text, dots, no);
            row.classList.add('lhp-toc-row');
        }
        const key = tocKey(row.querySelector(':scope > .lhp-toc-text').textContent);
        const index = key ? keys.indexOf(key, from) : -1;
        let number = '';
        if (index >= 0) {
            from = index + 1;
            const page = pages.find((candidate) => candidate.contains(headings[index]));
            number = page?.dataset.printedNo || (page ? String(pages.indexOf(page) + 1) : '');
        }
        row.querySelector(':scope > .lhp-toc-no').textContent = number;
    }));
}

function paginateSheet(sheet, type, mm, sheetIndex) {
    const cell = type.cell(sheet);
    if (!cell) return;
    const pageHeight = type.pageHeight(sheet, mm);
    const available = type.available(sheet, mm, cell);
    let page = null;
    let count = 0;

    const newPage = () => {
        const created = type.newPage(sheet, cell, sheetIndex, count === 0);
        count++;
        page = { ...created, clones: new Map(), placed: [] };
    };

    // Pembungkus (div isi, daftar, tabel) dibuat ulang di halaman yang sedang diisi
    const parentFor = (chain) => {
        let parent = page.body;
        chain.forEach((original) => {
            let clone = page.clones.get(original);
            if (!clone) {
                clone = original.cloneNode(false);
                if (original.tagName === 'TABLE') {
                    const colgroup = original.querySelector(':scope > colgroup');
                    if (colgroup) clone.appendChild(colgroup.cloneNode(true));
                    if (original.tHead) clone.appendChild(original.tHead.cloneNode(true)); // judul kolom berulang
                }
                parent.appendChild(clone);
                page.clones.set(original, clone);
            }
            parent = clone;
        });

        return parent;
    };

    const isEmptyClone = (el) => [...el.childNodes].every((node) => (node.nodeType === Node.TEXT_NODE && !node.textContent.trim())
        || (node.nodeType === Node.ELEMENT_NODE && ['THEAD', 'COLGROUP'].includes(node.tagName)));

    const removeAtom = (atom) => {
        let parent = atom.node.parentNode;
        atom.node.remove();
        while (parent && parent !== page.body && isEmptyClone(parent)) {
            const next = parent.parentNode;
            [...page.clones.entries()].forEach(([original, clone]) => { if (clone === parent) page.clones.delete(original); });
            parent.remove();
            parent = next;
        }
    };

    const overflows = () => page.height() > pageHeight + 0.5;

    const place = (atom) => {
        parentFor(atom.chain).appendChild(atom.node);
        page.placed.push(atom);
    };

    // Antrean blok: blok besar dipecah hanya bila perlu (meluap)
    const queue = [...cell.children].map((node) => ({ node, chain: [] }));

    // Baris tabel yang tidak muat dipotong seperti Word (hanya dokumen dengan splitRows, mis. DTS): isi sel terpanjang
    // dibagi per baris teks / per blok; sisanya menjadi baris lanjutan (label diberi "(lanjutan)") di halaman berikutnya.
    const splitRow = (atom) => {
        const tr = atom.node;
        if (!type.splitRows || tr.tagName !== 'TR') return false;
        const unitsOf = (td) => {
            const blocks = [...td.children];
            if (blocks.length > 1 && !hasOwnText(td)) return { kind: 'el', count: blocks.length };
            if (td.children.length) return null;
            const lines = td.textContent.replace(/^\s*\n/, '').replace(/\n\s*$/, '').split('\n');
            return lines.length > 1 ? { kind: 'text', count: lines.length, lines } : null;
        };
        const cells = [...tr.cells];
        const target = cells.map((td) => [td, unitsOf(td)]).filter(([, units]) => units)
            .sort((a, b) => b[0].getBoundingClientRect().height - a[0].getBoundingClientRect().height)[0];
        if (!target) return false;
        const [td, units] = target;
        const index = cells.indexOf(td);
        const full = tr.cloneNode(true);
        const keep = (row, from, to) => {
            const cellAt = row.cells[index];
            if (units.kind === 'text') {
                cellAt.textContent = units.lines.slice(from, to).join('\n');
            } else {
                [...cellAt.children].forEach((child, i) => { if (i < from || i >= to) child.remove(); });
            }
        };
        for (let k = units.count - 1; k >= 1; k--) {
            const trial = full.cloneNode(true);
            keep(trial, 0, k);
            tr.replaceChildren(...trial.childNodes);
            if (overflows()) continue;
            const rest = full.cloneNode(true);
            keep(rest, k, units.count);
            [...rest.cells].forEach((other, i) => { if (i !== index && other.classList.contains('l')) other.append(' (lanjutan)'); });
            queue.unshift({ node: rest, chain: atom.chain });
            return true;
        }
        tr.replaceChildren(...full.childNodes);

        return false;
    };

    // Audit Program: hanya baris tinggi (> 40 mm) yang dipotong; tiap teks (.ap-text, .ap-ket) dibagi di batas kata tanpa
    // kehilangan satu karakter pun, sehingga posisi komentar (data-section) tetap cocok. Baris lanjutan hanya berisi sisa teks.
    const splitText = (atom) => {
        const tr = atom.node;
        if (tr.tagName !== 'TR' || tr.getBoundingClientRect().height < 40 * mm) return false;
        const full = tr.cloneNode(true);
        const parts = (row) => [...row.querySelectorAll('.ap-text, .ap-ket')];
        const blocks = parts(tr);
        const texts = blocks.map((el) => el.textContent);
        const giveUp = () => { tr.replaceChildren(...full.childNodes); return false; };
        blocks.forEach((el) => { el.textContent = ''; });
        if (!blocks.length || overflows()) return giveUp();
        const cuts = blocks.map((el, i) => {
            const text = texts[i];
            let low = 0;
            let high = text.length;
            while (low < high) {
                const middle = Math.ceil((low + high) / 2);
                el.textContent = text.slice(0, middle);
                if (overflows()) high = middle - 1; else low = middle;
            }
            el.textContent = '';
            if (low === text.length) return low;

            return text.slice(0, low).search(/\s\S*$/) + 1; // mundur ke batas kata
        });
        if (cuts.every((cut) => cut === 0) || cuts.every((cut, i) => cut === texts[i].length)) return giveUp();
        const rest = full.cloneNode(true);
        blocks.forEach((el, i) => { el.textContent = texts[i].slice(0, cuts[i]); });
        rest.classList.remove('ap-head', 'ap-rowhead');
        rest.querySelectorAll('.ap-row-title, .ap-hint, .ap-name').forEach((el) => el.remove());
        rest.querySelectorAll('td.no, td.c, .ap-item > span').forEach((el) => { el.textContent = ''; });
        parts(rest).forEach((el, i) => { el.textContent = texts[i].slice(cuts[i]); });
        queue.unshift({ node: rest, chain: atom.chain });

        return true;
    };
    // Format hasil menu: baris tabel tinggi (> 40 mm) atau blok yang lebih tinggi dari satu halaman dipotong di batas kata
    const splitRange = (atom, force = false) => {
        const el = atom.node;
        const isRow = el.tagName === 'TR';
        if (el.nodeType !== Node.ELEMENT_NODE || el.matches('img, canvas, hr') || (!isRow && !force)
            || (isRow && el.getBoundingClientRect().height < 40 * mm)) return false;
        const parts = isRow ? [...el.cells] : [el];
        const original = parts.map((part) => [...part.childNodes].map((node) => node.cloneNode(true)));
        const lengths = parts.map((part) => part.textContent.length);
        const fill = (index, keep) => {
            parts[index].replaceChildren(...original[index].map((node) => node.cloneNode(true)));
            if (keep < lengths[index]) cutAt(parts[index], keep);
        };
        const giveUp = () => { parts.forEach((part, i) => part.replaceChildren(...original[i])); return false; };
        // Sel tanpa teks (gambar) tidak dipotong
        parts.forEach((part) => part.replaceChildren());
        if (overflows()) return giveUp();
        const cuts = parts.map((part, i) => {
            const probe = { textContent: original[i].map((node) => node.textContent).join('') };
            const cut = fitOffset(probe, (keep) => fill(i, keep), overflows);
            part.replaceChildren();

            return cut;
        });
        if (cuts.every((cut) => cut === 0) || cuts.every((cut, i) => cut >= lengths[i])) return giveUp();
        const rest = el.cloneNode(false);
        const id = el.dataset.fmtCut || String(++splitSeq);
        parts.forEach((part, i) => {
            part.replaceChildren(...original[i]);
            const tail = cuts[i] >= lengths[i] ? part.cloneNode(false) : cutAt(part, cuts[i]);
            if (isRow) rest.append(tail); else rest.append(...tail.childNodes);
        });
        rest.classList.remove('ap-head', 'ap-rowhead');
        el.dataset.fmtCut = id;
        rest.dataset.fmtCut = id;
        queue.unshift({ node: rest, chain: atom.chain });

        return true;
    };
    const split = (atom) => (type.splitRange ? splitRange(atom) : type.splitText ? splitText(atom) : splitRow(atom));

    newPage();
    while (queue.length) {
        const atom = queue.shift();
        if (page.placed.length && atom.node.matches?.('.lhp-break, .doc-break')) newPage();
        place(atom);
        if (!overflows()) continue;
        if (split(atom)) continue;

        removeAtom(atom);
        page.placed.pop();
        // Blok yang bisa dipecah: anak-anaknya ditempatkan satu per satu (mengisi sisa halaman)
        if (canSplit(atom.node, available)) {
            queue.unshift(...splitParts(atom.node).map((node) => ({ node, chain: [...atom.chain, atom.node] })));
            continue;
        }
        if (!page.placed.length) {
            place(atom); // lebih tinggi dari satu halaman & tidak bisa dipecah: tetap di halaman ini
            if (type.splitRange) splitRange(atom, true);
            continue;
        }
        // Judul tidak ditinggal sendirian di bawah halaman: ikut pindah bersama blok berikutnya
        const carry = [atom];
        while (page.placed.length > 1 && page.placed[page.placed.length - 1].node.matches?.(HEADING)) {
            const heading = page.placed.pop();
            removeAtom(heading);
            carry.unshift(heading);
        }
        newPage();
        carry.forEach(place);
        // Baris yang lebih tinggi dari satu halaman: dipotong di halaman baru ini
        if (overflows() && !split(carry[carry.length - 1]) && type.splitRange && canSplit(carry[carry.length - 1].node, available) === false) splitRange(carry[carry.length - 1], true);
    }

    sheet.remove();
}

window.amsPaginateDoc = (doc) => {
    const type = typeOf(doc);
    const paginatedClass = doc?.dataset?.paginatedClass || type?.paginatedClass;
    if (!type || doc.classList.contains(paginatedClass)) return;
    const mm = mmToPx(doc);
    type.sheets(doc).forEach((sheet, index) => paginateSheet(sheet, type, mm, index));
    type.after(doc);
    numberPages(doc, type);
    fillToc(doc, type);
    doc.classList.add(paginatedClass);
    doc.dispatchEvent(new CustomEvent(type.event || paginatedClass, { bubbles: true }));
    doc.dispatchEvent(new CustomEvent('doc-paginated', { bubbles: true }));
};

// Gabungkan isi halaman berikutnya ke halaman sebelumnya: potongan blok yang sama (data-lhp-split) disatukan kembali
function mergeInto(target, source) {
    const children = [...source.childNodes];
    const firstElement = children.find((n) => n.nodeType === Node.ELEMENT_NODE && !['THEAD', 'COLGROUP'].includes(n.tagName));
    children.forEach((child) => {
        if (child.nodeType === Node.ELEMENT_NODE && ['THEAD', 'COLGROUP'].includes(child.tagName) && target.tagName === 'TABLE') return;
        const last = target.lastElementChild;
        if (child === firstElement && child.dataset.lhpSplit && last?.dataset.lhpSplit === child.dataset.lhpSplit) {
            mergeInto(last, child);
            return;
        }
        target.appendChild(child);
    });
}

// Kembalikan halaman-halaman menjadi satu lembar per bagian (isi & lampiran PDF tetap)
window.amsUnpaginateDoc = (doc) => {
    const type = typeOf(doc);
    const paginatedClass = doc?.dataset?.paginatedClass || type?.paginatedClass;
    if (!type || !doc.classList.contains(paginatedClass)) return;
    doc.querySelectorAll('.doc-pageno').forEach((label) => label.remove());
    type.pages(doc).forEach((page) => { delete page.dataset.printedNo; });
    type.clean(doc);
    const groups = new Map();
    type.pages(doc).forEach((page) => {
        const key = page.dataset.docSheet;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(page);
    });
    groups.forEach((pages) => {
        const [first, ...rest] = pages;
        const cells = rest.map((page) => type.pageCell(page));
        const body = type.restore(first);
        cells.forEach((cell) => mergeInto(body, cell));
        rest.forEach((page) => page.remove());
        type.merged?.(body);
    });
    doc.classList.remove(paginatedClass);
};

window.amsRepaginateDoc = (doc) => {
    window.amsUnpaginateDoc(doc);
    window.amsPaginateDoc(doc);
};

// Nama lama (LHP)
window.amsPaginateLhp = window.amsPaginateDoc;
window.amsUnpaginateLhp = window.amsUnpaginateDoc;
window.amsRepaginateLhp = window.amsRepaginateDoc;

const imagesLoaded = (root) => Promise.all([...root.querySelectorAll('img')].map((img) => (img.complete
    ? Promise.resolve()
    : new Promise((resolve) => { img.addEventListener('load', resolve, { once: true }); img.addEventListener('error', resolve, { once: true }); }))));

// Dijalankan otomatis: tunggu lampiran PDF (SPT bertanda tangan / Surat Kuasa), gambar, dan huruf selesai dimuat
document.addEventListener('DOMContentLoaded', async () => {
    const docs = [...document.querySelectorAll(TYPES.map((type) => type.selector).join(','))];
    if (!docs.length) return;
    const pdfs = [...document.querySelectorAll('[data-pdf-pages]')].map((container) => window.amsPdfPages(container, container.dataset.pdfPages)
        .catch(() => {
            container.innerHTML = '<p class="lhp-empty">Lampiran PDF tidak dapat ditampilkan. <a href="' + container.dataset.pdfPages + '" target="_blank" rel="noopener">Buka berkas</a></p>';
        }));
    await Promise.allSettled(pdfs);
    await Promise.all(docs.map(imagesLoaded));
    if (document.fonts?.ready) await document.fonts.ready;
    docs.forEach((doc) => window.amsPaginateDoc(doc));
});
