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
    category: null, // saring per modul (chip kategori); null = semua
    markingAll: false,
};

// Notifikasi yang sudah pernah tampil, agar bunyi peringatan hanya untuk yang benar-benar baru
const knownNotificationIds = new Set(notifState.items.map(item => item.id));

// Warna per kategori: ubin ikon 3D & garis kiri (gaya di app.css .ams-ntone-*)
const NOTIF_TONES = ['emerald', 'blue', 'amber', 'purple', 'rose', 'gray'];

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

// Waktu lengkap, mis. "Sen, 19 Nov 2026 · 08.11"
function notifFullTime(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (isNaN(d)) return '';
    return d.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) + ' · ' +
        d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}

// Kelompok hari: Hari ini / Kemarin / 7 hari terakhir / Lebih lama
function notifDayGroup(iso) {
    const d = new Date(iso);
    if (!iso || isNaN(d)) return 'Lebih lama';
    const startOf = (x) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
    const days = Math.round((startOf(new Date()) - startOf(d)) / 86400000);
    if (days <= 0) return 'Hari ini';
    if (days === 1) return 'Kemarin';
    if (days < 7) return '7 hari terakhir';
    return 'Lebih lama';
}

function notifInitials(name) {
    return String(name || '').split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
}

function renderNotifItem(item) {
    const tone = NOTIF_TONES.includes(item.tone) ? item.tone : 'gray';
    const importantChip = item.important
        ? '<span class="ams-notif-important"><i class="fa-solid fa-star"></i> Penting</span>'
        : '';
    const status = item.read
        ? '<span class="text-[11px] text-gray-400 font-medium inline-flex items-center gap-1"><i class="fa-solid fa-check-double text-[10px]"></i> Sudah dibaca</span>'
        : '<button type="button" data-read-id="' + escapeHtml(item.id) + '" class="ams-notif-readbtn"><i class="fa-solid fa-check text-[10px]"></i> Tandai dibaca</button>';
    const actor = item.actor
        ? '<span class="ams-notif-actor" title="Oleh ' + escapeHtml(item.actor) + '"><span class="ams-notif-actor-av">' + escapeHtml(notifInitials(item.actor)) + '</span>' + escapeHtml(item.actor) + '</span>'
        : '';
    const full = notifFullTime(item.created_at);

    return '<div class="ams-notif-item ams-ntone-' + tone + (item.read ? ' is-read' : ' is-unread') + (item.important ? ' is-important' : '') + '">' +
        '<div class="ams-notif-icon"><i class="fa-solid ' + escapeHtml(item.icon) + '"></i></div>' +
        '<div class="flex-1 min-w-0">' +
            '<div class="flex items-center gap-1.5 flex-wrap mb-1">' +
                '<span class="ams-notif-label">' + escapeHtml(item.label) + '</span>' +
                importantChip +
                '<span class="ml-auto text-[11px] text-gray-400 whitespace-nowrap" title="' + escapeHtml(full) + '"><i class="fa-regular fa-clock text-[9px] mr-0.5"></i>' + escapeHtml(item.time) + '</span>' +
            '</div>' +
            '<a href="' + escapeHtml(item.open_url) + '" class="block text-[13px] leading-snug hover:text-citilinkDarkGreen transition ' + (item.read ? 'font-semibold text-gray-700' : 'font-bold text-gray-900') + '">' + escapeHtml(item.title) + '</a>' +
            '<p class="ams-notif-message">' + escapeHtml(item.message) + '</p>' +
            '<div class="mt-2 flex items-center flex-wrap gap-x-3 gap-y-1 text-[10px] text-gray-400">' + actor +
                (full ? '<span><i class="fa-regular fa-calendar mr-0.5"></i>' + escapeHtml(full) + '</span>' : '') +
            '</div>' +
            '<div class="mt-2.5 flex items-center justify-between gap-3">' +
                '<a href="' + escapeHtml(item.open_url) + '" class="ams-notif-open">Buka detail <i class="fa-solid fa-arrow-right text-[9px]"></i></a>' +
                status +
            '</div>' +
        '</div>' +
        (item.read ? '' : '<span class="ams-notif-dot" title="Belum dibaca"></span>') +
    '</div>';
}

