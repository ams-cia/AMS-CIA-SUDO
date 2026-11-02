@use('App\Models\AuditDocument')
<x-app-layout>
    @php
        $tones = [
            'blue' => ['box' => 'bg-blue-50 border-blue-100 text-blue-600', 'badge' => 'bg-blue-50 text-blue-700'],
            'teal' => ['box' => 'bg-teal-50 border-teal-100 text-teal-600', 'badge' => 'bg-teal-50 text-teal-700'],
            'amber' => ['box' => 'bg-amber-50 border-amber-100 text-amber-600', 'badge' => 'bg-amber-50 text-amber-700'],
            'violet' => ['box' => 'bg-violet-50 border-violet-100 text-violet-600', 'badge' => 'bg-violet-50 text-violet-700'],
            'orange' => ['box' => 'bg-orange-50 border-orange-100 text-orange-600', 'badge' => 'bg-orange-50 text-orange-700'],
            'green' => ['box' => 'bg-green-50 border-green-100 text-green-600', 'badge' => 'bg-green-50 text-green-700'],
            'sky' => ['box' => 'bg-sky-50 border-sky-100 text-sky-600', 'badge' => 'bg-sky-50 text-sky-700'],
            'yellow' => ['box' => 'bg-yellow-50 border-yellow-100 text-yellow-600', 'badge' => 'bg-yellow-50 text-yellow-700'],
            'emerald' => ['box' => 'bg-emerald-50 border-emerald-100 text-emerald-600', 'badge' => 'bg-emerald-50 text-emerald-700'],
        ];
        $categoryStyles = collect(AuditDocument::CATEGORIES)->map(fn ($meta) => $tones[$meta['tone']] + ['icon' => $meta['icon']]);
        $statusClasses = [
            'Final' => 'bg-green-50 text-green-700',
            'Reviewed' => 'bg-blue-50 text-blue-700',
            'In Review' => 'bg-amber-50 text-amber-700',
            'Draft' => 'bg-gray-100 text-gray-600',
        ];
        $statusDots = ['Final' => 'bg-green-600', 'Reviewed' => 'bg-blue-600', 'In Review' => 'bg-amber-500', 'Draft' => 'bg-gray-400'];
    @endphp

    <x-feature-banner
        badge="REPOSITORI DOKUMEN"
        icon="fa-regular fa-file-lines"
        title="Audit Documents"
        description="Repositori terpusat seluruh dokumen audit — dokumen dari modul Annual Audit, SPT, Risk Assessment, Kertas Kerja Pemeriksaan, DTS, LHP, dan tindak lanjut tampil otomatis, ditambah dokumen yang diunggah."
    >
        @can('manage-data')
            <x-slot name="actions">
                <a href="{{ route('documents.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Upload Document
                </a>
            </x-slot>
        @endcan
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="documentGrid(@js(['docs' => $documents, 'category' => $selectedCategory]))" class="space-y-5">
        <!-- Tab kategori -->
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['All' => $documents->count()] + $categoryCounts->all() as $category => $count)
                <button type="button" @click="category = @js($category)"
                    class="px-3 py-2 rounded-lg text-[13px] font-semibold border transition inline-flex items-center gap-2"
                    :class="category === @js($category) ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                    {{ $category }}
                    <span class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                        :class="category === @js($category) ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-500'">{{ $count }}</span>
                </button>
            @endforeach
        </div>

        <!-- Pencarian -->
        <div class="relative max-w-sm">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="search" x-model="search" placeholder="Search documents..."
                class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
        </div>

        <!-- Kartu dokumen -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 gap-4">
            <template x-for="doc in filtered" :key="doc.key">
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex flex-col hover:shadow-md transition">
                    <div class="flex items-start gap-3">
                        <span class="w-10 h-10 shrink-0 rounded-lg border flex items-center justify-center" :class="styles[doc.category].box">
                            <i class="fa-solid text-sm" :class="styles[doc.category].icon"></i>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[13px] font-bold text-gray-900 leading-snug line-clamp-2" :title="doc.title" x-text="doc.title"></p>
                            <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-bold" :class="styles[doc.category].badge" x-text="doc.category"></span>
                        </div>
                    </div>

                    <dl class="mt-3 space-y-1 text-[11px] flex-1">
                        <div class="flex justify-between gap-3"><dt class="text-gray-400 shrink-0">Related Audit</dt><dd class="text-gray-800 font-medium text-right truncate" :title="doc.related" x-text="doc.related"></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-400 shrink-0">Uploaded By</dt><dd class="text-gray-800 font-medium text-right truncate" :title="doc.by" x-text="doc.by"></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-400 shrink-0">Date</dt><dd class="text-gray-800 font-medium text-right" x-text="doc.date"></dd></div>
                    </dl>

                    <div class="mt-3 pt-3 border-t border-gray-100 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold" :class="statusClasses[doc.status]">
                                <span class="w-1.5 h-1.5 rounded-full" :class="statusDots[doc.status]"></span><span x-text="doc.status"></span>
                            </span>
                            <p class="text-[9px] text-gray-400 mt-1 truncate" :title="doc.source === 'Upload' ? 'Dokumen unggahan' : 'Otomatis dari modul ' + doc.source">
                                <i class="fa-solid" :class="doc.source === 'Upload' ? 'fa-cloud-arrow-up' : 'fa-link'"></i>
                                <span x-text="doc.source === 'Upload' ? (doc.code + (doc.file ? ' · ' + doc.file : '')) : doc.source"></span>
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <a :href="doc.url" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">View</a>
                            <template x-if="doc.download">
                                <a :href="doc.download" target="_blank" title="Download / cetak" class="w-8 h-8 inline-flex items-center justify-center bg-white border border-gray-200 hover:border-citilinkGreen text-citilinkDarkGreen text-xs rounded-lg transition">
                                    <i class="fa-solid fa-arrow-down"></i>
                                </a>
                            </template>
                            <template x-if="!doc.download">
                                <span title="Tidak ada file untuk diunduh" class="w-8 h-8 inline-flex items-center justify-center border border-gray-100 text-gray-300 text-xs rounded-lg"><i class="fa-solid fa-arrow-down"></i></span>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <template x-if="filtered.length === 0">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center text-gray-400 text-sm">
                <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                <span x-text="docs.length ? 'Tidak ada dokumen yang cocok dengan filter.' : @js(auth()->user()->can('manage-data') ? 'Belum ada dokumen. Klik Upload Document untuk menambahkan.' : 'Belum ada dokumen.')"></span>
            </div>
        </template>
    </div>

    <script>
        window.documentGrid = function (config) {
            return {
                docs: config.docs,
                category: config.category || 'All',
                search: '',
                styles: @js($categoryStyles),
                statusClasses: @js($statusClasses),
                statusDots: @js($statusDots),

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.docs.filter(doc =>
                        (this.category === 'All' || doc.category === this.category) &&
                        (!q || [doc.title, doc.code, doc.category, doc.related, doc.by, doc.status, doc.source]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
