{{-- Skrip notifikasi header: bunyi peringatan, daftar, filter, tandai dibaca, dan polling berkala. --}}
// Bunyi peringatan dua nada (tanpa file audio). Browser hanya mengizinkan suara setelah user
// berinteraksi dengan halaman, sehingga kegagalan diabaikan.
function playNotificationSound() {
    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;

        const context = window._amsAudioContext || (window._amsAudioContext = new AudioContextClass());
        if (context.state === 'suspended') context.resume();

        [880, 1175].forEach((frequency, index) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            const start = context.currentTime + index * 0.18;

            oscillator.type = 'sine';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.25, start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.16);
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.18);
        });
    } catch (exception) {
        // Suara tidak tersedia: notifikasi tetap tampil seperti biasa
    }
}

// ==================== NOTIFIKASI (data dari tabel notifications) ====================
const NOTIF_CONFIG = {
    feedUrl: @json(route('notifications.feed')),
    readAllUrl: @json(route('notifications.read-all')),
    pollInterval: 60000,
};

const notifState = {
    items: @json($headerNotifications['items'] ?? []),
    unread: {{ (int) ($headerNotifications['unread_count'] ?? 0) }},
    filter: 'all',
    markingAll: false,
};

// Notifikasi yang sudah pernah tampil, agar bunyi peringatan hanya untuk yang benar-benar baru
const knownNotificationIds = new Set(notifState.items.map(item => item.id));

// Kelas warna ditulis lengkap agar ikut ter-compile oleh Tailwind
const NOTIF_TONES = {
    emerald: 'bg-emerald-100 text-emerald-700',
    blue: 'bg-blue-100 text-blue-700',
    amber: 'bg-amber-100 text-amber-700',
    purple: 'bg-purple-100 text-purple-700',
    rose: 'bg-rose-100 text-rose-700',
    gray: 'bg-gray-100 text-gray-600',
};

const NOTIF_EMPTY = {
    all: ['fa-bell-slash', 'Belum ada notifikasi', 'Notifikasi aktivitas SPT, temuan, tindak lanjut, dan LHP akan muncul di sini.'],
    unread: ['fa-circle-check', 'Semua sudah dibaca', 'Tidak ada notifikasi yang belum dibaca.'],
    read: ['fa-envelope', 'Belum ada yang dibaca', 'Notifikasi yang sudah dibaca akan tampil di sini.'],
    important: ['fa-star', 'Tidak ada notifikasi penting', 'Notifikasi prioritas tinggi akan tampil di sini.'],
};

function notifMatches(item, filter) {
    if (filter === 'unread') return !item.read;
    if (filter === 'read') return item.read;
    if (filter === 'important') return item.important;
    return true;
}

function renderNotifItem(item) {
    const tone = NOTIF_TONES[item.tone] || NOTIF_TONES.gray;
    const importantChip = item.important
        ? '<span class="text-[10px] font-bold text-red-700 bg-red-50 border border-red-200 px-1.5 py-0.5 rounded-md"><i class="fa-solid fa-star text-[8px] mr-0.5"></i>Penting</span>'
        : '';
    const status = item.read
        ? '<span class="text-[11px] text-gray-400 font-medium inline-flex items-center gap-1"><i class="fa-solid fa-check-double text-[10px]"></i> Sudah dibaca</span>'
        : '<button type="button" data-read-id="' + escapeHtml(item.id) + '" class="text-[11px] font-bold text-emerald-700 hover:text-citilinkDarkGreen bg-emerald-50 hover:bg-emerald-100 px-2.5 py-1 rounded-md transition inline-flex items-center gap-1"><i class="fa-solid fa-check text-[10px]"></i> Tandai dibaca</button>';
    const actor = item.actor ? '<span class="text-gray-400"> · oleh ' + escapeHtml(item.actor) + '</span>' : '';

    return '<div class="relative flex items-start gap-3 px-5 py-4 transition ' + (item.read ? 'bg-white hover:bg-gray-50' : 'bg-emerald-50/50 hover:bg-emerald-50') + '">' +
        (item.read ? '' : '<span class="absolute left-0 top-0 bottom-0 w-1 bg-citilinkGreen"></span>') +
        '<div class="w-10 h-10 rounded-xl ' + tone + ' flex items-center justify-center shrink-0"><i class="fa-solid ' + escapeHtml(item.icon) + ' text-sm"></i></div>' +
        '<div class="flex-1 min-w-0">' +
            '<div class="flex items-center gap-1.5 flex-wrap mb-1">' +
                '<span class="text-[10px] font-extrabold uppercase tracking-wide text-gray-600 bg-gray-100 px-1.5 py-0.5 rounded-md">' + escapeHtml(item.label) + '</span>' +
                importantChip +
                '<span class="ml-auto text-[11px] text-gray-400 whitespace-nowrap">' + escapeHtml(item.time) + '</span>' +
            '</div>' +
            '<a href="' + escapeHtml(item.open_url) + '" class="block text-[13px] leading-snug hover:text-citilinkDarkGreen transition ' + (item.read ? 'font-semibold text-gray-700' : 'font-bold text-gray-900') + '">' + escapeHtml(item.title) + '</a>' +
            '<p class="text-xs text-gray-600 mt-1 leading-relaxed break-words">' + escapeHtml(item.message) + actor + '</p>' +
            '<div class="mt-2.5 flex items-center justify-between gap-3">' +
                '<a href="' + escapeHtml(item.open_url) + '" class="text-[11px] font-bold text-citilinkDarkGreen hover:underline inline-flex items-center gap-1">Buka detail <i class="fa-solid fa-arrow-right text-[9px]"></i></a>' +
                status +
            '</div>' +
        '</div>' +
        (item.read ? '' : '<span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0 mt-1.5" title="Belum dibaca"></span>') +
    '</div>';
}