// Chip kategori: jumlah notifikasi per modul pada tab aktif; klik untuk menyaring
function renderNotifCategories(itemsInTab) {
    const wrap = document.getElementById('notifCats');
    if (!wrap) return;
    const groups = {};
    notifState.items.forEach(item => {
        const key = item.category || 'system';
        groups[key] = groups[key] || { label: item.label, icon: item.icon, tone: item.tone, count: 0 };
    });
    itemsInTab.forEach(item => { groups[item.category || 'system'].count++; });
    const keys = Object.keys(groups).filter(key => groups[key].count > 0 || key === notifState.category);
    if (keys.length <= 1 && !notifState.category) {
        wrap.innerHTML = '';
        wrap.style.display = 'none';
        return;
    }
    wrap.style.display = '';
    wrap.innerHTML = keys.map(key => {
        const g = groups[key];
        const active = notifState.category === key;
        return '<button type="button" data-notif-cat="' + escapeHtml(key) + '" class="ams-notif-cat ams-ntone-' + (NOTIF_TONES.includes(g.tone) ? g.tone : 'gray') + (active ? ' is-active' : '') + '">' +
            '<i class="fa-solid ' + escapeHtml(g.icon) + '"></i> ' + escapeHtml(g.label) + ' <span>' + g.count + '</span></button>';
    }).join('');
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
    // Lonceng bergoyang bila ada yang belum dibaca; progres baca di kepala dropdown
    document.getElementById('notifBtn')?.classList.toggle('has-unread', unread > 0);
    setBadge(document.getElementById('notifHeadCount'), unread);
    const readCount = items.filter(item => item.read).length;
    const bar = document.getElementById('notifReadBar');
    if (bar) bar.style.width = (items.length ? Math.round(readCount / items.length * 100) : 100) + '%';
    const readLabel = document.getElementById('notifReadLabel');
    if (readLabel) readLabel.textContent = items.length ? readCount + '/' + items.length + ' dibaca' : '';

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

    const inTab = items.filter(item => notifMatches(item, filter));
    renderNotifCategories(inTab);
    const visible = inTab.filter(item => !notifState.category || (item.category || 'system') === notifState.category);

    if (visible.length === 0) {
        const [icon, title, desc] = NOTIF_EMPTY[filter];
        list.innerHTML = '<div class="px-6 py-10 text-center">' +
            '<div class="ams-notif-empty"><i class="fa-solid ' + icon + ' text-lg"></i></div>' +
            '<p class="text-sm font-bold text-gray-700">' + title + '</p>' +
            '<p class="text-xs text-gray-400 mt-1">' + desc + '</p></div>';
        return;
    }

    // Dikelompokkan per hari dengan judul kelompok yang menempel saat digulir
    let html = '';
    let current = null;
    visible.forEach(item => {
        const group = notifDayGroup(item.created_at);
        if (group !== current) {
            current = group;
            const count = visible.filter(other => notifDayGroup(other.created_at) === group).length;
            html += '<div class="ams-notif-group"><span>' + group + '</span><span class="ams-notif-group-count">' + count + '</span></div>';
        }
        html += renderNotifItem(item);
    });
    list.innerHTML = html;
}

function filterNotif(type) {
    notifState.filter = type;
    renderNotifications();
}

function filterNotifCategory(key) {
    notifState.category = notifState.category === key ? null : key;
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

    document.getElementById('notifCats')?.addEventListener('click', function (e) {
        const chip = e.target.closest('[data-notif-cat]');
        if (chip) {
            e.preventDefault();
            e.stopPropagation();
            filterNotifCategory(chip.getAttribute('data-notif-cat'));
        }
    });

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
