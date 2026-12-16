{{--
    Form Executive Summary (DA-010) — Penanggungjawab SPT, Laporan PKPT yang sudah disetujui.
    Urutan mengikuti dokumen: Kepala surat → Pembuka → Poin hasil per temuan (rating High / Moderate / Low, dicetak)
    → Rekomendasi per UIC → Penutup & penanda tangan → Lesson Learned (tidak dicetak; rekap menu Reports).
    Controller mengirim $exsum (baru: isian awal dari Laporan), $lhp, $items.
--}}
@php
    use App\Models\Exsum;

    $editing = $exsum->exists;
    $input = 'w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring-citilinkGreen text-sm';
    $label = 'block text-xs font-semibold text-gray-700 mb-1';
    $card = 'bg-white rounded-xl shadow-sm border border-gray-200 p-6 space-y-5 scroll-mt-4';
    $heading = 'text-[11px] font-black tracking-wider text-citilinkDarkGreen uppercase border-b border-gray-100 pb-2';
    $ratingStyles = [
        'High' => 'has-[:checked]:bg-red-50 has-[:checked]:border-red-500 has-[:checked]:text-red-700',
        'Moderate' => 'has-[:checked]:bg-amber-50 has-[:checked]:border-amber-500 has-[:checked]:text-amber-800',
        'Low' => 'has-[:checked]:bg-green-50 has-[:checked]:border-green-600 has-[:checked]:text-green-700',
    ];
    $ratingIcons = ['High' => 'fa-arrow-up', 'Moderate' => 'fa-minus', 'Low' => 'fa-arrow-down'];
    $oldItems = old('items');
    $items = collect($items)->values()->map(fn ($item, $i) => array_merge($item, is_array($oldItems[$i] ?? null) ? array_intersect_key($oldItems[$i], array_flip(['poin', 'rating', 'uic', 'rekomendasi'])) : []));
    $ratedCount = $items->filter(fn ($item) => in_array($item['rating'] ?? null, Exsum::RATINGS, true))->count();
