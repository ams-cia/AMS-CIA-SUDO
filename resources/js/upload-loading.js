// Loading state saat mengunggah file — berlaku otomatis untuk SEMUA form AMS yang mengirim file
// (SPT, Audit Program, KKP, DTS, LHP, Audit Bank, Documents, Import Risk, profil, dst.).
// Form tetap dikirim secara normal oleh browser; skrip ini hanya menampilkan overlay & status tombol.

const MB = 1024 * 1024;

const formatSize = (bytes) => (bytes >= MB
    ? `${(bytes / MB).toFixed(1).replace('.', ',')} MB`
    : `${Math.max(1, Math.round(bytes / 1024))} KB`);

// File yang benar-benar ikut terkirim (input bernama & aktif). Input "picker" tanpa name tidak dihitung.
function selectedFiles(form) {
    return Array.from(form.elements)
        .filter((el) => el instanceof HTMLInputElement && el.type === 'file' && el.name && !el.disabled)
        .flatMap((el) => Array.from(el.files || []));
}

let timer = null;
const busyButtons = new Set();

// Tombol yang isinya dikendalikan Alpine (:class, x-text, dst.) tidak diubah agar binding-nya tidak rusak
const alpineBound = (button) => [button, ...button.querySelectorAll('*')]
    .some((el) => Array.from(el.attributes).some((attr) => /^(x-|:|@)/.test(attr.name)));

function setButtonLoading(button) {
    if (!button || button.dataset.amsLabel !== undefined || alpineBound(button)) return;
    button.dataset.amsLabel = button.innerHTML;
    button.setAttribute('aria-busy', 'true');
    button.classList.add('pointer-events-none', 'opacity-75');
    // Tombol tidak di-disable agar name/value tombol (mis. aksi simpan/ajukan) tetap ikut terkirim
    button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mengunggah…';
    busyButtons.add(button);
}

function show(files) {
    const overlay = document.getElementById('ams-upload-overlay');
    if (!overlay) return;

    const total = files.reduce((sum, file) => sum + (file.size || 0), 0);
    overlay.querySelector('[data-upload-summary]').textContent = `${files.length} file · ${formatSize(total)}`;

    const list = overlay.querySelector('[data-upload-files]');
    list.replaceChildren(...files.slice(0, 5).map((file) => {
        const item = document.createElement('li');
        item.className = 'flex items-center gap-2 min-w-0';
        const icon = document.createElement('i');
        icon.className = 'fa-regular fa-file text-gray-400 shrink-0';
        const name = document.createElement('span');
        name.className = 'truncate';
        name.textContent = file.name;
        const size = document.createElement('span');
        size.className = 'ml-auto shrink-0 text-gray-400';
        size.textContent = formatSize(file.size || 0);
        item.append(icon, name, size);
        return item;
    }));
    if (files.length > 5) {
        const more = document.createElement('li');
        more.className = 'text-gray-400';
        more.textContent = `dan ${files.length - 5} file lainnya`;
        list.append(more);
    }
    list.classList.toggle('hidden', files.length === 0);

    const elapsed = overlay.querySelector('[data-upload-elapsed]');
    const started = Date.now();
    elapsed.textContent = '0:00';
    clearInterval(timer);
    timer = setInterval(() => {
        const seconds = Math.floor((Date.now() - started) / 1000);
        elapsed.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
    }, 1000);

    overlay.classList.remove('hidden');
    overlay.classList.add('flex');
    overlay.focus({ preventScroll: true });
}

function hide() {
    clearInterval(timer);
    const overlay = document.getElementById('ams-upload-overlay');
    overlay?.classList.add('hidden');
    overlay?.classList.remove('flex');

    busyButtons.forEach((button) => {
        button.innerHTML = button.dataset.amsLabel;
        delete button.dataset.amsLabel;
        button.removeAttribute('aria-busy');
        button.classList.remove('pointer-events-none', 'opacity-75');
    });
    busyButtons.clear();
    document.querySelectorAll('form[data-ams-uploading]').forEach((form) => delete form.dataset.amsUploading);
}

// Dipasang di window (fase bubble) agar berjalan SETELAH handler submit milik halaman:
// bila halaman membatalkan submit (validasi, konfirmasi), overlay tidak muncul.
window.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

    // Cegah kirim ganda selama unggahan berjalan
    if (form.dataset.amsUploading) {
        event.preventDefault();
        return;
    }

    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    const files = selectedFiles(form);
    if (!files.length) return;

    form.dataset.amsUploading = '1';
    setButtonLoading(event.submitter || form.querySelector('button[type="submit"], button:not([type])'));
    show(files);
});

// Kembali ke halaman lewat tombol Back (bfcache): bersihkan overlay yang tersisa
window.addEventListener('pageshow', (event) => {
    if (event.persisted) hide();
});

// Untuk unggahan via JavaScript (fetch) bila diperlukan
window.amsUploadLoading = { show, hide };
