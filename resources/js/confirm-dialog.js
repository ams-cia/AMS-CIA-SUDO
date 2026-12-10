// Dialog konfirmasi & pemberitahuan di tengah layar (pengganti confirm() / alert() bawaan browser).
// Markup: resources/views/layouts/partials/confirm-dialog.blade.php
//
//   await window.amsConfirm('Hapus SPT ini?')            → true / false
//   await window.amsAlert('Ukuran foto maksimal 2 MB.')  → pemberitahuan (tombol OK saja)
//   <form data-confirm="Hapus SPT ...?">                 → konfirmasi sebelum form dikirim
//   <button|a data-confirm="Muat ulang isi?">           → konfirmasi sebelum tombol / tautan dijalankan
//   Opsi atribut: data-confirm-title, data-confirm-ok (label tombol), data-confirm-tone (danger|warning|primary)

const TONES = {
    primary: {
        accent: 'bg-citilinkDarkGreen', wrap: 'bg-emerald-50 text-citilinkDarkGreen ring-emerald-50/60',
        ok: 'bg-citilinkDarkGreen hover:bg-emerald-800 focus:ring-citilinkGreen', icon: 'fa-circle-question', okIcon: 'fa-check',
        title: 'Konfirmasi', okLabel: 'Ya, Lanjutkan',
    },
    danger: {
        accent: 'bg-red-600', wrap: 'bg-red-50 text-red-600 ring-red-50/60',
        ok: 'bg-red-600 hover:bg-red-700 focus:ring-red-400', icon: 'fa-trash-can', okIcon: 'fa-trash-can',
        title: 'Konfirmasi Hapus', okLabel: 'Ya, Hapus',
    },
    warning: {
        accent: 'bg-amber-500', wrap: 'bg-amber-50 text-amber-600 ring-amber-50/60',
        ok: 'bg-amber-500 hover:bg-amber-600 focus:ring-amber-300', icon: 'fa-triangle-exclamation', okIcon: 'fa-check',
        title: 'Perhatian', okLabel: 'Ya, Lanjutkan',
    },
    info: {
        accent: 'bg-sky-600', wrap: 'bg-sky-50 text-sky-600 ring-sky-50/60',
        ok: 'bg-sky-600 hover:bg-sky-700 focus:ring-sky-300', icon: 'fa-circle-info', okIcon: 'fa-check',
        title: 'Pemberitahuan', okLabel: 'OK',
    },
};
const ALL_TONE_CLASSES = [...new Set(Object.values(TONES).flatMap((t) => `${t.accent} ${t.wrap} ${t.ok}`.split(' ')))];

// Jenis dialog ditebak dari isi pesan bila tidak ditentukan
function guessTone(message) {
    if (/^\s*(hapus|arsipkan|delete)\b/i.test(message)) return 'danger';
    if (/masih ada|tidak dapat|akan diganti|ganti dengan|muat ulang|dinonaktifkan/i.test(message)) return 'warning';

    return 'primary';
}

function defaults(message, tone) {
    const base = TONES[tone];
    if (tone === 'danger' && /^\s*arsipkan/i.test(message)) return { title: 'Konfirmasi Arsip', okLabel: 'Ya, Arsipkan', icon: 'fa-box-archive', okIcon: 'fa-box-archive' };
    if (tone === 'primary' && /setujui|approve/i.test(message)) return { title: 'Konfirmasi Persetujuan', okLabel: 'Ya, Setujui', icon: base.icon, okIcon: 'fa-check-double' };
    if (tone === 'primary' && /ajukan/i.test(message)) return { title: 'Konfirmasi Pengajuan', okLabel: 'Ya, Ajukan', icon: 'fa-paper-plane', okIcon: 'fa-paper-plane' };

    return { title: base.title, okLabel: base.okLabel, icon: base.icon, okIcon: base.okIcon };
}

let queue = Promise.resolve();

