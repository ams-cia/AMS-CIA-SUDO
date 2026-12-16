// Efek interaktif Dashboard (resources/views/dashboard.blade.php, .ams-dashboard). CSS: blok "DASHBOARD BENTO · EFEK" di app.css.
// - Senter: cahaya lembut di latar mengikuti kursor (--mx/--my) + blob latar bergeser sedikit (parallax, --px/--py).
// - Kartu: sorotan & garis tepi bercahaya mengikuti kursor (--cx/--cy), miring 3D halus (--rx/--ry),
//   dan bergetar singkat saat kursor masuk ke kartu (kelas .is-wiggle, paling sering sekali per 1,2 detik).
// Hanya untuk perangkat ber-mouse; dimatikan bila pengguna memilih gerakan dikurangi.

const TILT = 2.5; // derajat maksimum
const WIGGLE_GAP = 1200;

function initDashboardFx(root) {
    const cards = Array.from(root.querySelectorAll('.dash-card'));

    // Animasi muncul hanya sekali: setelah selesai, kartu boleh memakai animasi getar tanpa mengulang animasi muncul
    cards.forEach((card) => {
        const ready = () => card.classList.add('is-ready');
        card.addEventListener('animationend', (event) => { if (event.animationName === 'dash-rise') ready(); }, { once: true });
        setTimeout(ready, 1600);
    });

    const fine = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!fine || calm) return;

    root.classList.add('has-fx');
    let frame = 0;
    let last = null;

    const paint = () => {
        frame = 0;
        if (!last) return;
        const box = root.getBoundingClientRect();
        const x = last.clientX - box.left;
        const y = last.clientY - box.top;
        root.style.setProperty('--mx', `${x}px`);
        root.style.setProperty('--my', `${y}px`);
        root.style.setProperty('--px', ((x / box.width) * 2 - 1).toFixed(3));
        root.style.setProperty('--py', ((y / box.height) * 2 - 1).toFixed(3));

        const card = last.target instanceof Element ? last.target.closest('.dash-card') : null;
        if (card && root.contains(card)) {
            const rect = card.getBoundingClientRect();
            const cx = last.clientX - rect.left;
            const cy = last.clientY - rect.top;
            card.style.setProperty('--cx', `${cx}px`);
            card.style.setProperty('--cy', `${cy}px`);
            card.style.setProperty('--ry', `${((cx / rect.width) - 0.5) * TILT * 2}deg`);
            card.style.setProperty('--rx', `${(0.5 - (cy / rect.height)) * TILT * 2}deg`);
        }
    };

    root.addEventListener('pointermove', (event) => {
        last = event;
        if (!frame) frame = requestAnimationFrame(paint);
    });
    root.addEventListener('pointerenter', () => root.classList.add('is-lit'));
    root.addEventListener('pointerleave', () => root.classList.remove('is-lit'));

    cards.forEach((card) => {
        let lastWiggle = 0;
        card.addEventListener('pointerenter', () => {
            card.classList.add('is-hover');
            const now = performance.now();
            if (now - lastWiggle < WIGGLE_GAP || !card.classList.contains('is-ready')) return;
            lastWiggle = now;
            card.classList.remove('is-wiggle');
            void card.offsetWidth; // mulai ulang animasi getar
            card.classList.add('is-wiggle');
        });
        card.addEventListener('pointerleave', () => {
            card.classList.remove('is-hover');
            card.style.setProperty('--rx', '0deg');
            card.style.setProperty('--ry', '0deg');
        });
        card.addEventListener('animationend', (event) => {
            if (event.animationName === 'dash-wiggle') card.classList.remove('is-wiggle');
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.ams-dashboard').forEach(initDashboardFx);
});
