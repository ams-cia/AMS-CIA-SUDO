{{--
    Dialog konfirmasi & pemberitahuan di tengah layar — pengganti confirm() / alert() bawaan browser.
    Dikendalikan resources/js/confirm-dialog.js: window.amsConfirm(pesan, opsi), window.amsAlert(pesan, opsi),
    dan atribut data-confirm="Pesan" pada <form>, <button>, atau <a>.
--}}
<div id="ams-confirm" class="hidden fixed inset-0 z-[9998] items-center justify-center p-4" role="alertdialog" aria-modal="true"
     aria-labelledby="ams-confirm-title" aria-describedby="ams-confirm-message">
    <div data-confirm-backdrop class="absolute inset-0 bg-gray-900/50 backdrop-blur-sm transition-opacity duration-150 opacity-0"></div>

    <div data-confirm-panel class="relative w-full max-w-md rounded-2xl bg-white shadow-2xl border border-gray-100 overflow-hidden transition duration-150 ease-out opacity-0 scale-95">
        {{-- Garis warna di atas mengikuti jenis dialog --}}
        <div data-confirm-accent class="h-1.5 bg-citilinkDarkGreen"></div>

        <div class="px-6 pt-6 pb-5 flex gap-4">
            <span data-confirm-icon-wrap class="shrink-0 w-12 h-12 rounded-full flex items-center justify-center bg-emerald-50 text-citilinkDarkGreen ring-8 ring-emerald-50/60">
                <i data-confirm-icon class="fa-solid fa-circle-question text-xl"></i>
            </span>
            <div class="min-w-0 flex-1 pt-0.5">
                <h3 id="ams-confirm-title" class="text-base font-extrabold text-gray-900">Konfirmasi</h3>
                <p id="ams-confirm-message" class="mt-1.5 text-sm leading-relaxed text-gray-600 whitespace-pre-line break-words"></p>
            </div>
        </div>

        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" data-confirm-cancel
                class="px-4 py-2.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-100 text-gray-700 text-sm font-bold transition focus:outline-none focus:ring-2 focus:ring-gray-300">
                Batal
            </button>
            <button type="button" data-confirm-ok
                class="px-5 py-2.5 rounded-xl text-white text-sm font-bold shadow-sm transition focus:outline-none focus:ring-2 focus:ring-offset-2 bg-citilinkDarkGreen hover:bg-emerald-800 focus:ring-citilinkGreen">
                <i data-confirm-ok-icon class="fa-solid fa-check mr-1.5"></i><span data-confirm-ok-label>Ya, Lanjutkan</span>
            </button>
        </div>
    </div>

    {{-- Kelas varian (dipakai skrip; ditulis di sini agar ikut dibangun Tailwind) --}}
    <template data-confirm-tones>
        <span class="bg-red-600 hover:bg-red-700 focus:ring-red-400 bg-red-50 text-red-600 ring-red-50/60 bg-amber-500 hover:bg-amber-600 focus:ring-amber-300 bg-amber-50 text-amber-600 ring-amber-50/60 bg-sky-600 hover:bg-sky-700 focus:ring-sky-300 bg-sky-50 text-sky-600 ring-sky-50/60 opacity-100 scale-100 flex"></span>
    </template>
</div>
