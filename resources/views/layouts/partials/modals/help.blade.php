{{-- Modal Bantuan & Dukungan. Gaya 3D: app.css (.ams-modal3d, .ams-help-*). --}}
<!-- 3. HELP & SUPPORT MODAL -->
@php
    $faqs = [
        ['fa-file-signature', 'Bagaimana alur pembuatan Surat Perintah Tugas (SPT)?',
            'Buka menu Surat Perintah Tugas (SPT) → klik tombol "Add Draft Annual Audit" → pilih Annual Audit terkait, tentukan Lead Auditor dan Anggota Tim, lalu klik Simpan.'],
        ['fa-folder-open', 'Bagaimana mengisi Kertas Kerja Pemeriksaan (KKP)?',
            'Buka modul Kertas Kerja Pemeriksaan, pilih penugasan aktif Anda, lalu isi matriks sampel, temuan awal, dan bukti pendukung sebelum dipublikasikan ke DTS.'],
        ['fa-circle-check', 'Siapa yang berhak menutup status temuan (Closed)?',
            'Status temuan dapat diubah menjadi CLOSED oleh Lead Auditor atau Pimpinan Group Divisi setelah bukti perbaikan dari Group Divisi dikonfirmasi dan divalidasi.'],
    ];
@endphp
<div id="helpModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
    <div class="ams-modal3d bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-xl overflow-hidden">
        <div class="ams-modal-head ams-modal-head-violet px-6 py-4 bg-gradient-to-r from-purple-700 to-indigo-900 text-white flex items-center justify-between">
            <span class="ams-account-orb" aria-hidden="true"></span>
            <div class="relative flex items-center gap-3">
                <div class="ams-modal-icon w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-white backdrop-blur-xs">
                    <i class="fa-solid fa-circle-question text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black tracking-wide">Pusat Bantuan & Panduan Audit</h3>
                    <p class="text-[11px] text-purple-100/80">Dokumentasi, FAQ, dan Helpdesk Citilink Internal Audit</p>
                </div>
            </div>
            <button type="button" onclick="closeHeaderModal('helpModal')" class="ams-modal-close relative text-white/80 hover:text-white transition w-8 h-8 rounded-full flex items-center justify-center" aria-label="Tutup">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <div class="ams-modal-body p-6 space-y-5 max-h-[75vh] overflow-y-auto">
            <!-- Manual Download Banner -->
            <div class="ams-help-manual p-4 rounded-2xl flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="ams-help-book"><i class="fa-solid fa-book-bookmark"></i></div>
                    <div class="min-w-0">
                        <span class="ams-help-tag">Pedoman Resmi</span>
                        <h4 class="mt-1 text-xs font-black text-gray-900">Internal Audit Manual (IAM) 2023</h4>
                        <p class="text-[11px] text-gray-500">Pedoman standar pelaksanaan audit Citilink Indonesia</p>
                    </div>
                </div>
                <button type="button" onclick="window.amsAlert('Mengunduh dokumen Internal Audit Manual (IAM) 2023.pdf...')" class="ams-help-download shrink-0">
                    <i class="fa-solid fa-download"></i> Unduh SOP
                </button>
            </div>

            <!-- FAQ Section -->
            <div class="space-y-2.5">
                <p class="ams-profile-section ams-help-section"><i class="fa-solid fa-comments"></i> Pertanyaan Sering Diajukan (FAQ)</p>

                @foreach ($faqs as [$icon, $question, $answer])
                    <details class="ams-help-faq group [&_summary::-webkit-details-marker]:hidden">
                        <summary class="flex items-center gap-3 cursor-pointer list-none">
                            <span class="ams-help-qicon"><i class="fa-solid {{ $icon }}"></i></span>
                            <span class="flex-1 text-xs font-bold text-gray-800">{{ $question }}</span>
                            <span class="ams-help-chevron"><i class="fa-solid fa-chevron-down text-[10px] group-open:rotate-180 transition-transform"></i></span>
                        </summary>
                        <div class="ams-help-answer">
                            <span class="ams-help-a">A</span>
                            <p>{{ $answer }}</p>
                        </div>
                    </details>
                @endforeach
            </div>

            <!-- Helpdesk Info -->
            <div class="ams-help-desk p-4 rounded-2xl">
                <div class="flex items-center gap-3 mb-3">
                    <div class="ams-help-headset"><i class="fa-solid fa-headset"></i></div>
                    <div>
                        <h4 class="text-xs font-black text-citilinkDarkGreen">Butuh bantuan teknis lebih lanjut?</h4>
                        <p class="text-[11px] text-gray-600">Hubungi Tim Helpdesk IT Internal Audit Citilink via email <span class="font-bold text-citilinkDarkGreen">it.audit@citilink.co.id</span> atau ekstensi <span class="font-bold text-citilinkDarkGreen">Ext 4421</span>.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <a href="mailto:it.audit@citilink.co.id" class="ams-help-contact">
                        <span class="ams-help-contact-icon ams-help-blue"><i class="fa-solid fa-envelope"></i></span>
                        <span class="min-w-0"><span class="block text-[10px] font-bold uppercase tracking-wider text-gray-400">Email</span><span class="block text-xs font-black text-gray-800 truncate">it.audit@citilink.co.id</span></span>
                    </a>
                    <div class="ams-help-contact">
                        <span class="ams-help-contact-icon ams-help-green"><i class="fa-solid fa-phone"></i></span>
                        <span><span class="block text-[10px] font-bold uppercase tracking-wider text-gray-400">Ekstensi</span><span class="block text-xs font-black text-gray-800">Ext 4421</span></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
