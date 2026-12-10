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

    <div x-data="auditBankDetail(@js(['docs' => $docData, 'storeUrl' => route('audit-bank.documents.store', $spt)]))" class="space-y-6">
        <!-- Informasi SPT + kelengkapan -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-5" x-data="{ editing: false }">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Informasi SPT</p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <a href="{{ route('spt.show', $spt) }}" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg inline-flex items-center gap-1.5">
                            <i class="fa-regular fa-file-lines"></i> Lihat SPT
                        </a>
                        @if ($canEditSpt)
                            <a href="{{ route('spt.edit', $spt) }}" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-pen"></i> Ubah SPT
                            </a>
                        @endif
                        @if ($canManageSpt)
                            <form method="POST" action="{{ route($archived ? 'audit-bank.restore' : 'audit-bank.archive', $spt) }}"
                                data-confirm="{{ $archived ? 'Pulihkan SPT ini dari arsip?' : 'Arsipkan SPT ini di Audit Bank? Dokumen tetap tersimpan dan dapat dilihat.' }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg inline-flex items-center gap-1.5">
                                    <i class="fa-solid {{ $archived ? 'fa-box-open' : 'fa-box-archive' }}"></i> {{ $archived ? 'Pulihkan SPT' : 'Arsipkan SPT' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row gap-5">
                <dl class="flex-1 min-w-0 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm content-start">
                    @foreach ([
                        'Nomor SPT' => $spt->nomor_surat,
                        'Tahun Audit' => $spt->tanggal_surat?->year ?? '-',
                        'Periode Audit' => $period,
                        'Group Divisi' => $spt->department?->name ?? '-',
                        'Penanggungjawab' => $spt->penanggungjawab?->name ?? '-',
                        'Penyelia' => $spt->penyelia?->name ?? '-',
                        'Ketua Tim' => $spt->ketuaTim?->name ?? '-',
                        'Anggota Tim' => $spt->anggotaTim->pluck('name')->join(', ') ?: '-',
                    ] as $label => $value)
                        <div>
                            <dt class="text-[11px] text-gray-400">{{ $label }}</dt>
                            <dd class="text-gray-900 font-semibold {{ $label === 'Nomor SPT' ? 'font-mono text-citilinkDarkGreen text-[13px]' : '' }}">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div>
                        <dt class="text-[11px] text-gray-400">Status</dt>
                        <dd><span class="inline-flex px-2 py-0.5 rounded-md border text-[11px] font-bold {{ $statusClass }}">{{ $statusLabel }}</span></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-[11px] text-gray-400 flex items-center gap-2">
                            Deskripsi
                            @if ($canManageSpt)
                                <button type="button" x-show="!editing" @click="editing = true" class="text-citilinkDarkGreen font-bold hover:underline">Ubah</button>
                            @endif
                        </dt>
                        <dd x-show="!editing" class="text-gray-700 whitespace-pre-line">{{ $profile?->description ?: 'Belum ada deskripsi.' }}</dd>
                        @if ($canManageSpt)
                            <form x-show="editing" x-cloak method="POST" action="{{ route('audit-bank.update', $spt) }}" class="mt-1 space-y-2">
                                @csrf @method('PATCH')
                                <textarea name="description" rows="3" maxlength="3000" class="w-full border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen" placeholder="Ringkasan ruang lingkup / catatan audit...">{{ old('description', $profile?->description) }}</textarea>
                                <div class="flex gap-2">
                                    <button type="submit" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg">Simpan</button>
                                    <button type="button" @click="editing = false" class="px-3 py-1.5 bg-white border border-gray-200 text-gray-700 text-xs font-semibold rounded-lg">Batal</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </dl>

                <!-- Thumbnail halaman pertama SPT bertanda tangan (menu SPT); klik → popup -->
                <aside class="shrink-0 sm:w-40 flex flex-col items-end">
                    @if ($signedFile)
                        {{-- PDF: halaman 1 digambar ke canvas oleh pdf.js (utuh, tanpa latar penampil PDF browser) --}}
                        <div class="w-40" x-data="{ state: @js($signedFile['kind'] === 'pdf' ? 'loading' : 'ready') }"
                            @if ($signedFile['kind'] === 'pdf')
                                x-init="window.amsPdfFirstPage($refs.page, @js($signedFile['url'])).then(() => state = 'ready').catch(() => state = 'error')"
                            @endif>
                            <button type="button" @click="window.kkpOpenFile(@js($signedFile))"
                                class="group relative block w-full rounded-md bg-white ring-1 ring-gray-200 shadow-md hover:shadow-lg hover:ring-2 hover:ring-citilinkGreen focus:outline-none focus:ring-2 focus:ring-citilinkGreen overflow-hidden transition"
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
                        <p class="mt-2 w-40 text-[10px] text-gray-500 leading-tight text-center">
                            SPT bertanda tangan{{ $signedFile['uploaded_at'] ? ' · '.$signedFile['uploaded_at'] : '' }}
                        </p>
                    @else
                        <div class="w-40 aspect-[210/297] rounded-md border border-dashed border-gray-300 bg-gray-50 flex flex-col items-center justify-center text-center px-3 text-gray-400">
                            <i class="fa-regular fa-file-lines text-2xl mb-2"></i>
                            <p class="text-[10px] leading-tight">SPT bertanda tangan belum diunggah di menu SPT.</p>
                        </div>
                    @endif
                </aside>
                </div>
            </div>

            <!-- Kelengkapan dokumen -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-3">Kelengkapan Dokumen</p>
                <div class="flex items-end gap-2">
                    <p class="text-4xl font-black tabular-nums {{ $percent >= 100 ? 'text-emerald-600' : ($percent >= 50 ? 'text-amber-600' : 'text-red-600') }}">{{ number_format($percent, 2, ',', '.') }}%</p>
                </div>
                <p class="text-xs text-gray-600 mt-1">{{ $completeness['label'] }}</p>
                <div class="mt-3 h-2.5 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full {{ $percent >= 100 ? 'bg-emerald-500' : ($percent >= 50 ? 'bg-amber-400' : 'bg-red-400') }}" style="width: {{ $percent }}%"></div>
                </div>
                <ul class="mt-4 space-y-1.5 text-xs">
                    @forelse ($completeness['items'] as $name => $available)
                        <li class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-gray-800">{{ $name }}</span>
                            <span class="inline-flex items-center gap-1 font-bold {{ $available ? 'text-emerald-700' : 'text-gray-400' }}">
                                <i class="fa-solid {{ $available ? 'fa-circle-check' : 'fa-circle-xmark' }}"></i> {{ $available ? 'Tersedia' : 'Belum tersedia' }}
                            </span>
                        </li>
                    @empty
                        <li class="text-gray-400">Belum ada kategori wajib.</li>
                    @endforelse
                </ul>
                <p class="mt-3 text-[10px] text-gray-400">Dihitung otomatis dari dokumen yang ada di menu KKP, DTS, LHP, MTL, dan BATL untuk SPT ini (kategori wajib).</p>
            </div>
        </div>

        <!-- Dokumen audit: terhubung otomatis dari menu asalnya (tidak diunggah ulang) -->
        <section>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <h2 class="text-sm font-black text-gray-900 uppercase tracking-wide">Dokumen Audit</h2>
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
                    <div class="bg-white rounded-xl border border-gray-200 border-t-4 {{ $available ? 'border-t-citilinkDarkGreen' : 'border-t-gray-300' }} shadow-sm p-4 flex flex-col">
                        <div class="flex items-start gap-3">
                            <span class="w-10 h-10 shrink-0 rounded-lg border flex items-center justify-center {{ $available ? 'bg-emerald-50 border-emerald-100 text-citilinkDarkGreen' : 'bg-gray-50 border-gray-200 text-gray-400' }}">
                                <i class="fa-solid {{ $icons[$category->code] ?? 'fa-file' }} text-sm"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-base font-black text-gray-900">{{ $category->name }}</p>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold whitespace-nowrap {{ $available ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">
                                        @if ($locked)<i class="fa-solid fa-lock mr-1"></i>Terbatas @else{{ $available ? 'Tersedia · '.count($items) : 'Belum tersedia' }}@endif
                                    </span>
                                </div>
                                <p class="text-[11px] text-gray-500">{{ $category->description }}@unless ($category->is_required) · <span class="italic">opsional</span>@endunless</p>
                            </div>
                        </div>

                        <div class="mt-3 flex-1">
                            @if ($available)
                                <ul class="divide-y divide-gray-100 max-h-56 overflow-y-auto pr-1">
                                    @foreach ($items as $item)
                                        <li class="py-2 flex items-start gap-2">
                                            <div class="min-w-0 flex-1">
                                                @if ($item['code'])
                                                    <p class="font-mono text-[11px] font-bold text-citilinkDarkGreen break-all">{{ $item['code'] }}</p>
                                                @endif
                                                <p class="text-xs font-semibold text-gray-900 leading-snug line-clamp-2" title="{{ $item['title'] }}">{{ $item['title'] }}</p>
                                                <p class="text-[10px] text-gray-500 mt-0.5">
                                                    <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-semibold">{{ $item['status'] }}</span>
                                                    @if ($item['date']) · {{ $item['date'] }} @endif
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <a href="{{ $item['url'] }}" class="px-2.5 py-1 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-[11px] font-bold rounded-lg" title="Buka dokumen di menu {{ $menu['label'] ?? '' }}">VIEW</a>
                                                @if ($item['print'])
                                                    <a href="{{ $item['print'] }}" target="_blank" rel="noopener" class="w-7 h-7 inline-flex items-center justify-center bg-white border border-gray-200 hover:border-citilinkGreen text-gray-600 rounded-lg" title="Cetak / simpan sebagai PDF">
                                                        <i class="fa-solid fa-print text-[11px]"></i>
                                                    </a>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="text-xs text-gray-400 py-3">
                                    @if ($locked)
                                        Hanya dapat dibuka oleh nama yang ada di SPT ini (Penanggungjawab, Penyelia, Ketua Tim, dan Anggota Tim).
                                    @elseif ($category->code === 'EXSUM')
                                        Executive Summary tersedia setelah LHP SPT ini disetujui Penanggungjawab.
                                    @else
                                        Belum ada dokumen {{ $category->name }} untuk SPT ini di menu {{ $menu['label'] ?? $category->name }}.
                                    @endif
                                </p>
                            @endif
                        </div>

                        @if ($menu && ! $locked)
                            <div class="mt-3 pt-3 border-t border-gray-100">
                                <a href="{{ route($menu['route']) }}" class="text-[11px] font-semibold text-sky-700 hover:underline">
                                    <i class="fa-solid fa-arrow-up-right-from-square mr-1"></i> Buka menu {{ $menu['label'] }}
                                </a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <!-- Data Pendukung -->
        <section>
            <div class="flex items-center justify-between gap-3 mb-3">
                <h2 class="text-sm font-black text-gray-900 uppercase tracking-wide">Data Pendukung</h2>
                <p class="text-[11px] text-gray-400">Dokumen referensi yang digunakan dalam audit (SOP, Manual, dll.)</p>
            </div>
            <div class="space-y-4">
                @forelse ($supportingCategories as $category)
                    @php $items = $documents->get($category->id, collect()); @endphp
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-gray-100 bg-gray-50/60">
                            <div class="flex items-center gap-2.5">
                                <i class="fa-solid {{ $icons[$category->code] ?? 'fa-folder' }} text-citilinkDarkGreen"></i>
                                <p class="font-black text-gray-900">{{ $category->name }}</p>
                                <span class="px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-500 text-[10px] font-bold">{{ $items->count() }}</span>
                                @if ($category->description)
                                    <span class="text-[11px] text-gray-400 hidden sm:inline">{{ $category->description }}</span>
                                @endif
                            </div>
                            @if ($canManage)
                                <button type="button" @click="openUpload({{ $category->id }}, @js($category->name), '')"
                                    class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                                    <i class="fa-solid fa-cloud-arrow-up"></i> UPLOAD
                                </button>
                            @endif
                        </div>
                        @if ($items->isEmpty())
                            <p class="px-4 py-5 text-xs text-gray-400">Belum ada dokumen {{ $category->name }}.</p>
                        @else
                            <ol class="divide-y divide-gray-100">
                                @foreach ($items as $document)
                                    <li class="px-4 py-3 flex flex-wrap items-start gap-4">
                                        <span class="w-6 text-xs font-bold text-gray-400 tabular-nums pt-0.5">{{ $loop->iteration }}.</span>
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
                <details class="bg-white rounded-xl border border-gray-200 shadow-sm">
                    <summary class="cursor-pointer px-4 py-3 text-sm font-black text-gray-900 uppercase tracking-wide">
                        <i class="fa-solid fa-box-archive mr-1 text-gray-400"></i> Dokumen Diarsipkan ({{ $archivedDocuments->count() }})
                    </summary>
                    <ul class="divide-y divide-gray-100 border-t border-gray-100">
                        @foreach ($archivedDocuments as $document)
                            <li class="px-4 py-3 flex flex-wrap items-center gap-3 text-xs">
                                <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold">{{ $document->category->name }}</span>
                                <span class="font-semibold text-gray-900 flex-1 min-w-[12rem]">{{ $document->title }}</span>
                                <span class="text-gray-400">Diarsipkan {{ $document->archived_at->translatedFormat('d M Y') }}{{ $document->archiver ? ' · '.$document->archiver->name : '' }}</span>
                                <button type="button" @click="openHistory({{ $document->id }})" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 font-semibold rounded-lg">
                                    <i class="fa-solid fa-clock-rotate-left"></i> Versi
                                </button>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('audit-bank.documents.restore', $document) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-citilinkDarkGreen font-bold rounded-lg">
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
        <section x-data="amsRowTable()">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <h2 class="text-sm font-black text-gray-900 uppercase tracking-wide">Activity Log</h2>
                <div class="relative w-full sm:w-64">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="search" x-model="search" placeholder="Cari aktivitas..." class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
                </div>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[13px]">
                        <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-3 px-3 whitespace-nowrap">Waktu</th>
                                <th class="py-3 px-3">Pengguna</th>
                                <th class="py-3 px-3">Aktivitas</th>
                                <th class="py-3 px-3">Dokumen</th>
                                <th class="py-3 px-3">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100" data-pager-rows>
                            @forelse ($logs as $log)
                                @php $c = $log->changes ?? []; @endphp
                                <tr>
                                    <td class="py-2.5 px-3 text-xs text-gray-500 whitespace-nowrap tabular-nums">{{ $log->timestamp?->translatedFormat('d M Y H:i') }}</td>
                                    <td class="py-2.5 px-3 text-gray-800 whitespace-nowrap">{{ $log->user?->name ?? '-' }}</td>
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
            </div>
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
