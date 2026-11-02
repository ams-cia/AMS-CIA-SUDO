{{-- Skrip Pengaturan System & Tampilan (tersimpan per akun). --}}
// ==================== PENGATURAN SYSTEM & TAMPILAN (tersimpan per akun) ====================
const SETTINGS = {
    url: @json(route('profile.preferences')),
    saved: @json($userPreferences),
    draftTheme: @json($userPreferences['theme']),
};

const THEME_BUTTON_CLASSES = {
    idle: 'theme-btn p-2.5 border border-gray-200 bg-gray-50 rounded-xl text-center text-xs font-bold text-gray-600 hover:bg-gray-100',
    active: 'theme-btn p-2.5 border-2 border-citilinkGreen bg-emerald-50 rounded-xl text-center text-xs font-bold text-citilinkDarkGreen shadow-2xs',
};

function highlightThemeButton(theme) {
    document.querySelectorAll('.theme-btn').forEach(button => {
        const active = button.dataset.themeOption === theme;
        button.className = active ? THEME_BUTTON_CLASSES.active : THEME_BUTTON_CLASSES.idle;
        button.setAttribute('aria-checked', active ? 'true' : 'false');
    });
}

// Isi jendela pengaturan dari nilai yang tersimpan setiap kali dibuka
function loadSettingsForm() {
    SETTINGS.draftTheme = SETTINGS.saved.theme;
    highlightThemeButton(SETTINGS.saved.theme);
    document.getElementById('settingsEmailNotifications').checked = !!SETTINGS.saved.email_notifications;
    document.getElementById('settingsNotificationSound').checked = !!SETTINGS.saved.notification_sound;
    document.getElementById('settingsMessage').classList.add('hidden');
}

// Memilih tema langsung terlihat sebagai pratinjau; baru tersimpan setelah menekan Simpan
function setAppTheme(theme) {
    SETTINGS.draftTheme = theme;
    highlightThemeButton(theme);
    window.amsTheme.apply(theme);
}

function setSettingsMessage(message, success) {
    const element = document.getElementById('settingsMessage');
    element.className = 'text-xs font-bold p-2.5 rounded-xl border ' + (success
        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
        : 'bg-red-50 text-red-700 border-red-200');
    element.textContent = message;
}

async function saveSettings() {
    const button = document.getElementById('settingsSaveBtn');
    const payload = {
        theme: SETTINGS.draftTheme,
        email_notifications: document.getElementById('settingsEmailNotifications').checked,
        notification_sound: document.getElementById('settingsNotificationSound').checked,
    };

    button.disabled = true;

    try {
        const response = await fetch(SETTINGS.url, {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const errors = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Terjadi kesalahan.');
            throw new Error(errors);
        }

        SETTINGS.saved = data.preferences;
        window.amsTheme.apply(SETTINGS.saved.theme);
        setSettingsMessage(data.message, true);
        setTimeout(() => closeHeaderModal('settingsModal'), 700);
    } catch (error) {
        setSettingsMessage('Pengaturan gagal disimpan. ' + error.message, false);
    } finally {
        button.disabled = false;
    }
}
