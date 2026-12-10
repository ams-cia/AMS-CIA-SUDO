// Sidebar dapat disusutkan menjadi strip ikon agar isi halaman lebih lebar.
// Status disimpan per browser (localStorage 'ams-sidebar'); class html.sidebar-collapsed diterapkan lebih awal
// oleh skrip di layouts/partials/head.blade.php agar tidak berkedip. Tombol: [data-sidebar-toggle] · pintasan Ctrl+B.
const root = document.documentElement;

function setCollapsed(collapsed) {
    root.classList.toggle('sidebar-collapsed', collapsed);
    try {
        window.localStorage.setItem('ams-sidebar', collapsed ? 'collapsed' : 'expanded');
    } catch (e) {
        // penyimpanan tidak tersedia (mode privat): status hanya berlaku di halaman ini
    }
    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => button.setAttribute('aria-expanded', String(!collapsed)));
    // Grafik & tata letak yang bergantung pada lebar ikut menyesuaikan setelah transisi
    window.setTimeout(() => window.dispatchEvent(new Event('resize')), 280);
}

window.amsToggleSidebar = () => setCollapsed(!root.classList.contains('sidebar-collapsed'));

document.addEventListener('click', (event) => {
    if (event.target.closest?.('[data-sidebar-toggle]')) {
        event.preventDefault();
        window.amsToggleSidebar();
    }
});

document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 'b') {
        // Jangan ganggu Ctrl+B (tebal) di editor teks / kolom isian
        const target = event.target;
        if (target?.isContentEditable || target?.closest?.('input, textarea, select, .tox') || document.querySelector('[data-doc-editor]')) return;
        event.preventDefault();
        window.amsToggleSidebar();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const collapsed = root.classList.contains('sidebar-collapsed');
    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => button.setAttribute('aria-expanded', String(!collapsed)));
});
