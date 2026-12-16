import './bootstrap';
import './table-pager';
import './upload-loading';
import './editor-tools';
import './confirm-dialog';
import './doc-paginate';
import './inline-review-edit';
import './sidebar-toggle';
import './dashboard-fx';
import '../css/plan-charter.css';
import './plan-charter';
import '../css/review-workspace.css';
import './review-workspace';
import '../css/format-editor.css';
import './formats/editor';
import '../css/documents.css';
import '../css/report-charts.css';
import './report-charts';
import './documents/files';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Angka ringkasan halaman daftar 3D & dashboard ([data-countup] di dalam .ams-aa3d / .ams-dashboard) menghitung naik dari 0;
// dilewati bila pengguna memilih gerakan dikurangi.
document.addEventListener('DOMContentLoaded', () => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    document.querySelectorAll('.ams-aa3d [data-countup], .ams-dashboard [data-countup]').forEach((el) => {
        const target = Number(el.dataset.countup) || 0;
        if (!target || String(target) !== el.textContent.trim()) return;
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / 900);
            el.textContent = Math.round(target * (1 - Math.pow(1 - t, 3)));
            if (t < 1) requestAnimationFrame(step);
        };
        el.textContent = '0';
        requestAnimationFrame(step);
    });
});

// Pustaka pratinjau lampiran (Excel / Word) dimuat hanya saat popup pratinjau membutuhkannya
window.amsLazy = {
    xlsx: () => import('xlsx'),
    docx: () => import('docx-preview'),
    pdf: async () => {
        const [lib, worker] = await Promise.all([
            import('pdfjs-dist/legacy/build/pdf.mjs'),
            import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'),
        ]);
        lib.GlobalWorkerOptions.workerSrc = worker.default;

        return lib;
    },
};

// Bersihkan HTML hasil tempel (Word, Excel, web) pada editor TinyMCE (paste_postprocess):
// buang format bawaan sumber — indentasi, margin, jenis/ukuran huruf, warna, spasi, kelas Mso — dan pertahankan
// struktur isi: paragraf, tebal/miring/garis bawah, daftar, tabel (colspan/rowspan), tautan, dan gambar.
window.amsCleanPaste = (root) => {
    root.querySelectorAll('style, meta, link, xml, script, title').forEach((el) => el.remove());
    root.querySelectorAll('*').forEach((el) => {
        if (el.tagName.includes(':')) el.remove(); // <o:p>, <v:shape>, <w:...> dari Word
    });
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_COMMENT);
    const comments = [];
    while (walker.nextNode()) comments.push(walker.currentNode);
    comments.forEach((comment) => comment.remove());

    // Pembungkus format tanpa makna struktur dilepas (isinya tetap)
    root.querySelectorAll('span, font').forEach((el) => {
        if (el.matches('a.kkp-mention *')) return;
        el.replaceWith(...el.childNodes);
    });

    // Gambar berkas lokal Office (file:///…/clip_image001.png) tidak dapat dibuka browser: dibuang
    // (chart yang ikut di clipboard disisipkan oleh resources/js/editor-tools.js)
    root.querySelectorAll('img').forEach((img) => {
        if (!/^(https?:|data:|blob:|\/)/i.test(img.getAttribute('src') || '')) img.remove();
    });

    const keep = { A: ['href', 'title'], IMG: ['src', 'alt', 'width', 'height'], TD: ['colspan', 'rowspan'], TH: ['colspan', 'rowspan'], OL: ['start'] };
    root.querySelectorAll('*').forEach((el) => {
        const mention = el.tagName === 'A' && el.classList.contains('kkp-mention'); // mention lampiran KKP (@file) tetap utuh
        [...el.attributes].forEach((attr) => {
            const name = attr.name.toLowerCase();
            if ((keep[el.tagName] || []).includes(name) || (mention && (name === 'class' || name.startsWith('data-')))) return;
            el.removeAttribute(attr.name);
        });
    });
    root.querySelectorAll('table').forEach((table) => table.setAttribute('border', '1'));
};

// Gambar halaman pertama PDF ke <canvas> (thumbnail, mis. SPT bertanda tangan di Audit Bank).
// File dibaca dari server AMS sendiri (sesi login), tidak dikirim ke layanan luar.
window.amsPdfFirstPage = async (canvas, url) => {
    const pdfjs = await window.amsLazy.pdf();
    const pdf = await pdfjs.getDocument({ url, withCredentials: true }).promise;

    try {
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        // Resolusi 2x lebar tampilan agar tajam di layar HiDPI
        const scale = (Math.max(canvas.clientWidth, 160) * Math.max(window.devicePixelRatio || 1, 2)) / base.width;
        const viewport = page.getViewport({ scale });

        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
    } finally {
        pdf.destroy();
    }
};

// Seluruh halaman PDF sebagai <canvas> di dalam container (mis. SPT bertanda tangan pada Lampiran LHP) —
// tampil di pratinjau dan ikut tercetak (iframe/object PDF tidak ikut tercetak). Dari server AMS sendiri (sesi login).
window.amsPdfPages = async (container, url) => {
    const pdfjs = await window.amsLazy.pdf();
    const pdf = await pdfjs.getDocument({ url, withCredentials: true }).promise;

    try {
        const width = Math.max(container.clientWidth, 480);
        const canvases = [];
        for (let number = 1; number <= pdf.numPages; number++) {
            const page = await pdf.getPage(number);
            const base = page.getViewport({ scale: 1 });
            const viewport = page.getViewport({ scale: (width * 2) / base.width }); // 2x agar tajam saat dicetak
            const canvas = document.createElement('canvas');
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
            canvases.push(canvas);
        }
        container.replaceChildren(...canvases);
    } finally {
        pdf.destroy();
    }
};

Alpine.start();
