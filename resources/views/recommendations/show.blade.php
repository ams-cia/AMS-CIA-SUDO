@use('App\Models\Recommendation')
<x-app-layout>
    @php
        $finding = $recommendation->finding;
        $status = $recommendation->display_status;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : '-';
        $statusClasses = [
            'Open' => 'bg-blue-50 text-blue-700 border-blue-200',
            'In Progress' => 'bg-violet-50 text-violet-700 border-violet-200',
            'Overdue' => 'bg-red-50 text-red-700 border-red-200',
            'Closed' => 'bg-green-50 text-green-700 border-green-200',
        ];
        $levelClasses = [
            'Critical' => 'bg-red-100 text-red-700',
            'High' => 'bg-orange-50 text-orange-700',
            'Medium' => 'bg-amber-100 text-amber-800',
            'Low' => 'bg-green-50 text-green-700',
        ];
        $steps = array_keys(Recommendation::STATUSES);
        $currentIndex = array_search($recommendation->status, $steps, true);
        $daysLeft = today()->diffInDays($recommendation->target_date, false);
    @endphp

    <x-feature-banner
        :badge="'RECOMMENDATION · ' . $recommendation->rec_code"
        icon="fa-regular fa-lightbulb"
        :title="$finding->title ?? 'Rekomendasi'"
        :description="($finding->nomor_dts ?? '-') . ' · ' . ($finding->department->name ?? '-') . ' · PIC: ' . $recommendation->pic"
    >
        <x-slot name="actions">
            <a href="{{ route('recommendations.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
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
            @foreach ($errors->all() as $error)
                <p><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $error }}</p>
            @endforeach
        </div>
    @endif

    <!-- Status & tindak lanjut -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <div class="flex items-center gap-3">
                <span class="inline-flex px-2.5 py-1 rounded-md border text-xs font-bold {{ $statusClasses[$status] }}">{{ $status }}</span>
                <span class="text-xs text-gray-500">
                    Target <strong class="{{ $status === 'Overdue' ? 'text-red-600' : 'text-gray-800' }}">{{ $recommendation->target_date->locale('id')->translatedFormat('d F Y') }}</strong>
                    @if ($recommendation->status !== 'Closed')
                        · {{ $daysLeft >= 0 ? $daysLeft.' hari lagi' : abs($daysLeft).' hari terlambat' }}
                    @endif
                </span>
            </div>
            @if ($canEdit)
                <div class="flex items-center gap-2">
                    <a href="{{ route('recommendations.edit', $recommendation) }}" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-pen"></i> Edit
                    </a>
                    @can('manage-data')
                    <form method="POST" action="{{ route('recommendations.destroy', $recommendation) }}" onsubmit="return confirm(@js("Hapus rekomendasi {$recommendation->rec_code}?"))">
                        @csrf @method('DELETE')
                        <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 text-red-600 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                            <i class="fa-regular fa-trash-can"></i> Hapus
                        </button>
                    </form>
                    @endcan
                </div>
            @endif
        </div>

        <ol class="flex items-start max-w-xl">
            @foreach ($steps as $index => $step)
                @php $state = $index < $currentIndex ? 'done' : ($index === $currentIndex ? 'current' : 'todo'); @endphp
                <li class="relative flex-1 flex flex-col items-center text-center">
                    @if (! $loop->last)
                        <span class="absolute top-4 left-1/2 w-full h-0.5 {{ $index < $currentIndex ? 'bg-green-600' : 'bg-gray-200' }}"></span>
                    @endif
                    <span class="relative z-10 w-8 h-8 rounded-full border-2 flex items-center justify-center
                        {{ $state === 'done' ? 'bg-green-600 border-green-600 text-white' : ($state === 'current' ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white ring-4 ring-citilinkDarkGreen/15' : 'bg-gray-50 border-gray-200 text-gray-300') }}">
                        @if ($state === 'done') <i class="fa-solid fa-check text-xs"></i> @else <span class="w-1.5 h-1.5 rounded-full {{ $state === 'current' ? 'bg-white' : 'bg-gray-300' }}"></span> @endif
                    </span>
                    <span class="mt-1.5 text-[11px] {{ $state === 'current' ? 'font-bold text-gray-900' : 'text-gray-500' }}">{{ $step }}</span>
                    <span class="text-[10px] text-gray-400">{{ Recommendation::STATUSES[$step] }}</span>
                </li>
            @endforeach
        </ol>

        <div class="mt-6 pt-5 border-t border-gray-100">
            @if ($recommendation->status === 'Closed')
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-green-700 font-semibold"><i class="fa-solid fa-circle-check"></i> Closed oleh {{ $recommendation->closer->name ?? '-' }} pada {{ $fmt($recommendation->closed_at) }}.</p>
                    <form method="POST" action="{{ route('recommendations.status', $recommendation) }}" class="flex items-center gap-2">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="In Progress">
                        <input type="text" name="note" required maxlength="2000" placeholder="Alasan dibuka kembali"
                            class="w-56 border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                        <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-amber-300 text-gray-600 text-xs font-bold rounded-lg whitespace-nowrap">Buka kembali</button>
                    </form>
                </div>
            @else
                <form method="POST" action="{{ route('recommendations.status', $recommendation) }}" class="space-y-3">
                    @csrf @method('PATCH')
                    <label for="note" class="block text-xs font-semibold text-gray-700">
                        {{ $recommendation->status === 'Open' ? 'Catatan Progres / Bukti Penyelesaian' : 'Bukti / Hasil Verifikasi Penyelesaian' }}
                    </label>
                    <textarea id="note" name="note" rows="3" maxlength="5000" class="w-full border-gray-300 rounded-lg text-sm leading-relaxed focus:border-citilinkGreen focus:ring-citilinkGreen"
                        placeholder="Opsional saat mulai ditindaklanjuti; wajib diisi saat rekomendasi dinyatakan Closed.">{{ old('note') }}</textarea>
                    <div class="flex flex-wrap gap-2">
                        @if ($recommendation->status === 'Open')
                            <button name="status" value="In Progress" class="px-4 py-2 bg-violet-600 hover:bg-violet-700 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                                <i class="fa-solid fa-play"></i> Tandai In Progress
                            </button>
                        @endif
                        <button name="status" value="Closed" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                            <i class="fa-solid fa-check-double"></i> Verifikasi & Close
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-regular fa-lightbulb mr-2"></i> Rekomendasi</h3>
                <p class="text-sm text-gray-800 leading-relaxed whitespace-pre-line">{{ $recommendation->recommendation }}</p>
                <dl class="mt-5 grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                    <div><dt class="text-xs text-gray-500">Risk</dt><dd><span class="inline-flex px-1.5 py-0.5 rounded text-[11px] font-bold {{ $levelClasses[$recommendation->risk_level] }}">{{ $recommendation->risk_level }}</span></dd></div>
                    <div><dt class="text-xs text-gray-500">Priority</dt><dd><span class="inline-flex px-1.5 py-0.5 rounded text-[11px] font-bold {{ $levelClasses[$recommendation->priority] ?? '' }}">{{ $recommendation->priority }}</span></dd></div>
                    <div><dt class="text-xs text-gray-500">PIC</dt><dd class="font-semibold text-gray-900">{{ $recommendation->pic }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Group Divisi</dt><dd class="font-semibold text-gray-900">{{ $finding->department->name ?? '-' }}</dd></div>
                </dl>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-rotate-right mr-2"></i> Tindak Lanjut</h3>
                @foreach ([
                    'Rencana Aksi / Tanggapan Manajemen' => $recommendation->action_plan,
                    'Catatan Progres' => $recommendation->progress_note,
                    'Bukti / Verifikasi Penyelesaian' => $recommendation->closure_note,
                ] as $label => $text)
                    <div>
                        <p class="text-xs text-gray-500">{{ $label }}</p>
                        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $text ?: '-' }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <aside class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-3">
                <div class="flex justify-between"><span class="text-xs text-gray-500">Rec ID</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $recommendation->rec_code }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Mulai ditindaklanjuti</span><span class="text-gray-700 text-right">{{ $fmt($recommendation->started_at) }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Closed</span><span class="text-gray-700 text-right">{{ $fmt($recommendation->closed_at) }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Dibuat oleh</span><span class="font-semibold text-gray-800 text-right">{{ $recommendation->creator->name ?? '-' }}</span></div>
            </div>

            @if ($finding)
                <a href="{{ route('findings.show', $finding) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
                    <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Finding Terkait</p>
                    <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $finding->nomor_dts }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ $finding->title }}</p>
                    <p class="text-xs text-gray-500 mt-1">Severity {{ $finding->severity }} · Status {{ $finding->status }}</p>
                    @if ($finding->spt)
                        <p class="text-[11px] text-gray-500 mt-1">SPT {{ $finding->spt->nomor_surat }}</p>
                    @endif
                </a>

                @if ($finding->workingPaper)
                    <a href="{{ route('working-papers.show', $finding->workingPaper) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
                        <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Kertas Kerja Sumber</p>
                        <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $finding->workingPaper->wp_code }}</p>
                        <p class="text-sm font-bold text-gray-900">{{ $finding->workingPaper->title }}</p>
                    </a>
                @endif

                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Bukti Tindak Lanjut</p>
                        @can('manage-data')
                            <a href="{{ route('documents.create', ['category' => 'Follow Up Evidence', 'recommendation' => $recommendation->id]) }}" class="text-[11px] font-bold text-citilinkDarkGreen hover:underline"><i class="fa-solid fa-cloud-arrow-up"></i> Unggah</a>
                        @endcan
                    </div>
                    @forelse ($recommendation->documents as $document)
                        <a href="{{ route('documents.show', $document) }}" class="flex items-start gap-2 py-1.5 text-xs hover:underline">
                            <i class="fa-regular fa-file mt-0.5 text-gray-400"></i>
                            <span class="min-w-0">
                                <span class="block font-semibold text-gray-800 truncate">{{ $document->title }}</span>
                                <span class="block text-[10px] text-gray-400">{{ $document->doc_code }} · {{ $document->version }} · {{ $document->uploader->name ?? '-' }}</span>
                            </span>
                        </a>
                    @empty
                        <p class="text-xs text-gray-400">Belum ada bukti yang diunggah.</p>
                    @endforelse
                </div>

                @if ($finding->recommendations->count() > 1)
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                        <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-2">Rekomendasi Lain atas Temuan Ini</p>
                        @foreach ($finding->recommendations->where('id', '!=', $recommendation->id) as $other)
                            <a href="{{ route('recommendations.show', $other) }}" class="flex items-center justify-between gap-2 py-1.5 text-xs hover:underline">
                                <span class="font-mono font-bold text-citilinkDarkGreen">{{ $other->rec_code }}</span>
                                <span class="text-gray-500">{{ $other->display_status }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endif
        </aside>
    </div>
</x-app-layout>
