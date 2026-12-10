{{-- Loading state unggah file: ditampilkan oleh resources/js/upload-loading.js setiap kali form yang berisi file dikirim --}}
<div id="ams-upload-overlay" class="hidden fixed inset-0 z-[9999] items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4"
     role="alertdialog" aria-modal="true" aria-labelledby="ams-upload-title" aria-describedby="ams-upload-summary" tabindex="-1">
    <div class="w-full max-w-sm rounded-2xl bg-white shadow-2xl border border-gray-100 p-6 text-center">
        <div class="relative mx-auto h-14 w-14">
            <div class="absolute inset-0 rounded-full border-4 border-gray-200"></div>
            <div class="absolute inset-0 rounded-full border-4 border-transparent border-t-citilinkDarkGreen border-r-citilinkGreen animate-spin"></div>
            <i class="fa-solid fa-cloud-arrow-up absolute inset-0 flex items-center justify-center text-lg text-citilinkDarkGreen"></i>
        </div>

        <h3 id="ams-upload-title" class="mt-4 text-base font-extrabold text-gray-900">Mengunggah file…</h3>
        <p id="ams-upload-summary" data-upload-summary class="mt-1 text-sm font-semibold text-gray-600"></p>

        <ul data-upload-files class="mt-3 max-h-32 overflow-y-auto rounded-lg bg-gray-50 px-3 py-2 text-left text-xs text-gray-600 space-y-1"></ul>

        <div class="mt-4 h-1.5 rounded-full bg-gray-100 overflow-hidden" aria-hidden="true">
            <div class="ams-upload-bar h-full w-2/5 rounded-full bg-gradient-to-r from-citilinkGreen to-citilinkDarkGreen"></div>
        </div>
        <p class="mt-2 text-[11px] font-semibold text-gray-500">Waktu berjalan <span data-upload-elapsed>0:00</span></p>

        <p class="mt-3 text-[11px] leading-relaxed text-gray-500">
            Mohon tunggu. Jangan menutup, memuat ulang, atau meninggalkan halaman ini sampai proses selesai.
        </p>
    </div>
</div>