@endphp
<x-app-layout form3d>
    <x-feature-banner
        badge="EXECUTIVE SUMMARY · DA-010"
        :title="$editing ? 'Ubah EXSUM — '.$exsum->nomor : 'Buat Executive Summary (EXSUM)'"
        icon="fa-solid fa-file-invoice"
        description="Ringkasan hasil audit PKPT untuk Direktur Utama, disusun Penanggungjawab dari Laporan Audit yang sudah disetujui. Beri rating High / Moderate / Low setiap temuan (dicetak, bahan audit universe tahun berikutnya) dan isi lesson learned penugasan."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('exsums.show', $exsum) : route('lhps.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="max-w-5xl mx-auto space-y-6">
        @if ($errors->any())
            <div class="bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
                <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="bg-emerald-50 text-emerald-800 p-4 rounded-lg border border-emerald-200 text-xs flex items-start gap-2" data-exsum-source>
            <i class="fa-solid fa-link mt-0.5"></i>
            <span>Laporan rujukan: <strong class="font-mono">{{ $lhp->nomor_lhp }}</strong> — {{ $lhp->judul_lhp }} (SPT {{ $lhp->spt?->nomor_surat ?? '-' }}).
                @unless ($editing) Poin hasil, UIC, dan rekomendasi diisi otomatis dari Matriks Tindak Lanjut Laporan; rating disarankan dari Risk DTS dan dapat diubah. @endunless
            </span>
        </div>

        <form action="{{ $editing ? route('exsums.update', $exsum) : route('exsums.store') }}" method="POST" class="space-y-6"
            x-data="{
                rated: {{ $ratedCount }},
                total: {{ $items->count() }},
                lesson: @js((string) old('lesson_learned', $exsum->lesson_learned)),
                recount() { this.rated = this.$root.querySelectorAll('[data-exsum-item] input[type=radio]:checked').length },
                get ready() { return this.rated === this.total && this.total > 0 && this.lesson.trim() !== '' },
            }"
            @change="recount()">
            @csrf
            @if ($editing)
                @method('PUT')
            @else
                <input type="hidden" name="lhp_id" value="{{ $lhp->id }}">
            @endif

            <!-- Kepala surat -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-solid fa-envelope-open-text mr-1"></i> Kepala Surat</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="nomor" class="{{ $label }}">Nomor <span class="text-red-500">*</span></label>
                        <input id="nomor" name="nomor" type="text" required value="{{ old('nomor', $exsum->nomor) }}" class="{{ $input }} font-mono">
                        <p class="mt-1 text-[10px] text-gray-400">Mengikuti penomoran Laporan (CITILINK/JKTDA/SUM-xxx/Tahun).</p>
                    </div>
                    <div>
                        <label for="tanggal" class="{{ $label }}">Tanggal <span class="text-red-500">*</span></label>
                        <input id="tanggal" name="tanggal" type="date" required value="{{ old('tanggal', $exsum->tanggal?->toDateString() ?? date('Y-m-d')) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="kepada" class="{{ $label }}">Kepada</label>
                        <input id="kepada" name="kepada" type="text" value="{{ old('kepada', $exsum->kepada) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="tembusan" class="{{ $label }}">Tembusan</label>
                        <input id="tembusan" name="tembusan" type="text" value="{{ old('tembusan', $exsum->tembusan) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="dari" class="{{ $label }}">Dari</label>
                        <input id="dari" name="dari" type="text" value="{{ old('dari', $exsum->dari) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="perihal" class="{{ $label }}">Perihal (Judul Pemeriksaan) <span class="text-red-500">*</span></label>
                        <input id="perihal" name="perihal" type="text" required value="{{ old('perihal', $exsum->perihal) }}" class="{{ $input }}">
                    </div>
                    <div class="md:col-span-2">
                        <label for="pembuka" class="{{ $label }}">Paragraf Pembuka</label>
                        <textarea id="pembuka" name="pembuka" rows="3" class="{{ $input }}">{{ old('pembuka', $exsum->pembuka) }}</textarea>
                    </div>
                </div>
            </div>

            <!-- Poin hasil per temuan -->
            <div class="{{ $card }}">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                    <p class="text-[11px] font-black tracking-wider text-citilinkDarkGreen uppercase"><i class="fa-solid fa-list-ol mr-1"></i> Hasil Pemeriksaan &amp; Rating Temuan</p>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                        :class="rated === total ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-800'" data-exsum-rated>
                        <i class="fa-solid" :class="rated === total ? 'fa-circle-check' : 'fa-hourglass-half'"></i>
                        <span x-text="rated + '/' + total">{{ $ratedCount }}/{{ $items->count() }}</span> temuan diberi rating
                    </span>
                </div>
                <p class="text-[11px] text-gray-500 -mt-2">
                    Rating <strong class="text-red-700">High</strong> / <strong class="text-amber-700">Moderate</strong> / <strong class="text-green-700">Low</strong> dicetak pada setiap poin EXSUM
                    dan direkap per Group Divisi sebagai parameter audit universe tahun berikutnya. Kriteria pengukurannya masih dibahas bersama tim audit PT Garuda Indonesia.
                </p>

                @forelse ($items as $i => $item)
                    <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4 space-y-3" data-exsum-item>
                        <input type="hidden" name="items[{{ $i }}][finding_id]" value="{{ $item['finding_id'] }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="text-sm font-bold text-gray-900 flex items-start gap-2">
                                <span class="w-6 h-6 shrink-0 rounded-lg bg-citilinkDarkGreen text-white text-[11px] font-black flex items-center justify-center shadow-sm">{{ $i + 1 }}</span>
                                <span>{{ $item['judul'] }}</span>
                            </p>
                            <span class="text-[10px] text-gray-500 whitespace-nowrap">
                                @if ($item['code'])<span class="font-mono font-bold text-citilinkDarkGreen">{{ $item['code'] }}</span>@endif
                                @if ($item['risk']) · Risk DTS {{ $item['risk'] }}@endif
                            </span>
                        </div>
                        <div>
                            <label class="{{ $label }}" for="poin-{{ $i }}">Poin Hasil Pemeriksaan</label>
                            <textarea id="poin-{{ $i }}" name="items[{{ $i }}][poin]" rows="3" class="{{ $input }}">{{ $item['poin'] }}</textarea>
                        </div>
                        <div>
                            <span class="{{ $label }}">Rating Temuan <span class="text-red-500">*</span> <span class="font-normal text-gray-400">(wajib sebelum Finalkan)</span></span>
                            <div class="flex flex-wrap gap-2" role="radiogroup">
                                @foreach (Exsum::RATINGS as $rating)
                                    <label class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 rounded-lg border-2 border-gray-200 bg-white text-xs font-bold text-gray-600 shadow-sm transition hover:border-gray-300 {{ $ratingStyles[$rating] }}">
                                        <input type="radio" class="sr-only" name="items[{{ $i }}][rating]" value="{{ $rating }}" @checked(($item['rating'] ?? null) === $rating)>
                                        <i class="fa-solid {{ $ratingIcons[$rating] }} text-[10px]"></i> {{ $rating }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-[12rem_minmax(0,1fr)] gap-3">
                            <div>
                                <label class="{{ $label }}" for="uic-{{ $i }}">UIC</label>
                                <input id="uic-{{ $i }}" name="items[{{ $i }}][uic]" type="text" value="{{ $item['uic'] }}" class="{{ $input }}">
                            </div>
                            <div>
                                <label class="{{ $label }}" for="rek-{{ $i }}">Rekomendasi <span class="font-normal text-gray-400">(dicetak: "UIC agar …")</span></label>
                                <textarea id="rek-{{ $i }}" name="items[{{ $i }}][rekomendasi]" rows="2" class="{{ $input }}">{{ $item['rekomendasi'] }}</textarea>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-gray-500 italic">Laporan ini belum memiliki temuan yang disetujui Penyelia.</p>
                @endforelse
            </div>

            <!-- Penutup & penanda tangan -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-solid fa-signature mr-1"></i> Penutup &amp; Penanda Tangan</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="md:col-span-2">
                        <label for="penutup" class="{{ $label }}">Penutup</label>
                        <textarea id="penutup" name="penutup" rows="2" class="{{ $input }}">{{ old('penutup', $exsum->penutup) }}</textarea>
                    </div>
                    <div>
                        <label for="signer_title" class="{{ $label }}">Jabatan Penanda Tangan</label>
                        <input id="signer_title" name="signer_title" type="text" value="{{ old('signer_title', $exsum->signer_title) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="signer_name" class="{{ $label }}">Nama Pejabat</label>
                        <input id="signer_name" name="signer_name" type="text" value="{{ old('signer_name', $exsum->signer_name) }}" class="{{ $input }}">
                    </div>
                </div>
            </div>

            <!-- Lesson learned (tidak dicetak) -->
            <div class="{{ $card }} border-amber-200" data-exsum-lesson>
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-100 pb-2">
                    <p class="text-[11px] font-black tracking-wider text-amber-700 uppercase"><i class="fa-solid fa-lightbulb mr-1"></i> Lesson Learned Penugasan <span class="text-red-500">*</span></p>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 text-[10px] font-bold"><i class="fa-solid fa-eye-slash"></i> Tidak dicetak di EXSUM</span>
                </div>
                <p class="text-[11px] text-gray-500 -mt-2">Bahan laporan Internal Audit Danantara; direkap di menu Reports. Tulis satu pelajaran per baris (wajib sebelum Finalkan).</p>
                <textarea name="lesson_learned" rows="6" x-model="lesson" class="{{ $input }}"
                    placeholder="Contoh:&#10;Data pendukung dari Group Divisi perlu diminta sejak awal penugasan.&#10;Koordinasi jadwal klarifikasi dengan UIC lebih efektif melalui satu PIC.">{{ old('lesson_learned', $exsum->lesson_learned) }}</textarea>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pb-6">
                <p class="mr-auto text-[11px]" :class="ready ? 'text-green-700' : 'text-gray-500'">
                    <i class="fa-solid" :class="ready ? 'fa-circle-check' : 'fa-circle-info'"></i>
                    <span x-text="ready ? 'Lengkap — EXSUM dapat difinalkan.' : 'Finalkan memerlukan rating seluruh temuan dan lesson learned.'"></span>
                </p>
                <a href="{{ $editing ? route('exsums.show', $exsum) : route('lhps.index') }}" class="px-4 py-2.5 bg-white border border-gray-200 hover:border-gray-300 text-gray-700 text-xs font-bold rounded-xl transition">Batal</a>
                <button type="submit" class="px-5 py-2.5 bg-white border border-citilinkDarkGreen text-citilinkDarkGreen hover:bg-emerald-50 text-xs font-black rounded-xl shadow-sm transition" data-exsum-save>
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Simpan Draft
                </button>
                <button type="submit" name="after" value="finalize" :disabled="! ready" data-exsum-save-finalize
                    data-confirm="Simpan dan finalkan EXSUM ini? Setelah Final, isi EXSUM tidak dapat diubah lagi." data-confirm-title="Finalkan EXSUM" data-confirm-ok="Simpan & Finalkan" data-confirm-tone="primary"
                    class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-black rounded-xl shadow-md transition">
                    <i class="fa-solid fa-circle-check mr-1"></i> Simpan &amp; Finalkan
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
