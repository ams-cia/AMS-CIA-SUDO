@use('App\Models\Finding')
@use('App\Models\Recommendation')
<x-app-layout>
    @php
        $finding = $recommendation->finding;
        $status = $recommendation->display_status;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : '-';
        $statusMeta = [
            'Open' => ['badge' => 'bg-blue-50 text-blue-700 border-blue-200', 'dot' => 'bg-blue-500', 'icon' => 'fa-regular fa-circle'],
            'In Progress' => ['badge' => 'bg-violet-50 text-violet-700 border-violet-200', 'dot' => 'bg-violet-500', 'icon' => 'fa-solid fa-spinner'],
            'Overdue' => ['badge' => 'bg-red-50 text-red-700 border-red-200', 'dot' => 'bg-red-500', 'icon' => 'fa-solid fa-triangle-exclamation'],
            'Closed' => ['badge' => 'bg-green-50 text-green-700 border-green-200', 'dot' => 'bg-green-500', 'icon' => 'fa-solid fa-circle-check'],
        ];
        $levelClasses = [
            'Extreme' => 'bg-red-50 text-red-700 border-red-200',
            'High' => 'bg-orange-50 text-orange-700 border-orange-200',
            'Medium' => 'bg-amber-50 text-amber-800 border-amber-200',
            'Low' => 'bg-green-50 text-green-700 border-green-200',
        ];
        $levelDots = ['Extreme' => 'bg-red-500', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-500', 'Low' => 'bg-green-500'];
        $steps = array_keys(Recommendation::STATUSES);
        $currentIndex = array_search($recommendation->status, $steps, true);
        $daysLeft = (int) today()->diffInDays($recommendation->target_date, false);
        $isClosed = $recommendation->status === 'Closed';
        // Kode (seperti di halaman utama) + nama lengkap
        $picCode = $finding?->uicCodes();
        $directorateCode = $finding?->directorateCodes();
        $directorateName = $finding?->directorateLabels();
        $followUps = [
            ['label' => 'Rencana Aksi / Tanggapan Manajemen', 'icon' => 'fa-solid fa-list-check', 'tone' => 'text-blue-600 bg-blue-50', 'text' => $recommendation->action_plan],
            ['label' => 'Catatan Progres', 'icon' => 'fa-solid fa-person-running', 'tone' => 'text-violet-600 bg-violet-50', 'text' => $recommendation->progress_note],
            ['label' => 'Bukti / Verifikasi Penyelesaian', 'icon' => 'fa-solid fa-clipboard-check', 'tone' => 'text-green-600 bg-green-50', 'text' => $recommendation->closure_note],
        ];
    @endphp

    <x-feature-banner
        :badge="'REKOMENDASI · ' . $recommendation->rec_code"
        icon="fa-regular fa-lightbulb"
        :title="$finding->title ?? 'Rekomendasi'"
        :description="($finding->nomor_dts ?? '-') . ' · ' . ($finding->department->name ?? '-') . ' · PIC: ' . $recommendation->pic"
    >
        <x-slot name="actions">
            @if (($group = Recommendation::groupCode($recommendation->rec_code)) && preg_match('/^REC-\d{4}-\d{3}$/', $group))
                <a href="{{ route('recommendations.audit', $group) }}#{{ $recommendation->rec_code }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-layer-group"></i> Semua Rekomendasi {{ $group }}
                </a>
            @endif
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

    {{-- Ringkasan: status, target, risk/priority, PIC & Direktorat --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Status</p>
            <span class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-bold {{ $statusMeta[$status]['badge'] }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $statusMeta[$status]['dot'] }}"></span> {{ $status }}
            </span>
            <p class="mt-1.5 text-[11px] text-gray-500">{{ Recommendation::STATUSES[$recommendation->status] ?? '' }}</p>
        </div>
        <div class="bg-white rounded-xl border shadow-sm p-4 {{ $status === 'Overdue' ? 'border-red-200' : 'border-gray-200' }}">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Target Waktu</p>
            <p class="mt-1.5 text-base font-extrabold {{ $status === 'Overdue' ? 'text-red-600' : 'text-gray-900' }}">
                <i class="fa-regular fa-calendar mr-1 text-gray-400 text-sm"></i>{{ $recommendation->target_date->locale('id')->translatedFormat('d F Y') }}
            </p>
            @if (! $isClosed)
                <p class="mt-0.5 text-[11px] font-semibold {{ $daysLeft < 0 ? 'text-red-500' : ($daysLeft <= 14 ? 'text-amber-600' : 'text-gray-500') }}">
                    {{ \App\Support\Overdue::dueLabel($recommendation->target_date) }}
                </p>
            @else
                <p class="mt-0.5 text-[11px] font-semibold text-green-600">Selesai {{ $recommendation->closed_at?->locale('id')->translatedFormat('d M Y') }}</p>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Risk &amp; Priority</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                @foreach (['Risk' => $recommendation->risk_level, 'Priority' => $recommendation->priority] as $label => $level)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[11px] font-bold {{ $levelClasses[$level] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $levelDots[$level] ?? 'bg-gray-400' }}"></span> {{ $label }} {{ $level }}
                    </span>
                @endforeach
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">PIC · Direktorat</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <span class="inline-flex items-center px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-mono font-bold text-[11px]" title="{{ $recommendation->pic }}">{{ $picCode ?: '-' }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-50 border border-emerald-100 text-citilinkDarkGreen font-mono font-bold text-[11px]" title="{{ $directorateName }}">{{ $directorateCode ?: '-' }}</span>
            </div>
            <p class="mt-1.5 text-[11px] text-gray-500 truncate" title="{{ $recommendation->pic }}">{{ $recommendation->pic }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <div class="space-y-6 min-w-0">
            {{-- Temuan dari Matriks Tindak Lanjut Laporan --}}
            @if (filled($recommendation->temuan))
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden" data-rec-temuan>
                    <div class="px-6 py-4 border-b border-gray-100">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-citilinkGreen/15 text-citilinkDarkGreen flex items-center justify-center"><i class="fa-solid fa-magnifying-glass"></i></span>
                            Temuan (Matriks Tindak Lanjut)
                        </h3>
                    </div>
                    <div class="px-6 py-5">
                        <p class="text-sm font-bold text-gray-900 leading-snug">{{ $finding->title ?? '' }}</p>
                        <p class="mt-2 text-sm text-gray-800 leading-relaxed whitespace-pre-line text-justify">{{ $recommendation->temuan }}</p>
                    </div>
                </div>
            @endif

            {{-- Rekomendasi --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-6 py-4 border-b border-gray-100">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen flex items-center gap-2">
                        <span class="w-7 h-7 rounded-lg bg-citilinkGreen/15 text-citilinkDarkGreen flex items-center justify-center"><i class="fa-regular fa-lightbulb"></i></span>
                        Rekomendasi
                    </h3>
                    @if ($canEdit)
                        <div class="flex items-center gap-2">
                            <a href="{{ route('recommendations.edit', $recommendation) }}" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-pen"></i> Edit
                            </a>
                            @can('manage-data')
                            <form method="POST" action="{{ route('recommendations.destroy', $recommendation) }}" data-confirm="{{ "Hapus rekomendasi {$recommendation->rec_code}?" }}">
                                @csrf @method('DELETE')
                                <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 text-red-600 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                                    <i class="fa-regular fa-trash-can"></i> Hapus
                                </button>
                            </form>
                            @endcan
                        </div>
                    @endif
                </div>
                <div class="px-6 py-5">
                    @include('recommendations.partials.items', ['text' => $recommendation->recommendation])
                </div>
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-px bg-gray-100 border-t border-gray-100 text-sm">
                    <div class="bg-gray-50/60 px-6 py-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">PIC</dt>
                        <dd class="mt-0.5 font-semibold text-gray-900">{{ $recommendation->pic }}</dd>
                    </div>
                    <div class="bg-gray-50/60 px-6 py-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Group Divisi</dt>
                        <dd class="mt-0.5 font-semibold text-gray-900">{{ $finding->department->name ?? '-' }}</dd>
                    </div>
                    <div class="bg-gray-50/60 px-6 py-3">
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Direktorat</dt>
                        <dd class="mt-0.5 font-semibold text-gray-900">{{ $directorateName ?: '-' }}</dd>
                    </div>
                </dl>
            </div>

            {{-- Progres status + perbarui status --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen flex items-center gap-2 mb-5">
                    <span class="w-7 h-7 rounded-lg bg-citilinkGreen/15 text-citilinkDarkGreen flex items-center justify-center"><i class="fa-solid fa-route"></i></span>
                    Progres Tindak Lanjut
                </h3>

                <ol class="flex items-start">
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
                            <span class="mt-1.5 text-xs {{ $state === 'current' ? 'font-bold text-gray-900' : 'text-gray-500' }}">{{ $step }}</span>
                            <span class="text-[10px] text-gray-400">{{ Recommendation::STATUSES[$step] }}</span>
                        </li>
                    @endforeach
                </ol>

                <div class="mt-6 pt-5 border-t border-gray-100">
                    @if ($isClosed)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-green-50 border border-green-100 px-4 py-3">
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
                            <div class="flex flex-wrap gap-2 justify-end">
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

            {{-- Catatan tindak lanjut --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen flex items-center gap-2 mb-4">
                    <span class="w-7 h-7 rounded-lg bg-citilinkGreen/15 text-citilinkDarkGreen flex items-center justify-center"><i class="fa-solid fa-rotate-right"></i></span>
                    Tindak Lanjut
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @foreach ($followUps as $entry)
                        <div class="rounded-lg border border-gray-100 bg-gray-50/60 p-4">
                            <p class="flex items-center gap-2 text-[11px] font-bold text-gray-600">
                                <span class="w-6 h-6 rounded-md flex items-center justify-center {{ $entry['tone'] }}"><i class="{{ $entry['icon'] }} text-[11px]"></i></span>
                                {{ $entry['label'] }}
                            </p>
                            @if (filled($entry['text']))
                                <p class="mt-2 text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $entry['text'] }}</p>
                            @else
                                <p class="mt-2 text-xs text-gray-400 italic">Belum diisi.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <aside class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden text-sm">
                <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                    <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Rec ID</p>
                    <span class="font-mono font-bold text-citilinkDarkGreen">{{ $recommendation->rec_code }}</span>
                </div>
                <div class="px-5 py-4 space-y-3">
                    <div class="flex justify-between gap-3"><span class="text-xs text-gray-500"><i class="fa-regular fa-user w-4 text-gray-400"></i> Dibuat oleh</span><span class="font-semibold text-gray-800 text-right">{{ $recommendation->creator->name ?? '-' }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-xs text-gray-500"><i class="fa-solid fa-play w-4 text-gray-400"></i> Mulai ditindaklanjuti</span><span class="text-gray-700 text-right">{{ $fmt($recommendation->started_at) }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-xs text-gray-500"><i class="fa-solid fa-flag-checkered w-4 text-gray-400"></i> Closed</span><span class="text-gray-700 text-right">{{ $fmt($recommendation->closed_at) }}</span></div>
                </div>
            </div>

            @if ($finding)
                <a @if ($canOpenAudit) href="{{ route('findings.show', $finding) }}" @endif class="group block bg-white rounded-xl border border-gray-200 {{ $canOpenAudit ? 'hover:border-citilinkGreen' : '' }} shadow-sm p-5 transition">
                    <p class="flex items-center justify-between text-[10px] font-bold tracking-wider text-gray-400 uppercase">
                        Temuan Terkait @if ($canOpenAudit)<i class="fa-solid fa-arrow-up-right-from-square text-gray-300 group-hover:text-citilinkDarkGreen"></i>@endif
                    </p>
                    <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-2">{{ $finding->nomor_dts }}</p>
                    <p class="text-sm font-bold text-gray-900 leading-snug">{{ $finding->title }}</p>
                    @php $risk = Finding::SEVERITIES[$finding->severity] ?? $finding->severity; @endphp
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $levelClasses[$risk] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">Risk {{ $risk }}</span>
                        <span class="inline-flex px-1.5 py-0.5 rounded border border-gray-200 bg-gray-50 text-gray-600 text-[10px] font-bold">{{ str_replace('_', ' ', $finding->status) }}</span>
                    </div>
                    @if ($finding->spt)
                        <p class="text-[11px] text-gray-500 mt-2"><i class="fa-regular fa-file-lines mr-1 text-gray-400"></i>SPT {{ $finding->spt->nomor_surat }}</p>
                    @endif
                </a>

                @if ($finding->workingPaper && $canOpenAudit)
                    <a href="{{ route('working-papers.show', $finding->workingPaper) }}" class="group block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
                        <p class="flex items-center justify-between text-[10px] font-bold tracking-wider text-gray-400 uppercase">
                            Kertas Kerja Sumber <i class="fa-solid fa-arrow-up-right-from-square text-gray-300 group-hover:text-citilinkDarkGreen"></i>
                        </p>
                        <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-2">{{ $finding->workingPaper->wp_code }}</p>
                        <p class="text-sm font-bold text-gray-900 leading-snug">{{ $finding->workingPaper->title }}</p>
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
                        <div class="rounded-lg border border-dashed border-gray-200 py-5 text-center">
                            <i class="fa-regular fa-folder-open text-xl text-gray-300"></i>
                            <p class="mt-1 text-xs text-gray-400">Belum ada bukti yang diunggah.</p>
                        </div>
                    @endforelse
                </div>

                @if ($finding->recommendations->count() > 1)
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                        <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-2">Rekomendasi Lain atas Temuan Ini</p>
                        @foreach ($finding->recommendations->where('id', '!=', $recommendation->id) as $other)
                            @php $otherStatus = $other->display_status; @endphp
                            <a href="{{ route('recommendations.show', $other) }}" class="flex items-center justify-between gap-2 py-1.5 text-xs hover:underline">
                                <span class="font-mono font-bold text-citilinkDarkGreen">{{ $other->rec_code }}</span>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $statusMeta[$otherStatus]['badge'] ?? '' }}">{{ $otherStatus }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endif
        </aside>
    </div>
</x-app-layout>
