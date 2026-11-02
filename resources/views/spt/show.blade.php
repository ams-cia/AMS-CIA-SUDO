<x-app-layout>
    @php
        $isReview = $spt->status === 'REVIEW';
        $showReviewPanel = $isReview || count($review['threads']) > 0;
        $reviewConfig = array_merge($review, ['isReview' => $isReview]);
    @endphp

    <style>
        /* Highlight teks yang dikomentari (ala Google Docs) */
        mark.spt-mark { background: rgba(251, 191, 36, .32); border-bottom: 2px solid rgba(217, 119, 6, .65); color: inherit; cursor: pointer; border-radius: 2px; transition: background-color .15s ease; }
        mark.spt-mark:hover, mark.spt-mark.is-active { background: rgba(251, 191, 36, .72); }
        mark.spt-mark.is-draft { background: rgba(56, 189, 248, .35); border-bottom-color: rgba(2, 132, 199, .8); cursor: default; }
        @media print { mark.spt-mark { background: none !important; border: 0 !important; } .spt-sheet { zoom: 1 !important; } }
    </style>

    <div x-data="sptReview(@js($reviewConfig))">
        <div class="print:hidden">
            <x-feature-banner
                badge="DOKUMEN SURAT TUGAS RESMI"
                title="{{ $isReview ? 'Review Draft Surat Perintah Tugas' : 'Pratinjau Surat Perintah Tugas' }}"
                icon="fa-solid fa-file-signature"
                description="{{ $isReview
                    ? 'Tinjau draft SPT sebelum disetujui. Pilih teks pada dokumen untuk memberi komentar perbaikan, balas komentar, dan tandai selesai setelah diperbaiki.'
                    : 'Pratinjau dan cetak dokumen resmi Surat Perintah Tugas (SPT) penugasan auditor internal Citilink Indonesia sesuai format standar ' . $spt->documentType() . '.' }}"
            >
                <x-slot name="actions">
                    <a href="{{ route('spt.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                        <i class="fa-solid fa-arrow-left"></i> Kembali
                    </a>
                    @if ($spt->canEdit(auth()->user()))
                        <a href="{{ route('spt.edit', $spt) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                            <i class="fa-solid fa-pen"></i> Edit SPT
                        </a>
                    @endif
                    {{-- Audit Program SPT ini: lihat daftarnya; setelah SPT disetujui, Ketua Tim SPT dapat membuat Audit Program
                         (engagement dibuat otomatis dari SPT bila belum ada) --}}
                    @if (\App\Models\AuditProcedure::canCreateFromSpt($spt, auth()->user()))
                        <a href="{{ route('audit-programs.create', ['spt' => $spt->id]) }}" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                            <i class="fa-solid fa-plus"></i> Buat Audit Program
                        </a>
                    @endif
                    @if (! $isReview && ($engagement = $spt->engagements->first()))
                        <a href="{{ route('audit-programs.index', ['engagement' => $engagement->id]) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                            <i class="fa-solid fa-list-check"></i> Audit Program ({{ $engagement->procedures()->count() }})
                        </a>
                    @endif
                    @if ($isReview)
                        @if ($review['isApprover'])
                            <form action="{{ route('spt.approve', $spt->id) }}" method="POST" class="inline" @submit="if (!confirmApprove()) $event.preventDefault()">
                                @csrf
                                <button type="submit" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5 cursor-pointer">
                                    <i class="fa-solid fa-check-double"></i> Setujui (Approve) SPT
                                </button>
                            </form>
                        @endif
                    @else
                        <a href="{{ route('spt.pdf', $spt->id) }}" target="_blank" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                            <i class="fa-solid fa-print"></i> Cetak / Export PDF
                        </a>
                    @endif
                </x-slot>
            </x-feature-banner>

            <!-- Tahapan SPT: Draft SPT → Review → Approved → Completed (SPT bertanda tangan diunggah Penyelia) -->
            @php
                $stepIndex = $spt->stepIndex();
                $sptDate = fn ($date) => $date?->locale('id')->translatedFormat('d M Y H:i');
            @endphp
            <div class="max-w-[76rem] mx-auto mt-4 bg-white rounded-xl border border-gray-200 shadow-sm p-6 print:hidden" data-spt-steps>
                @if (session('status'))
                    <div class="mb-5 bg-citilinkGreen text-citilinkDarkGreen p-3 rounded-lg border border-green-200 text-xs font-medium"><i class="fa-solid fa-circle-check mr-1"></i> {{ session('status') }}</div>
                @endif
                @if (session('error'))
                    <div class="mb-5 bg-red-50 text-red-700 p-3 rounded-lg border border-red-200 text-xs font-medium"><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ session('error') }}</div>
                @endif
                <ol class="flex items-start max-w-3xl">
                    @foreach (\App\Models\Spt::STEPS as $step => $hint)
                        @php
                            $state = $loop->index < $stepIndex ? 'done' : ($loop->index === $stepIndex ? 'current' : 'todo');
                        @endphp
                        <li class="relative flex-1 flex flex-col items-center text-center" data-step="{{ $state }}">
                            @if (! $loop->last)
                                <span class="absolute top-4 left-1/2 w-full h-0.5 {{ $loop->index < $stepIndex ? 'bg-green-600' : 'bg-gray-200' }}"></span>
                            @endif
                            <span class="relative z-10 w-8 h-8 rounded-full border-2 flex items-center justify-center
                                {{ $state === 'done' ? 'bg-green-600 border-green-600 text-white' : ($state === 'current' ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white ring-4 ring-citilinkDarkGreen/15' : 'bg-gray-50 border-gray-200 text-gray-300') }}">
                                @if ($state === 'done') <i class="fa-solid fa-check text-xs"></i> @else <span class="w-1.5 h-1.5 rounded-full {{ $state === 'current' ? 'bg-white' : 'bg-gray-300' }}"></span> @endif
                            </span>
                            <span class="mt-1.5 text-[11px] {{ $state === 'todo' ? 'text-gray-500' : 'font-bold text-gray-900' }}">{{ $step }}</span>
                            <span class="text-[10px] text-gray-400">{{ $hint }}</span>
                        </li>
                    @endforeach
                </ol>

                <div class="mt-6 pt-5 border-t border-gray-100 text-xs font-bold space-y-2">
                    @if ($spt->status === 'APPROVED')
                        <p class="text-green-700"><i class="fa-solid fa-circle-check mr-1"></i>
                            Disetujui oleh {{ $spt->approver->name ?? ($spt->penanggungjawab->name ?? 'Penanggungjawab') }}@if ($spt->approved_at) pada {{ $sptDate($spt->approved_at) }}@endif.
                        </p>
                        @if ($spt->isCompleted())
                            <p class="text-green-700"><i class="fa-solid fa-flag-checkered mr-1"></i>
                                Completed — SPT bertanda tangan diunggah oleh {{ $spt->signedUploader->name ?? 'Penyelia' }} pada {{ $sptDate($spt->signed_uploaded_at) }}.
                                <a href="{{ route('spt.signed', $spt) }}" target="_blank" class="ml-1 text-citilinkDarkGreen underline"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                            </p>
                        @else
                            <p class="text-amber-700"><i class="fa-solid fa-hourglass-half mr-1"></i>
                                Menunggu Penyelia {{ $spt->penyelia->name ?? '-' }} mengunggah SPT yang sudah ditandatangani basah.
                            </p>
                        @endif
                        @if ($spt->canUploadSigned(auth()->user()))
                            <div class="flex flex-wrap items-center gap-2 pt-1 font-normal">
                                <form method="POST" action="{{ route('spt.signed.store', $spt) }}" enctype="multipart/form-data" class="inline">
                                    @csrf
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer whitespace-nowrap transition">
                                        <i class="fa-solid fa-upload"></i> {{ $spt->isCompleted() ? 'Ganti SPT Bertanda Tangan' : 'Upload SPT Bertanda Tangan' }}
                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.submit()">
                                    </label>
                                </form>
                                <span class="text-[10px] text-gray-400">PDF / PNG / JPG, maks. 10 MB</span>
                            </div>
                        @endif
                    @else
                        <p class="text-amber-700"><i class="fa-solid fa-hourglass-half mr-1"></i>
                            Draft disusun {{ $spt->creator->name ?? ($spt->penyelia->name ?? 'Penyelia') }}@if ($spt->created_at) pada {{ $sptDate($spt->created_at) }}@endif
                            — menunggu persetujuan Penanggungjawab {{ $spt->penanggungjawab->name ?? '-' }}.
                        </p>
                    @endif
                </div>
            </div>

            @if ($isReview)
                <div class="max-w-[76rem] mx-auto mt-4 bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 p-4 rounded-xl shadow-sm text-amber-900 text-xs flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <i class="fa-solid fa-clock-rotate-left text-amber-600 text-base mt-0.5"></i>
                        <div class="min-w-0">
                            <p><strong class="font-extrabold text-amber-950">Mode Review</strong> — menunggu persetujuan Penanggungjawab
                                <strong>{{ $spt->penanggungjawab->name ?? '-' }}</strong>.
                                Penyelia: <strong>{{ $spt->penyelia->name ?? '-' }}</strong>.</p>
                            <p class="mt-1 text-amber-800">
                                @if ($review['canComment'])
                                    <i class="fa-solid fa-i-cursor mr-0.5"></i> Blok teks pada draft lalu klik <strong>Tambah komentar</strong>.
                                @endif
                                @if ($review['canEdit'])
                                    Perbaiki bagian yang dikomentari lewat tombol <strong><i class="fa-solid fa-pen text-[10px]"></i> Edit</strong>, lalu balas komentar untuk mengonfirmasi perbaikan.
                                @elseif ($review['isApprover'])
                                    Tandai komentar <strong>selesai</strong> setelah Administrator memperbaikinya.
                                @endif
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
        </div>

        <div class="flex flex-col lg:flex-row lg:items-start justify-center gap-6 my-6 print:my-0">
            @if ($spt->hasOfficialLayout())
                <!-- Dokumen resmi (template DA-00xSPT) ukuran A4 -->
                <!-- Kertas diskalakan otomatis agar muat bersama panel komentar (cetak tetap 100%) -->
                <div x-ref="sheetWrap" class="w-full min-w-0 lg:flex-1 overflow-x-auto print:overflow-visible">
                    <div x-ref="sheet" :style="paperZoom < 1 ? `zoom: ${paperZoom}` : ''"
                        class="spt-sheet mx-auto w-max shadow-2xl border border-gray-200 print:shadow-none print:border-0">
                        @include('spt.documents.official', ['interactive' => true])
                    </div>
                </div>
            @else
                @include('spt.documents.legacy')
            @endif

            @if ($showReviewPanel)
                @include('spt.partials.review-panel')
            @endif
        </div>
    </div>

    @include('spt.partials.review-script')
</x-app-layout>
