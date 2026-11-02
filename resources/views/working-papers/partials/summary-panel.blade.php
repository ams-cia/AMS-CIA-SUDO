{{--
    Ringkasan otomatis satu bagian KKP (di dalam x-for sections pada form KKP): rangkuman deskriptif alur temuan,
    rincian poin untuk isi yang berupa daftar, angka penting, dan isi lampiran. Dibuat oleh peringkas bawaan aplikasi (App\Services\Summary) dari isi
    yang sudah tersimpan — setiap kali KKP disimpan, atau lewat tombol. Hanya tampil di form.
--}}
<div class="rounded-xl border border-indigo-100 bg-indigo-50/50 p-4 theme-light" data-kkp-summary>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-indigo-900">
                <i class="fa-solid fa-wand-magic-sparkles mr-1.5"></i> Ringkasan Otomatis KKP <span x-text="index + 1"></span>
            </p>
            <p class="text-[10px] text-indigo-900/60" x-show="section.ai.at">Dibuat <span x-text="section.ai.at"></span> dari isi dan lampiran yang tersimpan.</p>
        </div>
        <button type="button" x-show="section.id && summaryUrl" @click="summarize(section)" :disabled="section.aiBusy"
            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
            <i class="fa-solid" :class="section.aiBusy ? 'fa-spinner fa-spin' : 'fa-rotate'"></i>
            <span x-text="section.aiBusy ? 'Merangkum…' : (section.ai.summary ? 'Buat Ulang' : 'Buat Ringkasan')"></span>
        </button>
    </div>

    <p class="mt-2 text-[11px] text-red-600" x-show="section.aiError" x-text="section.aiError" x-cloak></p>
    <p class="mt-2 text-[11px] text-indigo-900/70" x-show="section.aiMessage && !section.aiError" x-text="section.aiMessage" x-cloak></p>

    <template x-if="!section.ai.summary">
        <p class="mt-3 text-xs text-gray-500"
            x-text="section.id ? 'Belum ada ringkasan. Simpan KKP atau klik Buat Ringkasan untuk merangkum uraian dan lampiran yang tersimpan.' : 'Ringkasan dibuat otomatis setelah KKP disimpan.'"></p>
    </template>

    <template x-if="section.ai.summary">
        <div class="mt-3 space-y-4 text-xs text-gray-800 leading-relaxed">
            <!-- Rangkuman deskriptif: alur temuan dalam bentuk paragraf -->
            <div x-show="section.ai.summary.narrative.length" class="space-y-2 text-[13px] text-gray-900" data-kkp-summary-narrative>
                <template x-for="(paragraph, i) in section.ai.summary.narrative" :key="i">
                    <p class="text-justify" x-text="paragraph"></p>
                </template>
            </div>

            <!-- Rincian poin per poin: hanya untuk isi yang memang berupa daftar (mis. beberapa rekomendasi) -->
            <template x-for="list in section.ai.summary.lists" :key="list.field">
                <div>
                    <p class="font-bold text-indigo-900 mb-1" x-text="list.label"></p>
                    <ol class="list-decimal pl-5 space-y-0.5">
                        <template x-for="(item, i) in list.items" :key="i"><li x-text="item"></li></template>
                    </ol>
                </div>
            </template>

            <div x-show="section.ai.summary.figures.length">
                <p class="font-bold text-indigo-900 mb-1">Angka &amp; tanggal yang disebut</p>
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="figure in section.ai.summary.figures" :key="figure">
                        <span class="px-2 py-0.5 rounded-md bg-white border border-indigo-100 font-mono text-[11px]" x-text="figure"></span>
                    </template>
                </div>
            </div>

            <!-- Lampiran KKP: dokumen dirangkum sebagai paragraf, tabel dirinci per sheet -->
            <div>
                <p class="font-bold text-indigo-900 mb-1">Lampiran</p>
                <p class="text-[13px] text-gray-900 text-justify" x-text="section.ai.summary.files_intro"></p>
                <ul class="mt-2 space-y-2" x-show="section.ai.summary.files.length">
                    <template x-for="file in section.ai.summary.files" :key="file.id">
                        <li class="bg-white border border-indigo-100 rounded-lg px-3 py-2">
                            <p class="font-semibold text-gray-900 break-all">
                                <i class="fa-regular fa-file mr-1 text-gray-400"></i><span x-text="file.name"></span>
                                <span class="font-normal text-gray-400" x-show="file.readable && file.note" x-text="'· ' + file.note"></span>
                            </p>
                            <p class="text-[11px] text-emerald-700" x-show="file.mentioned_in.length">
                                <i class="fa-solid fa-at mr-0.5"></i> Di-mention pada <span x-text="file.mentioned_in.join(', ')"></span>
                            </p>
                            <p class="text-[11px] text-gray-500 italic" x-show="!file.readable" x-text="file.note"></p>

                            <p class="mt-1 text-justify" x-show="file.description" x-text="file.description"></p>
                            <p class="mt-1 text-[11px] text-gray-600" x-show="file.figures.length">Angka &amp; tanggal: <span class="font-mono" x-text="file.figures.join(' · ')"></span></p>

                            <ul class="mt-1 list-disc pl-5 space-y-1 text-[11px] text-gray-700" x-show="file.sheets.length">
                                <template x-for="sheet in file.sheets" :key="sheet.name">
                                    <li>
                                        <span class="font-semibold" x-text="'Sheet ' + sheet.name"></span>
                                        — <span x-text="formatNumber(sheet.rows) + ' baris data, ' + sheet.columns + ' kolom' + (sheet.truncated ? ' (dibaca sebagian)' : '')"></span>
                                        <span x-show="sheet.headers.length" x-text="'· Kolom: ' + sheet.headers.join(', ')"></span>
                                        <span x-show="sheet.totals.length">· Total:
                                            <template x-for="(total, i) in sheet.totals" :key="total.column">
                                                <span><span x-text="(i ? '; ' : '') + total.column + ' = '"></span><span class="font-mono" x-text="formatNumber(total.sum)"></span></span>
                                            </template>
                                        </span>
                                    </li>
                                </template>
                            </ul>
                        </li>
                    </template>
                </ul>
            </div>

            <p class="text-[10px] text-gray-400">Rangkuman disusun otomatis dari kalimat dan angka terpenting pada isi KKP dan lampirannya. Isi gambar dan PDF hasil scan tidak terbaca.</p>
        </div>
    </template>
</div>