function setBadge(el, count) {
    if (!el) return;
    el.textContent = count > 99 ? '99+' : String(count);
    el.style.display = count > 0 ? '' : 'none';
}

function renderNotifications() {
    const { items, unread, filter } = notifState;

    setBadge(document.getElementById('notifBadge'), unread);
    setBadge(document.getElementById('sidebarNotifBadge'), unread);

    const subtitle = document.getElementById('notifSubtitle');
    if (subtitle) {
        subtitle.textContent = unread > 0 ? unread + ' notifikasi belum dibaca' : 'Semua notifikasi sudah dibaca';
    }

    const markAllBtn = document.getElementById('markAllReadBtn');
    if (markAllBtn) markAllBtn.disabled = unread === 0 || notifState.markingAll;

    document.querySelectorAll('#notifTabs [data-count]').forEach(el => {
        const key = el.getAttribute('data-count');
        el.textContent = '(' + items.filter(item => notifMatches(item, key)).length + ')';
    });

    document.querySelectorAll('#notifTabs .notif-tab').forEach(btn => {
        const active = btn.getAttribute('data-filter') === filter;
        btn.className = 'notif-tab flex-1 py-2 rounded-lg text-center transition ' +
            (active ? 'bg-white text-citilinkDarkGreen font-bold shadow-sm' : 'text-gray-500 hover:text-gray-800 hover:bg-white/60');
    });

    const list = document.getElementById('notifList');
    if (!list) return;

    const visible = items.filter(item => notifMatches(item, filter));

    if (visible.length === 0) {
        const [icon, title, desc] = NOTIF_EMPTY[filter];
        list.innerHTML = '<div class="px-6 py-10 text-center">' +
            '<div class="w-12 h-12 mx-auto mb-3 rounded-2xl bg-gray-100 text-gray-400 flex items-center justify-center"><i class="fa-solid ' + icon + ' text-lg"></i></div>' +
            '<p class="text-sm font-bold text-gray-700">' + title + '</p>' +
            '<p class="text-xs text-gray-400 mt-1">' + desc + '</p></div>';
        return;
    }

    list.innerHTML = visible.map(renderNotifItem).join('');
}

function filterNotif(type) {
    notifState.filter = type;
    renderNotifications();
}

async function refreshNotifications() {
    try {
        const res = await fetch(NOTIF_CONFIG.feedUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) return;

        const data = await res.json();
        const items = data.items || [];

        // Notifikasi penting yang baru masuk sejak pemeriksaan terakhir → bunyi peringatan (bila diaktifkan)
        const hasNewImportant = items.some(item => item.important && !item.read && !knownNotificationIds.has(item.id));
        items.forEach(item => knownNotificationIds.add(item.id));
        if (hasNewImportant && SETTINGS.saved.notification_sound) playNotificationSound();

        notifState.items = items;
        notifState.unread = data.unread_count || 0;
        renderNotifications();
    } catch (e) {
        // Jaringan bermasalah: tetap tampilkan data terakhir
    }
}

async function markNotificationRead(id) {
    const item = notifState.items.find(n => n.id === id);
    if (!item || item.read) return;

    // Update tampilan dulu (optimistic), lalu sinkron dengan server
    item.read = true;
    notifState.unread = Math.max(0, notifState.unread - 1);
    renderNotifications();

    try {
        const res = await fetch(item.read_url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() },
        });
        if (!res.ok) throw new Error(res.status);

        const data = await res.json();
        notifState.unread = data.unread_count ?? notifState.unread;
        renderNotifications();
    } catch (e) {
        refreshNotifications();
    }
}

async function markAllNotificationsRead() {
    if (notifState.unread === 0 || notifState.markingAll) return;

    notifState.markingAll = true;
    renderNotifications();

    try {
        const res = await fetch(NOTIF_CONFIG.readAllUrl, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() },
        });
        if (!res.ok) throw new Error(res.status);

        notifState.items.forEach(item => { item.read = true; });
        notifState.unread = 0;
    } catch (e) {
        refreshNotifications();
    } finally {
        notifState.markingAll = false;
        renderNotifications();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    renderNotifications();

    document.getElementById('notifList')?.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-read-id]');
        if (btn) {
            e.preventDefault();
            markNotificationRead(btn.getAttribute('data-read-id'));
        }
    });

    // Perbarui berkala & saat tab kembali aktif
    setInterval(() => { if (!document.hidden) refreshNotifications(); }, NOTIF_CONFIG.pollInterval);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshNotifications(); });
});
