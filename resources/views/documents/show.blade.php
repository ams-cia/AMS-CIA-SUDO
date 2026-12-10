@use('App\Models\AuditDocument')
<x-app-layout>
    @php
        $meta = AuditDocument::CATEGORIES[$document->category] ?? ['icon' => 'fa-file', 'hint' => ''];
        $statusClasses = ['Final' => 'bg-green-50 text-green-700', 'Reviewed' => 'bg-blue-50 text-blue-700', 'In Review' => 'bg-amber-50 text-amber-700', 'Draft' => 'bg-gray-100 text-gray-600'];
        $isLatest = ! $document->superseded_at;
    @endphp

    <x-feature-banner
        :badge="'AUDIT DOCUMENT · ' . $document->doc_code . ' · ' . $document->version"
        :icon="'fa-solid ' . $meta['icon']"
        :title="$document->title"
        :description="$document->category . ' — ' . $meta['hint'] . ' · Related Audit: ' . $document->related_label"
    >
        <x-slot name="actions">
            @if ($document->editor_kind !== 'none')
                <a href="{{ route('documents.open', $document) }}" class="px-4 py-2 bg-white hover:bg-emerald-50 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                    <i class="fa-regular fa-folder-open"></i> {{ $document->canEditContent(auth()->user()) ? 'Buka & Edit' : 'Buka' }}
                </a>
            @endif
            <a href="{{ route('documents.download', $document) }}" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-down"></i> Download
            </a>
            <a href="{{ route('documents.index', ['category' => $document->category]) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @unless ($isLatest)
        <div class="mb-6 bg-amber-50 text-amber-800 p-4 rounded-lg border border-amber-200 text-sm">
            <i class="fa-solid fa-code-branch mr-1"></i> Ini versi lama ({{ $document->version }}). Versi terbaru:
            <a href="{{ route('documents.show', $history->first()) }}" class="font-bold underline">{{ $history->first()->version }}</a>.
        </div>
    @endunless

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <!-- Pratinjau -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
                <p class="text-xs font-bold text-gray-700 truncate"><i class="fa-regular fa-file mr-1.5"></i>{{ $document->file_name }}</p>
                <span class="text-[11px] text-gray-400 whitespace-nowrap">{{ strtoupper($document->extension) }} · {{ $document->size_label }}</span>
            </div>
            @if ($document->isPreviewable())
                @if ($document->extension === 'pdf')
                    <iframe src="{{ route('documents.preview', $document) }}" class="w-full h-[75vh] bg-gray-100" title="Pratinjau {{ $document->file_name }}"></iframe>
                @else
                    <div class="bg-gray-100 p-4 flex justify-center">
                        <img src="{{ route('documents.preview', $document) }}" alt="{{ $document->title }}" class="max-h-[75vh] rounded shadow">
                    </div>
                @endif
            @else
                <div class="py-20 text-center">
                    <i class="fa-regular fa-file-lines text-5xl text-gray-300"></i>
                    <p class="text-sm font-semibold text-gray-700 mt-3">{{ in_array($document->editor_kind, ['sheet', 'word'], true) ? 'File '.strtoupper($document->extension).' dapat dibuka di AMS' : 'Pratinjau tidak tersedia untuk file '.strtoupper($document->extension) }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ in_array($document->editor_kind, ['sheet', 'word'], true) ? 'Klik Buka di bagian atas, atau unduh dokumennya.' : 'Unduh dokumen untuk membukanya.' }}</p>
                    <a href="{{ route('documents.download', $document) }}" class="mt-4 inline-flex px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg items-center gap-2">
                        <i class="fa-solid fa-arrow-down"></i> Download {{ $document->file_name }}
                    </a>
                </div>
            @endif
        </div>

        <aside class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2.5">
                <div class="flex justify-between"><span class="text-xs text-gray-500">Document ID</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $document->doc_code }}</span></div>
                <div class="flex justify-between"><span class="text-xs text-gray-500">Category</span><span class="font-semibold text-gray-800">{{ $document->category }}</span></div>
                <div class="flex justify-between"><span class="text-xs text-gray-500">Status</span><span class="px-1.5 py-0.5 rounded text-[11px] font-bold {{ $statusClasses[$document->status] ?? '' }}">{{ $document->status }}</span></div>
                <div class="flex justify-between"><span class="text-xs text-gray-500">Version</span><span class="font-mono text-gray-800">{{ $document->version }}</span></div>
                <div class="flex justify-between"><span class="text-xs text-gray-500">Date</span><span class="text-gray-800">{{ $document->document_date->toDateString() }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Uploaded By</span><span class="text-gray-800 text-right">{{ $document->uploader->name ?? '-' }}</span></div>
                @if ($document->description)
                    <div class="pt-2.5 border-t border-gray-100">
                        <p class="text-xs text-gray-500 mb-1">Keterangan</p>
                        <p class="text-xs text-gray-700 leading-relaxed whitespace-pre-line">{{ $document->description }}</p>
                    </div>
                @endif
                @if ($canManage && $isLatest)
                    <div class="pt-3 border-t border-gray-100 flex flex-wrap gap-2">
                        <a href="{{ route('documents.create', ['replaces' => $document->id]) }}" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-code-branch"></i> Upload Versi Baru
                        </a>
                        <a href="{{ route('documents.edit', $document) }}" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-pen"></i> Edit
                        </a>
                        <form method="POST" action="{{ route('documents.destroy', $document) }}" data-confirm="Pindahkan dokumen {{ $document->version }} ini ke Trash?">
                            @csrf @method('DELETE')
                            <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 text-red-600 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                                <i class="fa-regular fa-trash-can"></i> Buang ke Trash
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            <!-- Keterkaitan -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3">
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Related Audit</p>
                @foreach (array_filter([
                    ['Audit Engagement', $document->engagement?->engagement_code, $document->engagement?->title, $document->engagement ? route('audit-engagements.show', $document->engagement) : null],
                    ['Annual Audit', $document->auditPlan?->nomor_pkpt, $document->auditPlan?->title, $document->auditPlan ? route('audit-plans.show', $document->auditPlan) : null],
                    ['Temuan (DTS)', $document->finding?->nomor_dts, $document->finding?->title, $canOpenFinding ? route('findings.show', $document->finding) : null],
                    ['Rekomendasi', $document->recommendation?->rec_code, $document->recommendation?->recommendation, $document->recommendation ? route('recommendations.show', $document->recommendation) : null],
                ], fn ($row) => $row[1]) as [$label, $code, $name, $url])
                    <a @if ($url) href="{{ $url }}" @endif class="block {{ $url ? 'hover:underline' : '' }}">
                        <span class="text-[10px] text-gray-400">{{ $label }}</span>
                        <span class="block font-mono text-xs font-bold text-citilinkDarkGreen">{{ $code }}</span>
                        <span class="block text-xs text-gray-700 line-clamp-2">{{ $name }}</span>
                    </a>
                @endforeach
            </div>

            <!-- Riwayat versi -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-2">Riwayat Versi</p>
                <ol class="space-y-2">
                    @foreach ($history as $version)
                        <li>
                            <a href="{{ route('documents.show', $version) }}" class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg text-xs transition {{ $version->is($document) ? 'bg-emerald-50 border border-emerald-100' : 'hover:bg-gray-50' }}">
                                <span>
                                    <span class="font-mono font-bold text-gray-800">{{ $version->version }}</span>
                                    @if ($loop->first) <span class="ml-1 text-[9px] font-bold text-green-700 bg-green-100 px-1 py-0.5 rounded">TERBARU</span> @endif
                                    <span class="block text-[10px] text-gray-400">{{ $version->document_date->toDateString() }} · {{ $version->uploader->name ?? '-' }}</span>
                                </span>
                                <span class="text-[10px] text-gray-500">{{ $version->status }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>
        </aside>
    </div>
</x-app-layout>
