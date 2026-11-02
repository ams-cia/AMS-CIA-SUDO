@use('App\Models\WorkingPaper')
<x-app-layout>
    @php
        $statuses = array_keys(WorkingPaper::STATUSES);
        $currentIndex = array_search($paper->status, $statuses, true);
        $engagement = $paper->engagement;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : '-';
        // Reviu ala Google Docs: panel komentar tampil saat In Review atau bila sudah ada komentar
        $inReview = $paper->status === 'In Review';
        $showReviewPanel = $inReview || count($review['threads']) > 0;
        $review['canComment'] = $review['canComment'] && $showReviewPanel;
    @endphp

    <style>
        /* Highlight teks yang dikomentari (ala Google Docs, sama seperti review SPT) */
        mark.spt-mark { background: rgba(251, 191, 36, .32); border-bottom: 2px solid rgba(217, 119, 6, .65); color: inherit; cursor: pointer; border-radius: 2px; transition: background-color .15s ease; }
        mark.spt-mark:hover, mark.spt-mark.is-active { background: rgba(251, 191, 36, .72); }
        mark.spt-mark.is-draft { background: rgba(56, 189, 248, .35); border-bottom-color: rgba(2, 132, 199, .8); cursor: default; }
    </style>

    <div x-data="sptReview(@js($review))">
        <x-feature-banner
            :badge="'KKP · ' . $paper->wp_code"
            icon="fa-regular fa-folder-open"
            :title="$paper->title"
            :description="($engagement->engagement_code ?? '-') . ' — ' . ($engagement->title ?? '-') . ' · Area: ' . $paper->area"
        >
            <x-slot name="actions">
                <a href="{{ route('working-papers.print', $paper) }}" target="_blank" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                    <i class="fa-solid fa-print"></i> Cetak KKP
                </a>
                <a href="{{ route('working-papers.index', ['engagement' => $paper->audit_engagement_id]) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-arrow-left"></i> Kembali
                </a>
                @can('manage-data')
                    <form method="POST" action="{{ route('working-papers.destroy', $paper) }}" onsubmit="return confirm(@js("Hapus kertas kerja {$paper->wp_code}?"))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5">
                            <i class="fa-solid fa-trash-can"></i> Hapus
                        </button>
                    </form>
                @endcan
            </x-slot>
        </x-feature-banner>

        @if (session('status'))
            <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
                <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
            </div>
        @endif
        @if (session('error'))
            <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 font-medium flex items-center gap-2 text-sm">
                <i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm">
                @foreach ($errors->all() as $error)
                    <p><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $error }}</p>
                @endforeach
            </div>
        @endif

        <!-- Status & alur reviu -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 mb-6">
            <ol class="flex items-start max-w-2xl">
                @foreach ($statuses as $index => $status)
                    @php $state = $index < $currentIndex ? 'done' : ($index === $currentIndex ? 'current' : 'todo'); @endphp
                    <li class="relative flex-1 flex flex-col items-center text-center">
                        @if (! $loop->last)
                            <span class="absolute top-4 left-1/2 w-full h-0.5 {{ $index < $currentIndex ? 'bg-green-600' : 'bg-gray-200' }}"></span>
                        @endif
                        <span class="relative z-10 w-8 h-8 rounded-full border-2 flex items-center justify-center
                            {{ $state === 'done' ? 'bg-green-600 border-green-600 text-white' : ($state === 'current' ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white ring-4 ring-citilinkDarkGreen/15' : 'bg-gray-50 border-gray-200 text-gray-300') }}">
                            @if ($state === 'done') <i class="fa-solid fa-check text-xs"></i> @else <span class="w-1.5 h-1.5 rounded-full {{ $state === 'current' ? 'bg-white' : 'bg-gray-300' }}"></span> @endif
                        </span>
                        <span class="mt-1.5 text-[11px] {{ $state === 'current' ? 'font-bold text-gray-900' : 'text-gray-500' }}">{{ $status }}</span>
                        <span class="text-[10px] text-gray-400">{{ WorkingPaper::STATUSES[$status] }}</span>
                    </li>
                @endforeach
            </ol>

            <div class="mt-6 pt-5 border-t border-gray-100 flex flex-wrap items-start gap-3">
                @if ($canEdit)
                    <a href="{{ route('working-papers.edit', $paper) }}" class="px-4 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-2">
                        <i class="fa-solid fa-pen"></i> {{ $paper->status === 'Reviewed' ? 'Edit KKP' : 'Isi / Edit KKP' }}
                    </a>
                @endif

                @if ($paper->status === 'In Progress' && $canEdit)
                    <form method="POST" action="{{ route('working-papers.status', $paper) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="In Review">
                        <button class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                            <i class="fa-solid fa-paper-plane"></i> Ajukan Reviu
                        </button>
                    </form>
                    <p x-show="openThreads.length" x-cloak class="text-xs text-amber-700 self-center">
                        <i class="fa-regular fa-comment-dots"></i> <span x-text="openThreads.length"></span> komentar reviu belum selesai — perbaiki lewat <strong>Isi / Edit KKP</strong>, balas komentar, lalu ajukan reviu kembali.
                    </p>
                @endif

                @if ($inReview)
                    @if ($canReview)
                        <form method="POST" action="{{ route('working-papers.status', $paper) }}" class="w-full space-y-3">
                            @csrf @method('PATCH')
                            <label for="review_note" class="block text-xs font-semibold text-gray-700">Catatan Reviu (umum)</label>
                            <textarea id="review_note" name="review_note" rows="2" maxlength="2000" class="w-full border-gray-300 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen"
                                placeholder="Opsional. Untuk perbaikan pada bagian tertentu, blok teks pada dokumen KKP lalu klik Tambah komentar.">{{ old('review_note') }}</textarea>
                            <div class="flex flex-wrap gap-2">
                                <button name="status" value="Reviewed" @click="if (!confirmFinalize()) $event.preventDefault()"
                                    class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                    <i class="fa-solid fa-check-double"></i> Setujui (Reviewed)
                                </button>
                                <button name="status" value="In Progress" class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                    <i class="fa-solid fa-rotate-left"></i> Kembalikan untuk Perbaikan
                                    <span x-show="openThreads.length" x-cloak class="px-1.5 py-0.5 rounded-md bg-amber-100 text-[10px]"><span x-text="openThreads.length"></span> komentar</span>
                                </button>
                            </div>
                        </form>
                    @else
                        <p class="text-xs text-gray-600 self-center"><i class="fa-regular fa-hourglass-half"></i> Menunggu reviu oleh Ketua Tim ({{ $paper->ketuaTim->name ?? '-' }}).</p>
                    @endif
                @endif

                @if ($paper->status === 'Reviewed')
                    <p class="text-xs text-green-700 font-semibold self-center"><i class="fa-solid fa-circle-check"></i> Direviu oleh {{ $paper->reviewer->name ?? '-' }} pada {{ $fmt($paper->reviewed_at) }}.</p>
                    @if ($canReview)
                        <form method="POST" action="{{ route('working-papers.status', $paper) }}" class="flex items-center gap-2 ml-auto">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="In Progress">
                            <input type="text" name="review_note" required maxlength="2000" placeholder="Alasan dibuka kembali"
                                class="w-56 border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                            <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-amber-300 text-gray-600 text-xs font-bold rounded-lg whitespace-nowrap">Buka kembali</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        @if ($showReviewPanel && $paper->status !== 'Reviewed')
            <!-- Petunjuk mode reviu -->
            <div class="mb-6 bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 p-4 rounded-xl shadow-sm text-amber-900 text-xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0">
                    <i class="fa-solid fa-magnifying-glass text-amber-600 text-base mt-0.5"></i>
                    <div class="min-w-0">
                        <p><strong class="font-extrabold text-amber-950">Mode Reviu KKP</strong> — reviewer: Ketua Tim <strong>{{ $paper->ketuaTim->name ?? '-' }}</strong>.</p>
                        <p class="mt-1 text-amber-800">
                            @if ($review['canComment'])
                                <i class="fa-solid fa-i-cursor mr-0.5"></i> Blok teks pada dokumen KKP lalu klik <strong>Tambah komentar</strong> untuk menandai bagian yang perlu direvisi.
                            @endif
                            Penyusun memperbaiki lewat <strong>Isi / Edit KKP</strong>, lalu membalas komentar; Ketua Tim menandai komentar <strong>selesai</strong>.
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap bg-white border border-amber-200 px-2.5 py-1.5 rounded-lg font-bold">
                        <i class="fa-regular fa-comment-dots"></i> <span x-text="openThreads.length"></span> terbuka
                    </span>
                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap bg-white border border-emerald-200 text-emerald-700 px-2.5 py-1.5 rounded-lg font-bold">
                        <i class="fa-solid fa-check"></i> <span x-text="resolvedThreads.length"></span> selesai
                    </span>
                </div>
            </div>
        @endif

        <!-- Pesan singkat hasil aksi -->
        <div x-show="flash.message" x-cloak x-transition.opacity
            class="fixed bottom-6 right-6 z-50 max-w-sm px-4 py-3 rounded-xl shadow-lg border text-sm font-medium flex items-center gap-2"
            :class="flash.type === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-white border-emerald-200 text-gray-800'">
            <i class="fa-solid" :class="flash.type === 'error' ? 'fa-circle-exclamation text-red-500' : 'fa-circle-check text-emerald-600'"></i>
            <span x-text="flash.message"></span>
        </div>

        <!-- Tombol melayang saat teks diblok -->
        <button type="button" x-show="selection" x-cloak
            :style="selection ? `top:${selection.top}px;left:${selection.left}px` : ''"
            @mousedown.prevent @click="openComposer()"
            class="fixed z-40 -translate-x-1/2 inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-full shadow-lg ring-2 ring-white">
            <i class="fa-regular fa-comment-dots"></i> Tambah komentar
        </button>

        @if ($showReviewPanel)
            <!-- Dokumen KKP + panel komentar reviu (ala Google Docs) -->
            <div class="flex flex-col lg:flex-row lg:items-start gap-6 mb-6">
                <div x-ref="sheetWrap" class="w-full min-w-0 lg:flex-1 overflow-x-auto bg-gray-100 rounded-xl border border-gray-200 p-4">
                    <div x-ref="sheet" :style="paperZoom < 1 ? `zoom: ${paperZoom}` : ''" class="mx-auto w-max [&_.kkp-paper]:shadow-lg">
                        <div x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)">
                            @include('working-papers.partials.document')
                        </div>
                    </div>
                </div>
                @include('spt.partials.review-panel')
            </div>
            @include('working-papers.partials.meta', ['metaClass' => 'grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 items-start'])
        @else
            <div class="grid grid-cols-1 2xl:grid-cols-[auto_20rem] gap-6 items-start">
                <!-- Dokumen KKP (format DA-005KKP) -->
                <div class="overflow-x-auto bg-gray-100 rounded-xl border border-gray-200 p-4">
                    <div class="mx-auto w-max [&_.kkp-paper]:shadow-lg">
                        <div x-ref="doc">
                            @include('working-papers.partials.document')
                        </div>
                    </div>
                </div>
                @include('working-papers.partials.meta', ['metaClass' => 'space-y-4'])
            </div>
        @endif
    </div>

    @include('working-papers.partials.file-viewer')
    @include('spt.partials.review-script')
</x-app-layout>
