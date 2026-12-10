{{--
    Form BATL format resmi (Penyelia SPT). Urutan mengikuti dokumen: Identitas → Para Pihak & Laporan Rujukan →
    Matriks Tindak Lanjut (temuan DTS disetujui + rekomendasi LHP; Status & Keterangan diisi manual) → Penandatangan.
    Controller mengirim $batl (baru: berisi isian otomatis dari SPT), $spts, $rows, $lhp.
--}}
@php
    use App\Models\Batl;

    $editing = $batl->exists;
    $input = 'w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring-citilinkGreen text-sm';
    $label = 'block text-xs font-semibold text-gray-700 mb-1';
    $card = 'bg-white rounded-xl shadow-sm border border-gray-200 p-6 space-y-5 scroll-mt-4';
    $heading = 'text-[11px] font-black tracking-wider text-citilinkDarkGreen uppercase border-b border-gray-100 pb-2';
    $frozen = $editing && $batl->isApproved();
    $statusStyles = [
        'Open' => 'has-[:checked]:bg-red-50 has-[:checked]:border-red-400 has-[:checked]:text-red-700',
        'In Progress' => 'has-[:checked]:bg-amber-50 has-[:checked]:border-amber-400 has-[:checked]:text-amber-700',
        'Closed' => 'has-[:checked]:bg-emerald-50 has-[:checked]:border-emerald-500 has-[:checked]:text-emerald-700',
    ];
    $statusIcons = ['Open' => 'fa-circle-exclamation', 'In Progress' => 'fa-hourglass-half', 'Closed' => 'fa-circle-check'];
    $initialComplete = $rows->filter(fn ($row) => in_array($row['status'], Batl::ITEM_STATUSES, true) && filled(trim((string) $row['keterangan'])))->count();
    $tanggal = old('tanggal_batl', $batl->tanggal_batl?->toDateString() ?? date('Y-m-d'));
