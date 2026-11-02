{{-- Modal Bantuan & Dukungan. --}}
<!-- 3. HELP & SUPPORT MODAL -->
<div id="helpModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-xl overflow-hidden">
        <div class="px-6 py-4 bg-gradient-to-r from-purple-700 to-indigo-900 text-white flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center text-white backdrop-blur-xs">
                    <i class="fa-solid fa-circle-question text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black tracking-wide">Pusat Bantuan & Panduan Audit</h3>
                    <p class="text-[11px] text-purple-100/80">Dokumentasi, FAQ, dan Helpdesk Citilink Internal Audit</p>
                </div>
            </div>
            <button onclick="closeHeaderModal('helpModal')" class="text-white/70 hover:text-white transition w-8 h-8 rounded-lg hover:bg-white/10 flex items-center justify-center">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
            <!-- Manual Download Banner -->
            <div class="p-4 bg-gradient-to-r from-purple-50 to-indigo-50 rounded-xl border border-purple-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-purple-600 text-white flex items-center justify-center text-lg shadow-sm">
                        <i class="fa-solid fa-book-bookmark"></i>
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-gray-900">Internal Audit Manual (IAM) 2023</h4>
                        <p class="text-[11px] text-gray-500">Pedoman standar pelaksanaan audit Citilink Indonesia</p>
                    </div>
                </div>
                <button onclick="alert('Mengunduh dokumen Internal Audit Manual (IAM) 2023.pdf...')" class="px-3.5 py-1.5 bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs rounded-lg shadow-xs transition flex items-center gap-1.5 shrink-0">
                    <i class="fa-solid fa-download"></i> Unduh SOP
                </button>
            </div>

            <!-- FAQ Section -->
            <div class="space-y-2">
                <h4 class="text-xs font-extrabold text-gray-800 uppercase tracking-wider">Pertanyaan Sering Diajukan (FAQ)</h4>
                
                <details class="group bg-gray-50 rounded-xl border border-gray-200/70 p-3 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between text-xs font-bold text-gray-800">
                        <span>Bagaimana alur pembuatan Surat Perintah Tugas (SPT)?</span>
                        <i class="fa-solid fa-chevron-down text-gray-400 text-[10px] group-open:rotate-180 transition-transform"></i>
                    </summary>
                    <p class="text-[11px] text-gray-600 mt-2 leading-relaxed border-t border-gray-200/50 pt-2">
                        Buka menu Surat Perintah Tugas (SPT) &rarr; klik tombol "Add Draft Annual Audit" &rarr; pilih Annual Audit terkait, tentukan Lead Auditor dan Anggota Tim, lalu klik Simpan.
                    </p>
                </details>

                <details class="group bg-gray-50 rounded-xl border border-gray-200/70 p-3 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between text-xs font-bold text-gray-800">
                        <span>Bagaimana mengisi Kertas Kerja Pemeriksaan (KKP)?</span>
                        <i class="fa-solid fa-chevron-down text-gray-400 text-[10px] group-open:rotate-180 transition-transform"></i>
                    </summary>
                    <p class="text-[11px] text-gray-600 mt-2 leading-relaxed border-t border-gray-200/50 pt-2">
                        Buka modul Kertas Kerja Pemeriksaan, pilih penugasan aktif Anda, lalu isi matriks sampel, temuan awal, dan bukti pendukung sebelum dipublikasikan ke DTS.
                    </p>
                </details>

                <details class="group bg-gray-50 rounded-xl border border-gray-200/70 p-3 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between text-xs font-bold text-gray-800">
                        <span>Siapa yang berhak menutup status temuan (Closed)?</span>
                        <i class="fa-solid fa-chevron-down text-gray-400 text-[10px] group-open:rotate-180 transition-transform"></i>
                    </summary>
                    <p class="text-[11px] text-gray-600 mt-2 leading-relaxed border-t border-gray-200/50 pt-2">
                        Status temuan dapat diubah menjadi CLOSED oleh Lead Auditor atau Pimpinan Group Divisi setelah bukti perbaikan dari Group Divisi dikonfirmasi dan divalidasi.
                    </p>
                </details>
            </div>

            <!-- Helpdesk Info -->
            <div class="p-4 bg-emerald-50/60 rounded-xl border border-emerald-100">
                <h4 class="text-xs font-bold text-citilinkDarkGreen mb-1">Butuh bantuan teknis lebih lanjut?</h4>
                <p class="text-[11px] text-gray-600 mb-2">Hubungi Tim Helpdesk IT Internal Audit Citilink via email <span class="font-bold text-citilinkDarkGreen">it.audit@citilink.co.id</span> atau ekstensi <span class="font-bold text-citilinkDarkGreen">Ext 4421</span>.</p>
            </div>
        </div>
    </div>
</div>

