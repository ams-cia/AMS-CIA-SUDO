@use('App\Models\AuditProcedure')
@use('App\Models\AuditDocument')
<x-app-layout>
    @php
        // Tahap: status tersimpan + tahap akhir Completed (Audit Program bertanda tangan diunggah Ketua Tim)
        $statuses = [...array_keys(AuditProcedure::STATUSES), 'Signed'];
        $currentIndex = $procedure->stepIndex();
        $engagement = $procedure->engagement;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : '-';
        $isAuditor = $procedure->isAssigned(auth()->user());
        $canUpload = $canEdit;
        $user = auth()->user();
        $spt = $engagement?->spt;
        $canPenyeliaReview = $procedure->canPenyeliaReview($user);
        $canFinalReview = $procedure->canFinalReview($user);
        $canReturn = $procedure->canReturn($user);
    @endphp

    <style>
        /* Highlight teks yang dikomentari (ala Google Docs, sama seperti review SPT & KKP) */
        mark.spt-mark { background: rgba(251, 191, 36, .32); border-bottom: 2px solid rgba(217, 119, 6, .65); color: inherit; cursor: pointer; border-radius: 2px; transition: background-color .15s ease; }
        mark.spt-mark:hover, mark.spt-mark.is-active { background: rgba(251, 191, 36, .72); }
        mark.spt-mark.is-draft { background: rgba(56, 189, 248, .35); border-bottom-color: rgba(2, 132, 199, .8); cursor: default; }
    </style>

    <div x-data="sptReview(@js($review))">

    <x-feature-banner
        :badge="'AUDIT PROGRAM · ' . $procedure->procedure_code . ' · ' . $procedure->working_paper_code"
        icon="fa-solid fa-list-check"
        :title="$procedure->area"
        :description="($engagement->engagement_code ?? '-') . ' — ' . ($engagement->title ?? '-') . ' · Auditor: ' . $procedure->auditor_names"
    >
        <x-slot name="actions">
            <a href="{{ route('audit-programs.index', ['engagement' => $procedure->audit_engagement_id]) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
            <a href="{{ route('audit-programs.print', $procedure) }}" target="_blank" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i> Cetak Audit Program
            </a>
            @if ($canEdit)
                <a href="{{ route('audit-programs.edit', $procedure) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-pen"></i> Edit
                </a>
            @endif
            @can('manage-data')
                <form method="POST" action="{{ route('audit-programs.destroy', $procedure) }}" onsubmit="return confirm(@js("Hapus prosedur {$procedure->procedure_code}?"))">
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

    <!-- Status & aksi -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <div>
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Status Prosedur</p>
                <div class="mt-1">
                    @if ($procedure->isSigned())
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold bg-citilinkDarkGreen text-white border-citilinkDarkGreen"><i class="fa-solid fa-flag-checkered"></i> Completed</span>
                    @else
                        @include('audit-program.partials.status-badge', ['status' => $procedure->status])
                    @endif
                </div>
            </div>
            <p class="text-xs text-gray-500">
                Mulai: <strong class="text-gray-700">{{ $fmt($procedure->started_at) }}</strong> ·
                Selesai: <strong class="text-gray-700">{{ $fmt($procedure->completed_at) }}</strong> ·
                Direview Penyelia: <strong class="text-gray-700">{{ $fmt($procedure->penyelia_reviewed_at) }}</strong> ·
                Direview Penanggungjawab: <strong class="text-gray-700">{{ $fmt($procedure->reviewed_at) }}</strong>
            </p>
        </div>

        <ol class="flex items-start">
            @foreach ($statuses as $index => $status)
                @php
                    $state = $index < $currentIndex ? 'done' : ($index === $currentIndex ? 'current' : 'todo');
                    [$stepTitle, $stepHint] = $status === 'Signed' ? AuditProcedure::FINAL_STEP : (AuditProcedure::STEP_LABELS[$status] ?? [$status, AuditProcedure::STATUSES[$status]]);
                @endphp
                <li class="relative flex-1 flex flex-col items-center text-center" data-step="{{ $state }}">
                    @if (! $loop->last)
                        <span class="absolute top-4 left-1/2 w-full h-0.5 {{ $index < $currentIndex ? 'bg-green-600' : 'bg-gray-200' }}"></span>
                    @endif
                    <span class="relative z-10 w-8 h-8 rounded-full border-2 flex items-center justify-center
                        {{ $state === 'done' ? 'bg-green-600 border-green-600 text-white' : ($state === 'current' ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white ring-4 ring-citilinkDarkGreen/15' : 'bg-gray-50 border-gray-200 text-gray-300') }}">
                        @if ($state === 'done') <i class="fa-solid fa-check text-xs"></i> @else <span class="w-1.5 h-1.5 rounded-full {{ $state === 'current' ? 'bg-white' : 'bg-gray-300' }}"></span> @endif
                    </span>
                    <span class="mt-1.5 text-[11px] {{ $state === 'current' ? 'font-bold text-gray-900' : 'text-gray-500' }}">{{ $stepTitle }}</span>
                    <span class="text-[10px] text-gray-400">{{ $stepHint }}</span>
                </li>
            @endforeach
        </ol>

        <div class="mt-6 pt-5 border-t border-gray-100">
            @switch($procedure->status)
                @case('Not Started')
                    <form method="POST" action="{{ route('audit-programs.status', $procedure) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="In Progress">
                        <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                            <i class="fa-solid fa-play"></i> Mulai Pengujian
                        </button>
                    </form>
                    @break

                @case('In Progress')
                    <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="space-y-3">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="Completed">
                        <label for="result" class="block text-xs font-semibold text-gray-700">Hasil / Penyelesaian Pemeriksaan <span class="text-red-500">*</span></label>
                        <textarea id="result" name="result" rows="9" required maxlength="20000"
                            placeholder="Ringkasan hasil pengujian atas sampel, pengecualian yang ditemukan, dan kesimpulan. Rincian bukti disimpan pada kertas kerja {{ $procedure->working_paper_code }}."
                            class="w-full border-gray-300 rounded-lg text-sm leading-relaxed focus:border-citilinkGreen focus:ring-citilinkGreen">{{ old('result', $procedure->result) }}</textarea>
                        <div class="flex flex-wrap items-center gap-3">
                            <button class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                <i class="fa-solid fa-flag-checkered"></i> Selesaikan & Ajukan Reviu
                            </button>
                            @if ($procedure->engagement && \App\Models\Finding::canCreateFor($procedure->engagement, auth()->user()))
                                <a href="{{ route('findings.create', ['engagement' => $procedure->audit_engagement_id]) }}" class="text-xs font-bold text-amber-700 hover:underline"><i class="fa-solid fa-triangle-exclamation"></i> Ada pengecualian? Catat Temuan</a>
                            @endif
                        </div>
                    </form>
                    @break

                @case('Completed')
                    {{-- Tahap 1: diperiksa Penyelia --}}
                    @if ($canPenyeliaReview)
                        <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="space-y-3">
                            @csrf @method('PATCH')
                            <label for="review_note" class="block text-xs font-semibold text-gray-700">Catatan Reviu</label>
                            <textarea id="review_note" name="review_note" rows="2" maxlength="2000" class="w-full border-gray-300 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen"
                                placeholder="Opsional untuk persetujuan; wajib dijelaskan bila dikembalikan untuk perbaikan.">{{ old('review_note') }}</textarea>
                            <div class="flex flex-wrap gap-2">
                                <button name="status" value="Penyelia Reviewed" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                    <i class="fa-solid fa-check"></i> Setujui — Direview oleh Penyelia
                                </button>
                                <button name="status" value="In Progress" class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                    <i class="fa-solid fa-rotate-left"></i> Kembalikan untuk Perbaikan
                                </button>
                            </div>
                            <p class="text-[11px] text-gray-500">Setelah Penyelia menyetujui, Audit Program diteruskan ke Penanggungjawab ({{ $spt?->penanggungjawab?->name ?? '-' }}) untuk persetujuan akhir.</p>
                        </form>
                    @else
                        <p class="text-xs text-gray-600"><i class="fa-regular fa-hourglass-half"></i> Menunggu diperiksa (direview) oleh Penyelia {{ $spt?->penyelia?->name ?? '-' }}. Penanggungjawab baru dapat menyetujui setelah Penyelia memeriksa.</p>
                    @endif
                    @break

                @case('Penyelia Reviewed')
                    {{-- Tahap 2: disetujui Penanggungjawab --}}
                    <p class="text-xs text-green-700 font-semibold mb-3"><i class="fa-solid fa-circle-check"></i> Direview oleh Penyelia {{ $procedure->penyeliaReviewer->name ?? '-' }} pada {{ $fmt($procedure->penyelia_reviewed_at) }}.</p>
                    @if ($canFinalReview || $canReturn)
                        <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="space-y-3">
                            @csrf @method('PATCH')
                            <label for="review_note" class="block text-xs font-semibold text-gray-700">Catatan Reviu</label>
                            <textarea id="review_note" name="review_note" rows="2" maxlength="2000" class="w-full border-gray-300 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen"
                                placeholder="Opsional untuk persetujuan; wajib dijelaskan bila dikembalikan untuk perbaikan.">{{ old('review_note') }}</textarea>
                            <div class="flex flex-wrap gap-2">
                                @if ($canFinalReview)
                                    <button name="status" value="Reviewed" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                        <i class="fa-solid fa-check-double"></i> Setujui — Direview oleh Penanggungjawab
                                    </button>
                                @endif
                                <button name="status" value="In Progress" class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                    <i class="fa-solid fa-rotate-left"></i> Kembalikan untuk Perbaikan
                                </button>
                            </div>
                        </form>
                    @endif
                    @unless ($canFinalReview)
                        <p class="text-xs text-gray-600 mt-2"><i class="fa-regular fa-hourglass-half"></i> Menunggu persetujuan Penanggungjawab {{ $spt?->penanggungjawab?->name ?? '-' }}.</p>
                    @endunless
                    @break

                @case('Reviewed')
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-xs text-green-700 font-semibold space-y-1">
                            <p><i class="fa-solid fa-circle-check"></i> Direview oleh Penyelia {{ $procedure->penyeliaReviewer->name ?? '-' }}@if ($procedure->penyelia_reviewed_at) pada {{ $fmt($procedure->penyelia_reviewed_at) }}@endif.</p>
                            <p><i class="fa-solid fa-circle-check"></i> Direview oleh Penanggungjawab {{ $procedure->reviewer->name ?? '-' }} pada {{ $fmt($procedure->reviewed_at) }}.</p>
                        </div>
                        @if ($canReturn)
                            <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="flex items-center gap-2">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="In Progress">
                                <input type="text" name="review_note" required maxlength="2000" placeholder="Alasan dibuka kembali"
                                    class="w-56 border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                                <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-amber-300 text-gray-600 text-xs font-bold rounded-lg whitespace-nowrap">Buka kembali</button>
                            </form>
                        @endif
                    </div>
                    @break
            @endswitch

            {{-- Tahap akhir: Ketua Tim mengunggah Audit Program yang sudah ditandatangani basah Penyelia & Penanggungjawab --}}
            @if ($procedure->status === 'Reviewed')
                <div class="mt-4 pt-4 border-t border-gray-100 text-xs font-semibold space-y-2" data-ap-signed>
                    @if ($procedure->isSigned())
                        <p class="text-green-700"><i class="fa-solid fa-flag-checkered mr-1"></i>
                            Completed — Audit Program bertanda tangan diunggah oleh {{ $procedure->signedUploader->name ?? 'Ketua Tim' }} pada {{ $fmt($procedure->signed_uploaded_at) }}.
                            <a href="{{ route('audit-programs.signed', $procedure) }}" target="_blank" class="ml-1 text-citilinkDarkGreen underline"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                        </p>
                    @else
                        <p class="text-amber-700"><i class="fa-solid fa-hourglass-half mr-1"></i>
                            Menunggu Ketua Tim {{ $spt?->ketuaTim?->name ?? '-' }} mengunggah Audit Program yang sudah ditandatangani basah oleh Penyelia dan Penanggungjawab.
                        </p>
                    @endif
                    @if ($procedure->canUploadSigned($user))
                        <form method="POST" action="{{ route('audit-programs.signed.store', $procedure) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 font-normal">
                            @csrf
                            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer whitespace-nowrap transition">
                                <i class="fa-solid fa-upload"></i> {{ $procedure->isSigned() ? 'Ganti Audit Program Bertanda Tangan' : 'Upload Audit Program Bertanda Tangan' }}
                                <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.submit()">
                            </label>
                            <span class="text-[10px] text-gray-400">PDF / PNG / JPG, maks. 10 MB</span>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- Pesan singkat hasil aksi komentar -->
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
        class="fixed z-40 -translate-x-1/2 inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-full shadow-lg">
        <i class="fa-regular fa-comment-dots"></i> Tambah komentar
    </button>

    <!-- Pratinjau dokumen Audit Program (DA-004AP) + panel komentar reviu (ala Google Docs) -->
    @if ($review['canComment'])
        <div class="mb-4 bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 p-3 rounded-xl text-amber-900 text-xs">
            <i class="fa-solid fa-i-cursor mr-1"></i> Blok teks pada dokumen lalu klik <strong>Tambah komentar</strong>.
            @if ($canEdit) Perbaiki bagian yang dikomentari lewat tombol <strong>Edit</strong>, lalu balas komentarnya. @endif
        </div>
    @endif
    <div class="flex flex-col lg:flex-row lg:items-start gap-6 mb-6" data-ap-review>
        <div x-ref="sheetWrap" class="w-full min-w-0 lg:flex-1 overflow-x-auto bg-gray-100 rounded-xl border border-gray-200 p-4">
            <div x-ref="sheet" :style="paperZoom < 1 ? `zoom: ${paperZoom}` : ''" class="mx-auto w-max [&_.ap-paper]:shadow-lg">
                <div x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)">
                    @include('audit-program.partials.document')
                </div>
            </div>
        </div>
        <!-- Kanan pratinjau: identitas, Audit Engagement, dokumen pendukung, lalu komentar reviu -->
        <div class="w-full lg:w-[23rem] shrink-0 space-y-4" data-ap-side>
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-3">
                <div class="flex justify-between"><span class="text-xs text-gray-500">ID Prosedur</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $procedure->procedure_code }}</span></div>
                <div class="flex justify-between"><span class="text-xs text-gray-500">Kertas Kerja</span><span class="font-mono font-bold text-green-700">{{ $procedure->working_paper_code }}</span></div>
                <div class="flex justify-between gap-3">
                    <span class="text-xs text-gray-500 shrink-0">Auditor Pelaksana</span>
                    <span class="text-right space-y-0.5">
                        @forelse ($procedure->auditors->sortBy(fn ($u) => (int) $u->id === (int) $procedure->auditor_id ? 0 : 1) as $auditor)
                            <span class="block font-semibold text-gray-800">{{ $auditor->name }}</span>
                        @empty
                            <span class="block font-semibold text-gray-800">{{ $procedure->auditor->name ?? '-' }}</span>
                        @endforelse
                    </span>
                </div>
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Dibuat oleh</span><span class="font-semibold text-gray-800 text-right">{{ $procedure->creator->name ?? '-' }}</span></div>
            </div>

            @if ($engagement)
                <a href="{{ route('audit-engagements.show', $engagement) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
                    <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Audit Engagement</p>
                    <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $engagement->engagement_code }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ $engagement->title }}</p>
                    <p class="text-xs text-gray-500 mt-1">Group Divisi {{ $engagement->department->name ?? '-' }} · Tahap <strong>{{ $engagement->current_stage }}</strong></p>
                    @if ($engagement->spt)
                        <p class="text-[11px] text-gray-500 mt-1">SPT {{ $engagement->spt->nomor_surat }}</p>
                    @endif
                </a>
            @endif

            <!-- Dokumen / file pendukung sesuai AP: unggah banyak file sekaligus (seperti lampiran KKP) -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5" data-ap-files
                x-data="{ names: [], dragging: false, pick(files) { this.names = Array.from(files).map(f => f.name); } }">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Dokumen / File Pendukung</p>
                    <span class="text-[10px] font-bold text-gray-500 bg-gray-100 px-2 py-0.5 rounded-full">{{ $procedure->documents->count() }} file</span>
                </div>

                <div class="space-y-1.5">
                    @forelse ($procedure->documents as $document)
                        <div class="flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-100 hover:border-citilinkGreen text-xs transition">
                            <i class="fa-regular fa-file text-gray-400 shrink-0"></i>
                            <a href="{{ route('documents.show', $document) }}" class="min-w-0 flex-1 hover:underline" title="{{ $document->file_name }}">
                                <span class="block truncate font-semibold text-gray-800">{{ $document->file_name }}</span>
                                <span class="block truncate text-[10px] text-gray-400">{{ $document->doc_code }} · {{ $document->size_label }} · {{ $document->uploader->name ?? '-' }}</span>
                            </a>
                            <a href="{{ route('documents.download', $document) }}" class="shrink-0 text-citilinkDarkGreen hover:text-emerald-700" title="Unduh"><i class="fa-solid fa-arrow-down"></i></a>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400">Belum ada dokumen pendukung.</p>
                    @endforelse
                </div>

                @if ($canUpload)
                    <form method="POST" action="{{ route('audit-programs.documents', $procedure) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                        @csrf
                        <label class="relative flex flex-col items-center justify-center gap-1 px-3 py-5 border-2 border-dashed rounded-lg cursor-pointer text-center transition"
                            :class="dragging || names.length ? 'border-citilinkGreen bg-emerald-50/50' : 'border-gray-200 hover:border-citilinkGreen'"
                            @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false"
                            @drop.prevent="dragging = false; $refs.files.files = $event.dataTransfer.files; pick($refs.files.files)">
                            <i class="fa-solid fa-cloud-arrow-up text-lg text-citilinkDarkGreen"></i>
                            <span class="text-xs font-semibold text-gray-700">Pilih atau seret banyak file sekaligus</span>
                            <span class="text-[10px] text-gray-400">{{ strtoupper(implode(', ', AuditDocument::FILE_TYPES)) }} · maks. 20 MB per file · maks. 10 file</span>
                            <input x-ref="files" type="file" name="files[]" multiple required class="sr-only"
                                accept="{{ collect(AuditDocument::FILE_TYPES)->map(fn ($t) => '.'.$t)->implode(',') }}" @change="pick($event.target.files)">
                        </label>
                        <ul x-show="names.length" x-cloak class="text-[11px] text-gray-600 space-y-0.5">
                            <template x-for="name in names" :key="name">
                                <li class="truncate"><i class="fa-regular fa-file mr-1 text-gray-400"></i><span x-text="name"></span></li>
                            </template>
                        </ul>
                        <button x-show="names.length" x-cloak class="w-full px-3 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg">
                            <i class="fa-solid fa-cloud-arrow-up mr-1"></i> Unggah <span x-text="names.length"></span> file
                        </button>
                    </form>
                @endif
            </div>

            @include('spt.partials.review-panel')
        </div>
    </div>
    </div>

    @include('spt.partials.review-script')
</x-app-layout>