function open(message, options = {}, alertOnly = false) {
    const run = () => new Promise((resolve) => {
        const root = document.getElementById('ams-confirm');
        // Tanpa markup dialog (mis. halaman cetak): kembali ke dialog bawaan browser
        if (!root) {
            if (alertOnly) {
                window.alert(message);
                resolve(true);
            } else {
                resolve(window.confirm(message));
            }
            return;
        }

        const text = String(message ?? '');
        const tone = TONES[options.tone] ? options.tone : (alertOnly ? 'info' : guessTone(text));
        const t = TONES[tone];
        const d = defaults(text, tone);
        const $ = (selector) => root.querySelector(selector);

        $('#ams-confirm-title').textContent = options.title || d.title;
        $('#ams-confirm-message').textContent = text;
        [$('[data-confirm-accent]'), $('[data-confirm-icon-wrap]'), $('[data-confirm-ok]')].forEach((el) => el.classList.remove(...ALL_TONE_CLASSES));
        $('[data-confirm-accent]').classList.add(...t.accent.split(' '));
        $('[data-confirm-icon-wrap]').classList.add(...t.wrap.split(' '));
        $('[data-confirm-ok]').classList.add(...t.ok.split(' '));
        $('[data-confirm-icon]').className = `fa-solid ${options.icon || d.icon} text-xl`;
        $('[data-confirm-ok-icon]').className = `fa-solid ${d.okIcon} mr-1.5`;
        $('[data-confirm-ok-label]').textContent = options.okLabel || d.okLabel;
        $('[data-confirm-cancel]').textContent = options.cancelLabel || 'Batal';
        $('[data-confirm-cancel]').classList.toggle('hidden', alertOnly);

        const previousFocus = document.activeElement;
        const backdrop = $('[data-confirm-backdrop]');
        const panel = $('[data-confirm-panel]');
        root.classList.remove('hidden');
        root.classList.add('flex');
        requestAnimationFrame(() => {
            backdrop.classList.replace('opacity-0', 'opacity-100');
            panel.classList.remove('opacity-0', 'scale-95');
            panel.classList.add('opacity-100', 'scale-100');
        });
        // Hapus / tindakan berisiko: fokus awal di Batal; lainnya di tombol utama
        (tone === 'danger' && !alertOnly ? $('[data-confirm-cancel]') : $('[data-confirm-ok]')).focus({ preventScroll: true });

        const close = (result) => {
            root.removeEventListener('click', onClick);
            document.removeEventListener('keydown', onKey, true);
            backdrop.classList.replace('opacity-100', 'opacity-0');
            panel.classList.remove('opacity-100', 'scale-100');
            panel.classList.add('opacity-0', 'scale-95');
            setTimeout(() => {
                root.classList.add('hidden');
                root.classList.remove('flex');
                previousFocus?.focus?.({ preventScroll: true });
                resolve(result);
            }, 140);
        };
        const onClick = (event) => {
            if (event.target.closest('[data-confirm-ok]')) close(true);
            else if (event.target.closest('[data-confirm-cancel]') || event.target.matches('[data-confirm-backdrop]')) close(alertOnly);
        };
        const onKey = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(alertOnly);
            } else if (event.key === 'Tab') {
                // Fokus tetap di dalam dialog
                const buttons = [...root.querySelectorAll('button:not(.hidden)')];
                const index = buttons.indexOf(document.activeElement);
                event.preventDefault();
                buttons[(index + (event.shiftKey ? -1 : 1) + buttons.length) % buttons.length]?.focus();
            }
        };
        root.addEventListener('click', onClick);
        document.addEventListener('keydown', onKey, true);
    });

    // Dialog berikutnya menunggu dialog yang sedang terbuka
    const result = queue.then(run);
    queue = result.catch(() => {});

    return result;
}

window.amsConfirm = (message, options = {}) => open(message, options, false);
window.amsAlert = (message, options = {}) => open(message, options, true);

const optionsFrom = (el) => ({
    title: el.dataset.confirmTitle,
    okLabel: el.dataset.confirmOk,
    tone: el.dataset.confirmTone,
});

// <form data-confirm="..."> — dicegat di fase capture, sebelum handler submit lain (mis. loading unggah)
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    const message = form.dataset.confirm;
    if (!message) return;
    if (form.dataset.amsConfirmed) {
        delete form.dataset.amsConfirmed;
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    window.amsConfirm(message, optionsFrom(form)).then((ok) => {
        if (!ok) return;
        form.dataset.amsConfirmed = '1';
        submitter && submitter.form === form ? form.requestSubmit(submitter) : form.requestSubmit();
    });
}, true);

// <button data-confirm> / <a data-confirm>
document.addEventListener('click', (event) => {
    const el = event.target.closest?.('a[data-confirm], button[data-confirm], input[type="submit"][data-confirm]');
    if (!el || !el.dataset.confirm || el.disabled) return;
    if (el.dataset.amsConfirmed) {
        delete el.dataset.amsConfirmed;
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    window.amsConfirm(el.dataset.confirm, optionsFrom(el)).then((ok) => {
        if (!ok) return;
        if (el.tagName === 'A') {
            if (el.target === '_blank') window.open(el.href, '_blank', 'noopener');
            else window.location.href = el.href;
            return;
        }
        // Tombol submit: form tidak ditanya lagi (sudah dikonfirmasi lewat tombol)
        if (el.form?.dataset.confirm) el.form.dataset.amsConfirmed = '1';
        el.dataset.amsConfirmed = '1';
        el.click();
    });
}, true);