@endphp
<x-app-layout form3d>
    <x-feature-banner
        badge="FORMULIR BATL"
        :title="$editing ? 'Ubah Berita Acara Tindak Lanjut — '.$batl->nomor_batl : 'Draft Berita Acara Tindak Lanjut (BATL)'"
        icon="fa-solid fa-file-signature"
        description="BATL format resmi: Matriks Tindak Lanjut berisi temuan DTS yang disetujui Penyelia dan rekomendasi dari LHP; Status & Keterangan Tindak Lanjut diisi per temuan dan diterapkan ke Follow Up (MTL) saat BATL disetujui."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('batls.show', $batl) : route('batls.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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

        @unless ($editing)
            <div class="bg-emerald-50 text-emerald-800 p-4 rounded-lg border border-emerald-200 text-xs flex items-start gap-2" data-batl-synced>
                <i class="fa-solid fa-rotate mt-0.5"></i>
                <span>Isian diisi otomatis dari <strong>SPT</strong> (judul, Group Divisi, penandatangan), <strong>LHP</strong> (nomor & tanggal laporan, rekomendasi), dan <strong>DTS</strong> yang sudah disetujui Penyelia (temuan). Lengkapi Status & Keterangan Tindak Lanjut setiap temuan.</span>
            </div>
        @endunless

        <form action="{{ $editing ? route('batls.update', $batl) : route('batls.store') }}" method="POST" class="space-y-6"
            x-data="{
                done: {{ $initialComplete }},
                recount() {
                    this.done = [...this.$root.querySelectorAll('[data-batl-row]')].filter((row) =>
                        row.querySelector('input[type=radio]:checked') && row.querySelector('textarea').value.trim() !== '').length;
                },
            }"
            @input="recount()" @change="recount()">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <!-- Identitas BATL -->
            <div id="batl-sec-identitas" class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-solid fa-id-card mr-1"></i> Identitas Berita Acara</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="md:col-span-2">
                        <label for="spt_id" class="{{ $label }}">Surat Perintah Tugas <span class="text-red-500">*</span></label>
                        @if ($editing)
                            <input type="hidden" name="spt_id" value="{{ $batl->spt_id }}">
                            <input type="text" value="{{ $spts->first()?->nomor_surat }} - {{ $spts->first()?->perihal }}" class="{{ $input }} bg-gray-50" disabled>
                        @else
                            {{-- Combobox SPT: hanya audit yang Laporan Audit-nya sudah disetujui; dapat dicari --}}
                            <div class="relative" data-batl-spt-picker
                                x-data="{
                                    open: false, q: '', active: 0,
                                    options: @js($sptOptions),
                                    selected: {{ (int) old('spt_id', $batl->spt_id) }},
                                    get current() { return this.options.find(o => o.id === this.selected) },
                                    get filtered() {
                                        const q = this.q.trim().toLowerCase();
                                        return q ? this.options.filter(o => [o.nomor, o.judul, o.divisi, o.kode, o.lhp].join(' ').toLowerCase().includes(q)) : this.options;
                                    },
                                    toggle() { this.open = !this.open; if (this.open) { this.q = ''; this.active = Math.max(0, this.filtered.findIndex(o => o.id === this.selected)); this.$nextTick(() => this.$refs.search.focus()); } },
                                    move(step) { const n = this.filtered.length; if (n) { this.active = (this.active + step + n) % n; this.$nextTick(() => this.$refs.list.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest' })); } },
                                    pick(o) { if (!o) return; this.open = false; if (o.id !== this.selected) { this.selected = o.id; window.location = @js(route('batls.create')) + '?spt=' + o.id; } },
                                }"
                                @keydown.escape.window="open = false" @click.outside="open = false">
                                <input type="hidden" name="spt_id" :value="selected" value="{{ (int) old('spt_id', $batl->spt_id) }}">

                                <button type="button" id="spt_id" @click="toggle()" :aria-expanded="open"
                                    class="w-full flex items-center gap-3 text-left bg-white border rounded-xl px-3.5 py-2.5 shadow-sm transition"
                                    :class="open ? 'border-citilinkGreen ring-2 ring-citilinkGreen/30' : 'border-gray-300 hover:border-citilinkGreen'">
                                    <span class="flex-none w-9 h-9 rounded-lg bg-emerald-50 text-citilinkDarkGreen flex items-center justify-center"><i class="fa-solid fa-file-signature"></i></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-mono text-[10px] text-gray-500 truncate" x-text="current?.nomor">{{ $spts->firstWhere('id', $batl->spt_id)?->nomor_surat }}</span>
                                        <span class="block text-sm font-bold text-gray-900 truncate" x-text="current?.judul">{{ $spts->firstWhere('id', $batl->spt_id)?->perihal }}</span>
                                    </span>
                                    <span x-show="current?.lhp" class="hidden md:inline-flex flex-none items-center gap-1 px-2 py-0.5 rounded-full bg-green-50 border border-green-200 text-[10px] font-bold text-green-700">
                                        <i class="fa-solid fa-circle-check"></i> Laporan disetujui
                                    </span>
                                    <i class="fa-solid fa-chevron-down flex-none text-xs text-gray-400 transition" :class="open && 'rotate-180'"></i>
                                </button>

                                <div x-show="open" x-cloak x-transition.origin.top
                                    class="absolute z-40 left-0 right-0 mt-2 bg-white rounded-xl border border-gray-200 shadow-2xl overflow-hidden">
                                    <div class="p-2.5 border-b border-gray-100 bg-gray-50/80">
                                        <div class="relative">
                                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                                            <input x-ref="search" x-model="q" @input="active = 0" type="text" placeholder="Cari nomor SPT, judul audit, Group Divisi, atau nomor Laporan…"
                                                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="pick(filtered[active])"
                                                class="w-full pl-8 pr-3 py-2 text-sm border-gray-200 rounded-lg focus:border-citilinkGreen focus:ring-citilinkGreen">
                                        </div>
                                        <p class="mt-1.5 px-1 text-[10px] text-gray-500"><i class="fa-solid fa-filter mr-1"></i> Hanya audit yang Laporan Audit-nya sudah disetujui · <span x-text="filtered.length"></span> audit</p>
                                    </div>
                                    <ul x-ref="list" class="max-h-80 overflow-y-auto py-1.5" role="listbox">
                                        <template x-for="(o, i) in filtered" :key="o.id">
                                            <li role="option" :aria-selected="o.id === selected" :data-active="i === active ? '' : null"
                                                @click="pick(o)" @mouseenter="active = i"
                                                class="mx-1.5 px-3 py-2.5 rounded-lg cursor-pointer flex items-start gap-3 transition"
                                                :class="i === active ? 'bg-emerald-50' : ''">
                                                <span class="flex-none mt-0.5 w-5 text-center">
                                                    <i class="fa-solid fa-check text-citilinkGreen text-xs" x-show="o.id === selected"></i>
                                                </span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block font-mono text-[10px] text-gray-500" x-text="o.nomor"></span>
                                                    <span class="block text-[13px] font-bold text-gray-900 leading-snug" x-text="o.judul"></span>
                                                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[10px]">
                                                        <span x-show="o.divisi" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-semibold">
                                                            <i class="fa-solid fa-sitemap"></i> <span x-text="o.divisi"></span><span x-show="o.kode" class="font-mono" x-text="'· ' + o.kode"></span>
                                                        </span>
                                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-green-50 border border-green-200 text-green-700 font-semibold">
                                                            <i class="fa-solid fa-circle-check"></i> <span class="font-mono" x-text="o.lhp"></span><span x-show="o.disetujui" x-text="'· disetujui ' + o.disetujui"></span>
                                                        </span>
                                                        <span x-show="o.batl" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-700 font-semibold">
                                                            <i class="fa-solid fa-file-lines"></i> <span x-text="o.batl + ' BATL sudah dibuat'"></span>
                                                        </span>
                                                    </span>
                                                </span>
                                            </li>
                                        </template>
                                        <li x-show="!filtered.length" class="px-4 py-8 text-center text-xs text-gray-400">
                                            <i class="fa-regular fa-folder-open text-lg mb-1 block"></i> Tidak ada audit yang cocok dengan "<span x-text="q"></span>".
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <p class="mt-1 text-[10px] text-gray-400">Hanya audit yang Laporan Audit-nya sudah disetujui Penanggungjawab. Mengganti SPT memuat ulang form dengan data SPT tersebut.</p>
                        @endif
                    </div>
                    <div>
                        <label for="nomor_batl" class="{{ $label }}">Nomor BATL</label>
                        <input id="nomor_batl" type="text" name="nomor_batl" value="{{ old('nomor_batl', $batl->nomor_batl) }}" placeholder="JKTDA/BA/00007/2026" class="{{ $input }} font-mono">
                    </div>
                    <div x-data="{ date: @js($tanggal) }">
                        <label for="tanggal_batl" class="{{ $label }}">Tanggal Penandatanganan <span class="text-red-500">*</span></label>
                        <input id="tanggal_batl" type="date" name="tanggal_batl" x-model="date" value="{{ $tanggal }}" class="{{ $input }}" required>
                        <p class="mt-1 text-[10px] text-gray-500" x-show="date">Hari: <strong x-text="date ? new Date(date + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : ''"></strong></p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="judul_batl" class="{{ $label }}">Judul Pemeriksaan <span class="text-red-500">*</span></label>
                        <input id="judul_batl" type="text" name="judul_batl" value="{{ old('judul_batl', $batl->judul_batl) }}" placeholder="Evaluasi Kinerja Branch Office Pekanbaru (PKU)" class="{{ $input }}" required>
                        <p class="mt-1 text-[10px] text-gray-400">Dicetak dengan huruf kapital pada judul BATL dan dipakai pada kalimat pembuka.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="tempat" class="{{ $label }}">Tempat Penandatanganan</label>
                        <input id="tempat" type="text" name="tempat" value="{{ old('tempat', $batl->tempat) }}" placeholder="{{ Batl::DEFAULT_TEMPAT }}" class="{{ $input }}">
                    </div>
                </div>
            </div>

            <!-- Para pihak & laporan rujukan -->
            <div id="batl-sec-pihak" class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-solid fa-handshake mr-1"></i> Para Pihak &amp; Laporan Rujukan</p>
                <div class="grid grid-cols-1 md:grid-cols-[1fr_9rem] gap-5">
                    <div>
                        <label for="pihak_auditee" class="{{ $label }}">Pihak Auditee (Group Divisi)</label>
                        <input id="pihak_auditee" type="text" name="pihak_auditee" value="{{ old('pihak_auditee', $batl->pihak_auditee) }}" placeholder="Corporate Safety, Security & Quality Group" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="kode_auditee" class="{{ $label }}">Kode</label>
                        <input id="kode_auditee" type="text" name="kode_auditee" value="{{ old('kode_auditee', $batl->kode_auditee) }}" placeholder="JKTDV" class="{{ $input }} font-mono uppercase">
                    </div>
                    <div>
                        <label for="pihak_ia" class="{{ $label }}">Pihak Internal Audit</label>
                        <input id="pihak_ia" type="text" name="pihak_ia" value="{{ old('pihak_ia', $batl->pihak_ia) }}" placeholder="{{ Batl::DEFAULT_PIHAK_IA }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="kode_ia" class="{{ $label }}">Kode</label>
                        <input id="kode_ia" type="text" name="kode_ia" value="{{ old('kode_ia', $batl->kode_ia) }}" placeholder="{{ Batl::DEFAULT_KODE_IA }}" class="{{ $input }} font-mono uppercase">
                    </div>
                </div>

                <div class="rounded-xl border {{ $lhp ? 'border-gray-200 bg-gray-50' : 'border-amber-200 bg-amber-50' }} p-4 text-xs" data-batl-lhp>
                    <p class="font-bold text-gray-700 mb-2"><i class="fa-solid fa-file-contract mr-1 text-citilinkDarkGreen"></i> Laporan Rujukan (LHP)</p>
                    @if ($lhp)
                        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div><dt class="text-gray-400">Nomor Laporan</dt><dd class="font-mono font-semibold text-gray-800">{{ $lhp->nomor_lhp }}</dd></div>
                            <div><dt class="text-gray-400">Tanggal</dt><dd class="font-semibold text-gray-800">{{ $lhp->tanggal_lhp?->locale('id')->translatedFormat('d F Y') ?? '-' }}</dd></div>
                            <div><dt class="text-gray-400">Status LHP</dt><dd><span class="{{ $lhp->status_meta['class'] }} inline-flex items-center font-bold px-2 py-0.5 rounded-full text-[10px]"><i class="fa-solid {{ $lhp->status_meta['icon'] }} mr-1"></i> {{ $lhp->status_meta['label'] }}</span></dd></div>
                        </dl>
                        <p class="mt-2 text-[10px] text-gray-500">Nomor & tanggal laporan dipakai pada kalimat pembuka BATL. @if ($lhp->isVisibleTo(auth()->user()))<a href="{{ route('lhps.show', $lhp) }}" target="_blank" class="font-bold text-citilinkDarkGreen hover:underline">Buka LHP</a>@endif</p>
                    @else
                        <p class="text-amber-800">SPT ini belum memiliki LHP. Kalimat pembuka BATL tidak akan memuat rujukan nomor laporan.</p>
                    @endif
                </div>
            </div>

            <!-- Matriks Tindak Lanjut -->
            <div id="batl-sec-mtl" class="{{ $card }}">
                <div class="flex flex-wrap items-end justify-between gap-2 border-b border-gray-100 pb-2">
                    <p class="text-[11px] font-black tracking-wider text-citilinkDarkGreen uppercase"><i class="fa-solid fa-table-list mr-1"></i> Matriks Tindak Lanjut</p>
                    @if ($rows->isNotEmpty())
                        <span class="text-[11px] font-semibold text-gray-600" data-batl-progress><span x-text="done">{{ $initialComplete }}</span> dari {{ $rows->count() }} temuan lengkap</span>
                    @endif
                </div>
                <p class="-mt-2 text-[11px] text-gray-500">Temuan diambil dari <strong>DTS yang sudah disetujui Penyelia</strong>, rekomendasi dari <strong>Matriks Tindak Lanjut LHP</strong>. Isi Status & Keterangan Tindak Lanjut berdasarkan bukti pendukung dari auditee.</p>

                @if ($frozen)
                    <div class="rounded-lg bg-gray-50 border border-gray-200 p-3 text-[11px] text-gray-600"><i class="fa-solid fa-lock mr-1"></i> BATL sudah disetujui: isi Matriks Tindak Lanjut tidak dapat diubah lagi.</div>
                @endif

                @forelse ($rows as $row)
                    <div class="rounded-xl border border-gray-200 overflow-hidden" data-batl-row="{{ $row['finding_id'] }}">
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 bg-gray-50 border-b border-gray-100">
                            <p class="text-xs font-bold text-gray-800 min-w-0"><span class="inline-flex w-6 h-6 items-center justify-center rounded-md bg-citilinkDarkGreen text-white text-[11px] mr-1.5">{{ $loop->iteration }}</span> {{ $row['title'] }}</p>
                            <div class="flex items-center gap-1.5 text-[10px] font-bold">
                                <span class="px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-600" title="UIC">UIC: {{ $row['uic'] }}</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-600" title="Direktorat">Direktorat: {{ $row['direktorat'] }}</span>
                                @if ($batl->spt && \App\Support\AuditAccess::canOpenSpt($batl->spt, auth()->user()))
                                    <a href="{{ route('findings.show', $row['finding_id']) }}" target="_blank" class="px-2 py-0.5 rounded bg-white border border-gray-200 text-citilinkDarkGreen hover:border-citilinkGreen"><i class="fa-solid fa-arrow-up-right-from-square mr-0.5"></i> DTS</a>
                                @endif
                            </div>
                        </div>
                        <div class="p-4 grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div class="space-y-3 text-xs">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-wider text-gray-400 mb-1">Temuan <span class="font-semibold normal-case tracking-normal">(dari DTS)</span></p>
                                    <p class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $row['temuan'] }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-wider text-gray-400 mb-1">Rekomendasi <span class="font-semibold normal-case tracking-normal">(dari LHP)</span></p>
                                    @php $recs = array_values(array_filter(array_map('trim', preg_split('~\R~', $row['rekomendasi'])))); @endphp
                                    @if (count($recs) > 1)
                                        <ol class="list-decimal pl-4 space-y-0.5 text-gray-800">@foreach ($recs as $rec)<li>{{ $rec }}</li>@endforeach</ol>
                                    @else
                                        <p class="text-gray-800 leading-relaxed">{{ $recs[0] ?? '-' }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="space-y-3">
                                <fieldset>
                                    <legend class="{{ $label }}">Status Tindak Lanjut</legend>
                                    <div class="grid grid-cols-3 gap-2">
                                        @foreach (Batl::ITEM_STATUSES as $status)
                                            <label class="flex items-center justify-center gap-1.5 rounded-lg border border-gray-200 px-2 py-2 text-xs font-bold text-gray-600 cursor-pointer hover:border-citilinkGreen transition {{ $statusStyles[$status] }} {{ $frozen ? 'pointer-events-none opacity-70' : '' }}">
                                                <input type="radio" name="rows[{{ $row['finding_id'] }}][status]" value="{{ $status }}" class="sr-only" @checked($row['status'] === $status) @disabled($frozen)>
                                                <i class="fa-solid {{ $statusIcons[$status] }}"></i> {{ $status }}
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                <div>
                                    <label for="keterangan-{{ $row['finding_id'] }}" class="{{ $label }}">Keterangan Tindak Lanjut</label>
                                    <textarea id="keterangan-{{ $row['finding_id'] }}" name="rows[{{ $row['finding_id'] }}][keterangan]" rows="4" maxlength="5000" @disabled($frozen)
                                        placeholder="mis. Dokumen MoM Meeting Koordinasi Temuan JKTDA ..., bukti foto pemenuhan ..."
                                        class="{{ $input }} text-xs">{{ $row['keterangan'] }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center" data-batl-empty>
                        <i class="fa-regular fa-folder-open text-2xl text-gray-300"></i>
                        <p class="mt-2 text-sm font-bold text-gray-700">Belum ada temuan DTS yang disetujui Penyelia untuk SPT ini.</p>
                        <p class="mt-1 text-xs text-gray-500">Matriks Tindak Lanjut terisi otomatis setelah temuan pada menu DTS disetujui Penyelia.</p>
                        <a href="{{ route('findings.index') }}" target="_blank" class="mt-3 inline-flex items-center gap-1.5 text-xs font-bold text-citilinkDarkGreen hover:underline">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Buka menu DTS
                        </a>
                    </div>
                @endforelse
            </div>

            <!-- Penandatangan -->
            <div id="batl-sec-ttd" class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-solid fa-signature mr-1"></i> Penandatangan</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @foreach ([
                        ['Diajukan Oleh', 'diajukan', 'Penyelia SPT', 'Operation, Org. & Fin Audit Div Head'],
                        ['Disetujui — Internal Audit', 'ia', 'Penanggungjawab SPT', Batl::DEFAULT_IA_JABATAN],
                        ['Disetujui — Auditee', 'auditee', 'Group Head auditee', 'Corporate Safety, Security & Quality Group Head'],
                    ] as [$title, $key, $hint, $placeholder])
                        <div class="rounded-xl border border-gray-200 p-4 space-y-3">
                            <div>
                                <p class="text-xs font-bold text-gray-800">{{ $title }}</p>
                                <p class="text-[10px] text-gray-400">{{ $hint }}</p>
                            </div>
                            <div>
                                <label for="{{ $key }}_jabatan" class="{{ $label }}">Jabatan</label>
                                <input id="{{ $key }}_jabatan" type="text" name="{{ $key }}_jabatan" value="{{ old($key.'_jabatan', $batl->{$key.'_jabatan'}) }}" placeholder="{{ $placeholder }}" class="{{ $input }} text-xs">
                            </div>
                            <div>
                                <label for="{{ $key }}_nama" class="{{ $label }}">Nama</label>
                                <input id="{{ $key }}_nama" type="text" name="{{ $key }}_nama" value="{{ old($key.'_nama', $batl->{$key.'_nama'}) }}" class="{{ $input }} text-xs">
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Bar aksi melayang (pola sama dengan form DTS & LHP) --}}
            <div class="sticky bottom-0 z-30 border border-gray-200 px-4 py-3 flex flex-wrap items-center justify-between gap-3" data-batl-actionbar
                style="background-color: #ffffff; border-radius: 0.75rem 0.75rem 0 0; box-shadow: 0 -6px 20px rgba(0, 0, 0, 0.10);">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 min-w-0">
                    <p class="text-xs text-gray-700 whitespace-nowrap">
                        <span class="font-mono font-bold text-citilinkDarkGreen">{{ $batl->nomor_batl ?: 'Draft BATL' }}</span>
                        @if ($rows->isNotEmpty())
                            · <span x-text="done">{{ $initialComplete }}</span>/{{ $rows->count() }} temuan lengkap
                        @endif
                    </p>
                    @if ($errors->any())
                        <span class="px-2 py-0.5 rounded-md bg-red-50 text-red-700 text-[11px] font-bold"><i class="fa-solid fa-triangle-exclamation mr-0.5"></i> Ada kesalahan</span>
                    @endif
                    <div class="flex flex-wrap items-center gap-1" aria-label="Lompat ke bagian">
                        @foreach (['batl-sec-identitas' => 'Identitas', 'batl-sec-pihak' => 'Para Pihak', 'batl-sec-mtl' => 'Matriks TL', 'batl-sec-ttd' => 'Tanda Tangan'] as $target => $short)
                            <button type="button" data-batl-jump onclick="document.getElementById(@js($target))?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                                class="px-2 h-7 rounded-md text-[11px] font-bold border bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen transition">{{ $short }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="flex items-center gap-3 ml-auto shrink-0">
                    <a href="{{ $editing ? route('batls.show', $batl) : route('batls.index') }}" class="text-center px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
                    <button type="submit" class="justify-center px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Draft BATL' }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
