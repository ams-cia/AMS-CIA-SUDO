{{-- Fungsi bantu bersama untuk skrip header (di-include di dalam satu tag <script> pada layouts.app). --}}
// Escape teks dari server sebelum disisipkan ke innerHTML
function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]').content;
}
