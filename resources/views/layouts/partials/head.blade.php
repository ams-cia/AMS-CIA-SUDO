{{-- Isi <head> layouts.app: font, ikon, Chart.js, tema (sebelum halaman digambar), aset Vite & gaya header. --}}
<!-- Fonts -->
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>

{{-- Sidebar menyusut / terbuka (diingat per browser) diterapkan sebelum halaman digambar agar tidak berkedip.
     Layar sempit (< 1024px) otomatis menyusut kecuali pernah dibuka manual. --}}
<script>
    (function () {
        var saved = null;
        try { saved = window.localStorage.getItem('ams-sidebar'); } catch (e) {}
        var collapsed = saved ? saved === 'collapsed' : window.matchMedia('(max-width: 1023px)').matches;
        if (collapsed) document.documentElement.classList.add('sidebar-collapsed');
    })();
</script>

{{-- Tema (Terang / Gelap / Sistem) diterapkan sebelum halaman digambar agar tidak berkedip.
     Pilihan "Sistem" mengikuti pengaturan gelap/terang perangkat dan ikut berubah saat perangkat berubah. --}}
<script>
    (function () {
        var root = document.documentElement;
        var media = window.matchMedia('(prefers-color-scheme: dark)');

        window.amsTheme = {
            preference: root.dataset.theme || 'light',

            isDark: function (preference) {
                return preference === 'dark' || (preference === 'system' && media.matches);
            },

            apply: function (preference) {
                this.preference = preference;
                root.dataset.theme = preference;
                var dark = this.isDark(preference);
                root.classList.toggle('dark', dark);

                // Teks & garis grafik mengikuti tema
                if (window.Chart) {
                    Chart.defaults.color = dark ? '#cbd5e1' : '#666666';
                    Chart.defaults.borderColor = dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(0, 0, 0, 0.1)';
                    Object.values(Chart.instances || {}).forEach(function (chart) { chart.update(); });
                }

                return dark;
            },
        };

        window.amsTheme.apply(window.amsTheme.preference);
        media.addEventListener('change', function () {
            if (window.amsTheme.preference === 'system') window.amsTheme.apply('system');
        });
    })();
</script>

<!-- Scripts -->
@vite(['resources/css/app.css', 'resources/js/app.js'])

<style>
    body {
        font-family: 'Inter', sans-serif;
    }

    ::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }

    ::-webkit-scrollbar-track {
        background: #f1f1f1;
    }

    ::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 10px;
    }

    ::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }

    html.dark ::-webkit-scrollbar-track {
        background: #1e293b;
    }

    html.dark ::-webkit-scrollbar-thumb {
        background: #475569;
    }

    /* Dropdown animations */
    .header-dropdown {
        opacity: 0;
        transform: translateY(-8px) scale(0.97);
        pointer-events: none;
        transition: opacity 0.2s ease, transform 0.2s ease;
        background-color: #ffffff !important;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15), 0 10px 10px -5px rgba(0, 0, 0, 0.08);
    }

    .header-dropdown.active {
        opacity: 1 !important;
        transform: translateY(0) scale(1);
        pointer-events: auto;
    }

    /* Overlay for closing dropdowns */
    .dropdown-overlay {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 20;
    }

    .dropdown-overlay.active {
        display: block;
    }

    /* Search highlight animation */
    .search-input-header:focus {
        box-shadow: 0 0 0 3px rgba(0, 167, 90, 0.15);
    }

    /* Notification item hover */
    .notif-item {
        transition: background-color 0.15s ease;
    }

    .notif-item:hover {
        background-color: #f0fdf4;
    }

    /* User menu item hover */
    .user-menu-item {
        transition: all 0.15s ease;
    }

    .user-menu-item:hover {
        background-color: #f0fdf4;
        color: #166534;
    }
</style>
