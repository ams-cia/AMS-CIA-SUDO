// Mode "Edit di Review" pada dokumen review A4 (LHP: Penyelia; KKP: Ketua Tim) — tombol & URL hanya dirender untuk
// yang berhak; server memeriksa ulang (LhpController::inlineUpdate, WorkingPaperController::inlineUpdate).
// Isi yang boleh diedit ditandai di dokumen:
//   LHP  [data-lhp-field="pembuka"], [data-lhp-narrative="{finding_id}"]   → payload fields / narratives
//   KKP  [data-inline-key="s{section_id}.{field}"]                          → payload values
//   [data-inline-plain] / [data-lhp-plain]: dikirim sebagai teks biasa.
// Enter, hapus baris, spasi, perbaiki kata langsung di halaman. "Perbarui halaman" membagi ulang halaman; "Simpan"
// menggabungkan potongan lintas halaman (amsUnpaginateDoc) lalu mengirim isi ke server.
//
// Markup root: <div data-inline-edit data-url data-csrf data-doc="[data-kkp-document]"> berisi [data-inline-bar],
// [data-inline-status], [data-inline-refresh], [data-inline-save], [data-inline-cancel]; tombol masuk [data-inline-start].

const EDITABLE = '[data-lhp-field], [data-lhp-narrative], [data-inline-key]';

function whenPaginated(doc, paginatedClass) {
    return doc.classList.contains(paginatedClass)
        ? Promise.resolve()
        : new Promise((resolve) => doc.addEventListener('doc-paginated', resolve, { once: true }));
}

function cleanCopy(el) {
    const copy = el.cloneNode(true);
    copy.querySelectorAll('.lhp-empty, .kkp-empty, .fmt-ghost, mark.spt-mark').forEach((node) => {
        if (node.matches('mark')) node.replaceWith(...node.childNodes); else node.remove();
    });
    copy.querySelectorAll('[data-lhp-split], [data-fmt-cut], [data-fmt-part], [contenteditable], li[value]').forEach((node) => {
        node.removeAttribute('data-lhp-split');
        node.removeAttribute('data-fmt-cut');
        if (node.hasAttribute('data-fmt-part')) { node.removeAttribute('data-fmt-part'); node.style.listStyleType = ''; if (!node.getAttribute('style')) node.removeAttribute('style'); }
        node.removeAttribute('contenteditable');
        if (node.tagName === 'LI') node.removeAttribute('value');
    });

    return copy;
}

const fieldHtml = (el) => cleanCopy(el).innerHTML.trim();

function fieldText(el) {
    const copy = cleanCopy(el);
    copy.querySelectorAll('br').forEach((br) => br.replaceWith('\n'));
    copy.querySelectorAll('p, div').forEach((block) => block.append('\n\n'));

    return copy.textContent.replace(/\n{3,}/g, '\n\n').trim();
}

document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-inline-edit]');
    const doc = root ? document.querySelector(root.dataset.doc || '[data-lhp-document]') : null;
    if (!root || !doc) return;

    const paginatedClass = root.dataset.paginatedClass || 'lhp-paginated';
    const bar = root.querySelector('[data-inline-bar]');
    const startButtons = document.querySelectorAll('[data-inline-start]');
    const status = root.querySelector('[data-inline-status]');
    let active = false;
    let dirty = false;
    let busy = false;

    const setStatus = (text) => { if (status) status.textContent = text; };

    const enable = () => doc.querySelectorAll(EDITABLE).forEach((el) => {
        el.setAttribute('contenteditable', 'true');
        el.classList.add('inline-editable');
    });

    const start = async () => {
        await whenPaginated(doc, paginatedClass);
        active = true;
        document.execCommand('defaultParagraphSeparator', false, 'p');
        enable();
        bar.classList.remove('hidden');
        startButtons.forEach((button) => button.classList.add('hidden'));
        doc.classList.add('inline-edit-active');
        document.dispatchEvent(new CustomEvent('inline-edit-start'));
        setStatus('Mode edit aktif — klik isi yang bergaris biru lalu ketik.');
        doc.querySelector(EDITABLE)?.focus();
    };

    const repaginate = () => {
        window.amsRepaginateDoc(doc);
        if (active) enable();
        setStatus(dirty ? 'Halaman diperbarui — belum disimpan.' : 'Halaman diperbarui.');
    };

    const collect = () => {
        window.amsUnpaginateDoc(doc);
        const fields = {};
        const narratives = {};
        const values = {};
        doc.querySelectorAll(EDITABLE).forEach((el) => {
            const plain = el.hasAttribute('data-lhp-plain') || el.hasAttribute('data-inline-plain');
            const value = plain ? fieldText(el) : fieldHtml(el);
            if (el.dataset.inlineKey) values[el.dataset.inlineKey] = value;
            else if (el.dataset.lhpNarrative) narratives[el.dataset.lhpNarrative] = value;
            else fields[el.dataset.lhpField] = value;
        });

        return { fields, narratives, values };
    };

    const save = async () => {
        if (busy) return;
        busy = true;
        const payload = collect();
        window.amsPaginateDoc(doc);
        enable();
        setStatus('Menyimpan…');
        try {
            const response = await fetch(root.dataset.url, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(payload),
            });
            if (!response.ok) {
                let message = 'Gagal menyimpan (HTTP ' + response.status + ').';
                try { message = (await response.json()).message || message; } catch (e) { /* bukan JSON */ }
                throw new Error(response.status === 403 ? 'Anda tidak berwenang mengedit dokumen ini. ' + message : message);
            }
            dirty = false;
            window.location.reload(); // dimuat ulang dari isi tersimpan, lalu dibagi ulang per halaman
        } catch (error) {
            busy = false;
            setStatus('Belum tersimpan.');
            window.amsAlert(error.message || 'Gagal menyimpan perubahan.', { title: 'Gagal menyimpan', tone: 'warning' });
        }
    };

    const cancel = async () => {
        if (dirty && !(await window.amsConfirm('Perubahan yang belum disimpan akan dibuang. Batalkan edit?', { title: 'Batalkan edit?', okLabel: 'Ya, Batalkan', tone: 'warning' }))) return;
        dirty = false;
        window.location.reload();
    };

    startButtons.forEach((button) => button.addEventListener('click', start));
    root.querySelector('[data-inline-refresh]')?.addEventListener('click', repaginate);
    root.querySelector('[data-inline-save]')?.addEventListener('click', save);
    root.querySelector('[data-inline-cancel]')?.addEventListener('click', cancel);

    doc.addEventListener('input', (event) => {
        if (!active || !event.target.closest?.(EDITABLE)) return;
        dirty = true;
        setStatus('Ada perubahan yang belum disimpan.');
    });

    // Klik isian kosong: teks petunjuk dihapus agar bisa langsung diketik
    doc.addEventListener('focusin', (event) => {
        const field = event.target.closest?.(EDITABLE);
        if (!active || !field) return;
        const placeholder = field.querySelector(':scope > .lhp-empty, :scope > .kkp-empty');
        if (placeholder && field.children.length === 1) placeholder.replaceWith(Object.assign(document.createElement('p'), { innerHTML: '<br>' }));
    });

    // Tempel = teks biasa (format dirapikan saat disimpan)
    doc.addEventListener('paste', (event) => {
        if (!active || !event.target.closest?.(EDITABLE)) return;
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });

    window.addEventListener('beforeunload', (event) => {
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });
});
