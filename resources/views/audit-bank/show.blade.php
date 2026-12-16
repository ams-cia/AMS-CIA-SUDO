@use('App\Support\AuditBank')
<x-app-layout>
    @php
        $icons = [
            'KKP' => 'fa-folder-open', 'DTS' => 'fa-magnifying-glass-chart', 'LHP' => 'fa-file-circle-check',
            'EXSUM' => 'fa-file-lines', 'MTL' => 'fa-list-check', 'BATL' => 'fa-file-signature',
            'SOP' => 'fa-book', 'MANUAL' => 'fa-book-open',
        ];
        $profile = $spt->bankProfile;
        $archived = (bool) $profile?->archived_at;
        $statusLabel = $archived ? 'Arsip' : ($spt->isCompleted() ? 'Completed' : 'Approved');
        $statusClass = ['Completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'Approved' => 'bg-sky-50 text-sky-700 border-sky-200', 'Arsip' => 'bg-gray-100 text-gray-600 border-gray-200'][$statusLabel];
        $percent = $completeness['percent'];
    @endphp

    <x-feature-banner
        badge="AUDIT BANK · {{ $spt->nomor_surat }}"
        icon="fa-solid fa-building-columns"
        :title="$spt->perihal ?: $spt->nomor_surat"
        description="Seluruh dokumen audit SPT ini — KKP, DTS, LHP, Exsum, MTL, BATL — terhubung otomatis dari menunya, beserta Data Pendukung yang diunggah, riwayat versi, dan catatan aktivitas."
    >
        <x-slot name="actions">
            <a href="{{ route('audit-bank.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Audit Bank
            </a>
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Perubahan belum disimpan:</p>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($archived)
        <div class="mb-6 bg-gray-50 text-gray-700 p-4 rounded-lg border border-gray-200 text-sm flex items-center gap-2">
            <i class="fa-solid fa-box-archive"></i>
            SPT ini diarsipkan {{ $profile->archived_at->translatedFormat('d M Y') }}{{ $profile->archiver ? ' oleh '.$profile->archiver->name : '' }}.
            Dokumen tetap dapat dilihat dan diunduh, tetapi tidak dapat diubah.
        </div>
    @endif

    <div x-data="auditBankDetail(@js(['docs' => $docData, 'storeUrl' => route('audit-bank.documents.store', $spt)]))" class="ams-aa3d ams-list3d space-y-6">
        @php
            $tiles = [
                ['Nomor SPT', $spt->nomor_surat, 'fa-hashtag', 'aa-tone-slate'],
                ['Tahun Audit', $spt->tanggal_surat?->year ?? '-', 'fa-calendar', 'aa-tone-amber'],
                ['Periode Audit', $period, 'fa-calendar-days', 'aa-tone-orange'],
                ['Group Divisi', $spt->department?->name ?? '-', 'fa-building', 'aa-tone-blue'],
                ['Penanggungjawab', $spt->penanggungjawab?->name ?? '-', 'fa-user-tie', 'aa-tone-violet'],
                ['Penyelia', $spt->penyelia?->name ?? '-', 'fa-user-check', 'aa-tone-teal'],
                ['Ketua Tim', $spt->ketuaTim?->name ?? '-', 'fa-user-shield', 'aa-tone-brand'],
                ['Anggota Tim', $spt->anggotaTim->pluck('name')->join(', ') ?: '-', 'fa-users', 'aa-tone-sky'],
            ];
            $statusDot = ['Completed' => 'bg-emerald-500', 'Approved' => 'bg-sky-500', 'Arsip' => 'bg-gray-400'][$statusLabel];
            $ringLength = 2 * M_PI * 44;
            $ringPercent = max(0, min(100, (float) $percent));
            $availableCount = collect($completeness['items'])->filter()->count();
        @endphp

        <!-- Informasi SPT + kelengkapan -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 aa-card p-5" x-data="{ editing: false }">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5">
                        <span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-file-signature"></i></span> Informasi SPT
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-bold {{ $statusClass }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDot }} {{ $statusLabel === 'Approved' ? 'aa-live-dot' : '' }}"></span>{{ $statusLabel }}</span>
                    </h3>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <a href="{{ route('spt.show', $spt) }}" class="aa-act"><i class="fa-regular fa-file-lines"></i> Lihat SPT</a>
                        @if ($canEditSpt)
                            <a href="{{ route('spt.edit', $spt) }}" class="aa-act"><i class="fa-solid fa-pen"></i> Ubah SPT</a>
                        @endif
                        @if ($canManageSpt)
                            <form method="POST" action="{{ route($archived ? 'audit-bank.restore' : 'audit-bank.archive', $spt) }}"
                                data-confirm="{{ $archived ? 'Pulihkan SPT ini dari arsip?' : 'Arsipkan SPT ini di Audit Bank? Dokumen tetap tersimpan dan dapat dilihat.' }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="aa-act">
                                    <i class="fa-solid {{ $archived ? 'fa-box-open' : 'fa-box-archive' }}"></i> {{ $archived ? 'Pulihkan SPT' : 'Arsipkan SPT' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row gap-5">
                    <div class="flex-1 min-w-0 space-y-3">
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-sm">
                            @foreach ($tiles as $index => [$label, $value, $icon, $tone])
                                <div class="bank-tile" style="animation-delay: {{ 80 + $index * 40 }}ms">
                                    <span class="aa-icon aa-icon-sm {{ $tone }}"><i class="fa-solid {{ $icon }}"></i></span>
                                    <div class="min-w-0">
                                        <dt class="text-[10.5px] font-semibold text-gray-400">{{ $label }}</dt>
                                        <dd class="font-semibold leading-snug {{ $label === 'Nomor SPT' ? 'font-mono text-citilinkDarkGreen text-[12px] break-all' : 'text-gray-900' }}">{{ $value }}</dd>
                                    </div>
                                </div>
                            @endforeach
                        </dl>
                        <div class="bank-well">
                            <p class="text-[10.5px] font-semibold text-gray-400 flex items-center gap-2">
                                <i class="fa-solid fa-align-left"></i> Deskripsi
                                @if ($canManageSpt)
                                    <button type="button" x-show="!editing" @click="editing = true" class="text-citilinkDarkGreen font-bold hover:underline">Ubah</button>
                                @endif
                            </p>
                            <p x-show="!editing" class="mt-1 text-sm whitespace-pre-line {{ $profile?->description ? 'text-gray-700' : 'text-gray-400 italic' }}">{{ $profile?->description ?: 'Belum ada deskripsi.' }}</p>
                            @if ($canManageSpt)
                                <form x-show="editing" x-cloak method="POST" action="{{ route('audit-bank.update', $spt) }}" class="mt-1 space-y-2">
                                    @csrf @method('PATCH')
                                    <textarea name="description" rows="3" maxlength="3000" class="w-full border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen" placeholder="Ringkasan ruang lingkup / catatan audit...">{{ old('description', $profile?->description) }}</textarea>
                                    <div class="flex gap-2">
                                        <button type="submit" class="aa-act aa-act-primary">Simpan</button>
                                        <button type="button" @click="editing = false" class="aa-act">Batal</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    </div>

                    <!-- Thumbnail halaman pertama SPT bertanda tangan (menu SPT); klik → popup -->
                    <aside class="shrink-0 sm:w-40 flex flex-col items-center">
                        @if ($signedFile)
                            {{-- PDF: halaman 1 digambar ke canvas oleh pdf.js (utuh, tanpa latar penampil PDF browser) --}}
                            <div class="w-40 bank-paper" x-data="{ state: @js($signedFile['kind'] === 'pdf' ? 'loading' : 'ready') }"
                                @if ($signedFile['kind'] === 'pdf')
                                    x-init="window.amsPdfFirstPage($refs.page, @js($signedFile['url'])).then(() => state = 'ready').catch(() => state = 'error')"
                                @endif>
                                <button type="button" @click="window.kkpOpenFile(@js($signedFile))"
                                    class="group relative block w-full rounded-md bg-white ring-1 ring-gray-200 hover:ring-2 hover:ring-citilinkGreen focus:outline-none focus:ring-2 focus:ring-citilinkGreen overflow-hidden transition"
                                    title="Buka SPT bertanda tangan" aria-label="Buka SPT bertanda tangan">
                                    @if ($signedFile['kind'] === 'pdf')
                                        <canvas x-ref="page" x-show="state === 'ready'" class="block w-full h-auto"></canvas>
                                        <span x-show="state !== 'ready'" class="flex w-full aspect-[210/297] flex-col items-center justify-center gap-2 bg-gray-50 text-gray-400">
                                            <i class="fa-solid text-xl" :class="state === 'loading' ? 'fa-spinner fa-spin' : 'fa-file-pdf'"></i>
                                            <span class="text-[10px]" x-text="state === 'loading' ? 'Memuat pratinjau…' : 'Klik untuk membuka SPT'"></span>
                                        </span>
                                    @else
                                        <img src="{{ $signedFile['url'] }}" alt="Halaman pertama SPT" loading="lazy" class="block w-full h-auto">
                                    @endif
                                    <span class="absolute inset-0 flex items-end justify-center pb-2 bg-black/0 group-hover:bg-black/20 transition">
                                        <span class="px-2 py-1 rounded-md bg-citilinkDarkGreen text-white text-[10px] font-bold inline-flex items-center gap-1 opacity-0 group-hover:opacity-100 group-focus:opacity-100 transition">
                                            <i class="fa-solid fa-up-right-and-down-left-from-center"></i> Perbesar
                                        </span>
                                    </span>
                                </button>
                            </div>
                            <p class="mt-2.5 w-40 text-[10px] text-gray-500 leading-tight text-center">
                                <i class="fa-solid fa-signature mr-1 text-citilinkDarkGreen"></i>SPT bertanda tangan{{ $signedFile['uploaded_at'] ? ' · '.$signedFile['uploaded_at'] : '' }}
                            </p>
                        @else
                            <div class="w-40 aspect-[210/297] rounded-lg border-2 border-dashed border-gray-300 bg-gray-50/70 flex flex-col items-center justify-center text-center px-3 text-gray-400">
                                <i class="fa-regular fa-file-lines text-2xl mb-2"></i>
                                <p class="text-[10px] leading-tight">SPT bertanda tangan belum diunggah di menu SPT.</p>
                            </div>
                        @endif
                    </aside>
                </div>
            </div>

            <!-- Kelengkapan dokumen: kartu cincin hijau -->
            <div class="aa-card aa-hero p-5 flex flex-col" style="animation-delay: 120ms">
                <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80"><i class="fa-solid fa-list-check mr-1"></i> Kelengkapan Dokumen</p>
                <div class="mt-3 flex items-center gap-4">
                    <div class="aa-ring" x-data="{ shown: 0 }" x-init="requestAnimationFrame(() => shown = {{ $ringPercent }})">
                        <svg width="104" height="104" viewBox="0 0 104 104" class="-rotate-90" aria-hidden="true">
                            <circle cx="52" cy="52" r="44" fill="none" stroke-width="10" class="aa-ring-track" />
                            <circle cx="52" cy="52" r="44" fill="none" stroke-width="10" class="aa-ring-bar"
                                stroke-dasharray="{{ $ringLength }}" stroke-dashoffset="{{ $ringLength }}"
                                x-bind:stroke-dashoffset="{{ $ringLength }} * (1 - shown / 100)" />
                        </svg>
                        <span class="aa-ring-label flex-col leading-none">
                            <span class="text-xl"><span data-countup="{{ $availableCount }}">{{ $availableCount }}</span><small class="text-white/70">/{{ count($completeness['items']) }}</small></span>
                            <span class="mt-1 text-[9px] font-bold uppercase tracking-wider text-white/70">dokumen</span>
                        </span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-4xl font-black tabular-nums leading-none">{{ number_format($percent, 2, ',', '.') }}<small class="text-lg">%</small></p>
                        <p class="text-xs text-white/85 mt-1.5">{{ $completeness['label'] }}</p>
                        @if ($percent >= 100)
                            <span class="mt-2 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-lime-300 text-emerald-950 text-[10px] font-black"><i class="fa-solid fa-trophy"></i> Lengkap</span>
                        @endif
                    </div>
                </div>
                <ul class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-1.5 text-xs">
                    @forelse ($completeness['items'] as $name => $available)
                        <li class="bank-check {{ $available ? 'is-ok' : '' }}" title="{{ $name }} {{ $available ? 'tersedia' : 'belum tersedia' }}">
                            <i class="fa-solid {{ $available ? 'fa-circle-check' : 'fa-circle-xmark' }}"></i>
                            <span class="font-bold truncate">{{ $name }}</span>
                            <span class="ml-auto text-[10px] opacity-80 whitespace-nowrap">{{ $available ? 'Tersedia' : 'Belum tersedia' }}</span>
                        </li>
                    @empty
                        <li class="text-white/70">Belum ada kategori wajib.</li>
                    @endforelse
                </ul>
                <p class="mt-auto pt-3 text-[10px] text-white/65">Dihitung otomatis dari dokumen yang ada di menu KKP, DTS, LHP, MTL, dan BATL untuk SPT ini (kategori wajib).</p>
            </div>
        </div>

        <!-- Dokumen audit: terhubung otomatis dari menu asalnya (tidak diunggah ulang) -->
        <section>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <h2 class="font-bold text-gray-800 text-sm flex items-center gap-2.5 uppercase tracking-wide"><span class="aa-icon aa-icon-sm aa-tone-deep"><i class="fa-solid fa-folder-tree"></i></span> Dokumen Audit</h2>
                <p class="text-[11px] text-gray-400"><i class="fa-solid fa-link mr-1"></i>Terhubung otomatis dari menu KKP, DTS, LHP, MTL, dan BATL SPT ini</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach ($auditCategories as $category)
                    @php
                        $items = $linked[$category->code] ?? [];
                        $available = count($items) > 0;
                        $locked = in_array($category->code, $restricted, true);
                        $menu = AuditBank::CATEGORY_MENUS[$category->code] ?? null;
                    @endphp
                    <div class="aa-card bank-doc {{ $available ? 'is-available' : '' }} p-4 flex flex-col" style="animation-delay: {{ 160 + $loop->index * 60 }}ms">
                        <div class="flex items-start gap-3">
                            <span class="aa-icon {{ ! $locked && $available ? 'aa-tone-brand' : 'aa-tone-slate' }}">
                                <i class="fa-solid {{ $locked ? 'fa-lock' : ($icons[$category->code] ?? 'fa-file') }}"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-base font-black text-gray-900">{{ $category->name }}</p>
                                    <span class="aa-pill inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold whitespace-nowrap {{ ! $locked && $available ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">
                                        @if ($locked)<i class="fa-solid fa-lock"></i>Terbatas @else<span class="w-1.5 h-1.5 rounded-full {{ $available ? 'bg-emerald-500' : 'bg-gray-400' }}"></span>{{ $available ? 'Tersedia · '.count($items) : 'Belum tersedia' }}@endif
                                    </span>
                                </div>
                                <p class="text-[11px] text-gray-500">{{ $category->description }}@unless ($category->is_required) · <span class="italic">opsional</span>@endunless</p>
                            </div>
                        </div>

                        <div class="mt-3 flex-1">
                            @if ($available)
                                <ul class="space-y-1.5 max-h-60 overflow-y-auto pr-1">
                                    @foreach ($items as $item)
                                        <li class="bank-item">
                                            <div class="min-w-0 flex-1">
                                                @if ($item['code'])
                                                    <p class="aa-id text-[10.5px] break-all">{{ $item['code'] }}</p>
                                                @endif
                                                <p class="mt-1 text-xs font-semibold text-gray-900 leading-snug line-clamp-2" title="{{ $item['title'] }}">{{ $item['title'] }}</p>
                                                <p class="text-[10px] text-gray-500 mt-1">
                                                    <span class="px-1.5 py-0.5 rounded bg-white border border-gray-200 text-gray-600 font-semibold">{{ $item['status'] }}</span>
                                                    @if ($item['date']) <span class="ml-1"><i class="fa-regular fa-clock mr-0.5"></i>{{ $item['date'] }}</span> @endif
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <a href="{{ $item['url'] }}" class="aa-act aa-act-primary" title="Buka dokumen di menu {{ $menu['label'] ?? '' }}"><i class="fa-regular fa-eye text-[10px]"></i> VIEW</a>
                                                @if ($item['print'])
                                                    <a href="{{ $item['print'] }}" target="_blank" rel="noopener" class="aa-act !px-2" title="Cetak / simpan sebagai PDF">
                                                        <i class="fa-solid fa-print text-[11px]"></i>
                                                    </a>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <div class="bank-empty h-full">
                                    <i class="fa-solid {{ $locked ? 'fa-user-lock' : 'fa-inbox' }}"></i>
                                    <p>
                                        @if ($locked)
                                            Hanya dapat dibuka oleh nama yang ada di SPT ini (Penanggungjawab, Penyelia, Ketua Tim, dan Anggota Tim).
                                        @elseif ($category->code === 'EXSUM')
                                            Executive Summary tersedia setelah LHP SPT ini disetujui Penanggungjawab.
                                        @else
                                            Belum ada dokumen {{ $category->name }} untuk SPT ini di menu {{ $menu['label'] ?? $category->name }}.
                                        @endif
                                    </p>
                                </div>
                            @endif
                        </div>

                        @if ($menu && ! $locked)
                            <div class="mt-3 pt-3 border-t border-gray-100">
                                <a href="{{ route($menu['route']) }}" class="bank-menu-link">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Buka menu {{ $menu['label'] }}
                                </a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <!-- Data Pendukung -->
        <section>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <h2 class="font-bold text-gray-800 text-sm flex items-center gap-2.5 uppercase tracking-wide"><span class="aa-icon aa-icon-sm aa-tone-sky"><i class="fa-solid fa-paperclip"></i></span> Data Pendukung</h2>
                <p class="text-[11px] text-gray-400">Dokumen referensi yang digunakan dalam audit (SOP, Manual, dll.)</p>
            </div>
            <div class="space-y-4">
                @forelse ($supportingCategories as $category)
                    @php $items = $documents->get($category->id, collect()); @endphp
                    <div class="aa-card overflow-hidden" style="animation-delay: {{ 200 + $loop->index * 60 }}ms">
                        <div class="aa-table-head flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="aa-icon aa-icon-sm {{ $items->isEmpty() ? 'aa-tone-slate' : 'aa-tone-sky' }}"><i class="fa-solid {{ $icons[$category->code] ?? 'fa-folder' }}"></i></span>
                                <p class="font-black text-gray-900">{{ $category->name }}</p>
                                <span class="min-w-[1.4rem] px-1.5 py-0.5 rounded-full text-center text-[10px] font-bold {{ $items->isEmpty() ? 'bg-gray-100 text-gray-500' : 'bg-gradient-to-br from-emerald-500 to-citilinkDarkGreen text-white' }}">{{ $items->count() }}</span>
                                @if ($category->description)
                                    <span class="text-[11px] text-gray-400 hidden sm:inline truncate">{{ $category->description }}</span>
                                @endif
                            </div>
                            @if ($canManage)
                                <button type="button" @click="openUpload({{ $category->id }}, @js($category->name), '')" class="aa-act aa-act-primary">
                                    <i class="fa-solid fa-cloud-arrow-up"></i> UPLOAD
                                </button>
                            @endif
                        </div>
                        @if ($items->isEmpty())
                            <p class="px-4 py-5 text-xs text-gray-400 flex items-center gap-2"><i class="fa-regular fa-folder-open"></i> Belum ada dokumen {{ $category->name }}.</p>
                        @else
                            <ol class="divide-y divide-gray-100">
                                @foreach ($items as $document)
                                    <li class="aa-row px-4 py-3 flex flex-wrap items-start gap-4" style="--i: {{ $loop->index }}">
                                        <span class="bank-no">{{ $loop->iteration }}</span>
                                        <div class="flex-1 min-w-[16rem]">
                                            @include('audit-bank.partials.document-info', ['document' => $document])
                                        </div>
                                        @include('audit-bank.partials.document-actions', ['document' => $document])
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-gray-400">Belum ada kategori Data Pendukung yang aktif.</p>
                @endforelse
            </div>
        </section>

        <!-- Dokumen diarsipkan -->
        @if ($archivedDocuments->isNotEmpty())
            <section>
                <details class="aa-card overflow-hidden group">
                    <summary class="cursor-pointer px-4 py-3 text-sm font-black text-gray-900 uppercase tracking-wide flex items-center gap-2.5">
                        <span class="aa-icon aa-icon-sm aa-tone-slate"><i class="fa-solid fa-box-archive"></i></span> Dokumen Diarsipkan ({{ $archivedDocuments->count() }})
                        <i class="fa-solid fa-chevron-down text-[10px] text-gray-400 ml-auto transition-transform group-open:rotate-180"></i>
                    </summary>
                    <ul class="divide-y divide-gray-100 border-t border-gray-100">
                        @foreach ($archivedDocuments as $document)
                            <li class="px-4 py-3 flex flex-wrap items-center gap-3 text-xs">
                                <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold">{{ $document->category->name }}</span>
                                <span class="font-semibold text-gray-900 flex-1 min-w-[12rem]">{{ $document->title }}</span>
                                <span class="text-gray-400">Diarsipkan {{ $document->archived_at->translatedFormat('d M Y') }}{{ $document->archiver ? ' · '.$document->archiver->name : '' }}</span>
                                <button type="button" @click="openHistory({{ $document->id }})" class="aa-act">
                                    <i class="fa-solid fa-clock-rotate-left"></i> Versi
                                </button>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('audit-bank.documents.restore', $document) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="aa-act !text-citilinkDarkGreen">
                                            <i class="fa-solid fa-box-open"></i> Pulihkan
                                        </button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            </section>
        @endif

        <!-- Activity log -->
        <section x-data="amsRowTable()" class="aa-card overflow-hidden" style="animation-delay: 260ms">
            <div class="aa-table-head p-4 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-bold text-gray-800 text-sm flex items-center gap-2.5 uppercase tracking-wide"><span class="aa-icon aa-icon-sm aa-tone-violet"><i class="fa-solid fa-clock-rotate-left"></i></span> Activity Log</h2>
                <div class="relative w-full sm:w-72">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="search" x-model="search" placeholder="Cari aktivitas..." class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="aa-table w-full text-left text-[13px] border-collapse">
                    <thead>
                        <tr class="border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <th class="py-3 px-4 whitespace-nowrap">Waktu</th>
                            <th class="py-3 px-3">Pengguna</th>
                            <th class="py-3 px-3">Aktivitas</th>
                            <th class="py-3 px-3">Dokumen</th>
                            <th class="py-3 px-3">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100" data-pager-rows>
                        @forelse ($logs as $log)
                            @php
                                $c = $log->changes ?? [];
                                $initials = collect(explode(' ', trim($log->user?->name ?? '-')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
                            @endphp
                            <tr>
                                <td class="py-2.5 px-4 text-xs text-gray-500 whitespace-nowrap tabular-nums"><i class="fa-regular fa-clock mr-1 text-gray-300"></i>{{ $log->timestamp?->translatedFormat('d M Y H:i') }}</td>
                                <td class="py-2.5 px-3 text-gray-800 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-2">
                                        <span class="bank-avatar">{{ $initials ?: '-' }}</span>{{ $log->user?->name ?? '-' }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 font-semibold text-gray-900">{{ AuditBank::actionLabel($log->action) }}</td>
                                <td class="py-2.5 px-3 text-gray-700">{{ $c['document'] ?? ($c['nomor'] ?? '-') }}</td>
                                <td class="py-2.5 px-3 text-xs text-gray-500">
                                    @if (isset($c['version']))
                                        {{ $c['version'] }} · {{ $c['file'] ?? '' }}
                                    @elseif (isset($c['field']))
                                        {{ $c['field'] }}: {{ \Illuminate\Support\Str::limit((string) ($c['from'] ?? '-'), 60) }} → {{ \Illuminate\Support\Str::limit((string) ($c['to'] ?? '-'), 60) }}
                                    @elseif (isset($c['fields']))
                                        {{ $c['fields'] }}
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip>
                                <td colspan="5" class="py-10 text-center text-gray-400 text-sm">Belum ada aktivitas.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-table-pager items="matches" label="aktivitas" />
        </section>

        @include('audit-bank.partials.modals')
    </div>

    @include('working-papers.partials.file-viewer')

    <script>
        window.auditBankDetail = function (config) {
            return {
                docs: config.docs,
                storeUrl: config.storeUrl,
                upload: { categoryId: null, category: '', title: '' },
                current: null,

                doc(id) {
                    return this.docs[id] || null;
                },

                activeVersion(id) {
                    return (this.doc(id)?.versions || []).find(v => v.active) || null;
                },

                view(id) {
                    const version = this.activeVersion(id);
                    if (version) window.kkpOpenFile(version.viewer);
                },

                openUpload(categoryId, category, title) {
                    this.upload = { categoryId, category, title };
                    this.$dispatch('open-modal', 'bank-upload');
                },

                openReplace(id) {
                    this.current = this.doc(id);
                    this.$dispatch('open-modal', 'bank-replace');
                },

                openMove(id) {
                    this.current = this.doc(id);
                    this.$dispatch('open-modal', 'bank-move');
                },

                openEdit(id) {
                    this.current = this.doc(id);
                    this.$dispatch('open-modal', 'bank-edit');
                },

                openHistory(id) {
                    this.current = this.doc(id);
                    this.$dispatch('open-modal', 'bank-history');
                },
            };
        };
    </script>
</x-app-layout>
