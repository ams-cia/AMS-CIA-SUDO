{{-- Info Audit Program, Audit Engagement, dan dokumen pendukung pada tab "Informasi & Dokumen" ruang kerja review. --}}
@use('App\Models\AuditDocument')
<div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4 items-start" data-ap-side>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-3">
        <div class="flex justify-between"><span class="text-xs text-gray-500">ID Audit Program</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $procedure->procedure_code }}</span></div>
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

        @if ($canUploadDocuments)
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
</div>
