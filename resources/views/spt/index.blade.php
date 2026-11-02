<x-app-layout>
    <x-feature-banner
        title="Surat Perintah Tugas (SPT)"
        description="Kelola, terbitkan, dan pantaulah Surat Perintah Tugas (SPT) untuk penugasan tim auditor internal Citilink Indonesia sesuai standar Internal Audit Manual (IAM) 2023."
    >
        {{-- SPT hanya dibuat lewat "Add Draft Annual Audit" (oleh Penyelia Annual Audit); tidak ada SPT tanpa Annual Audit --}}
        <x-slot name="actions">
            @php
                $planRows = $auditPlans->map(fn ($plan) => [
                    'id' => $plan->id,
                    'code' => $plan->nomor_pkpt,
                    'title' => $plan->title,
                    'type' => $plan->typeLabel(),
                    'spt_type' => $plan->sptType(),
                    'department' => $plan->division->name ?? '-',
                    'priority' => $plan->priority_label,
                    'status' => $plan->status,
                    'spt_count' => $plan->spts_count,
                    'penyelia' => $plan->penyelia?->name,
                    // Terkunci bila sudah punya SPT (tidak ada SPT kedua) atau user bukan Penyelia Annual Audit ini
                    'locked' => $plan->spts_count > 0 || ! $plan->canCreateSpt(auth()->user()),
                    'lock_reason' => match (true) {
                        $plan->spts_count > 0 => 'SPT sudah dibuat',
                        $plan->penyelia_id === null => 'Penyelia belum ditetapkan',
                        default => 'Hanya Penyelia',
                    },
                    'url' => route('spt.create', ['audit_plan' => $plan->id]),
                ])->values();
            @endphp
            <div x-data="{ open: false, search: '', plans: @js($planRows),
                    get filtered() {
                        const q = this.search.trim().toLowerCase();
                        return this.plans.filter(p => !q || [p.code, p.title, p.type, p.department, p.priority, p.status].some(v => (v || '').toLowerCase().includes(q)));
                    } }"
                @keydown.escape.window="open = false">
                <button type="button" @click="open = true"
                    class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-black rounded-xl border border-white/25 transition flex items-center gap-2">
                    <i class="fa-solid fa-calendar-check"></i> Add Draft Annual Audit
                </button>

                <!-- Modal pilih Annual Audit -->
                <template x-teleport="body">
                    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="open = false">
                        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[85vh] flex flex-col overflow-hidden text-gray-800">
                            <div class="px-6 py-4 bg-citilinkDarkGreen text-white flex items-start justify-between gap-4">
                                <div>
                                    <h3 class="text-sm font-black">Add Draft Annual Audit</h3>
                                    <p class="text-[11px] text-emerald-100/90 mt-0.5">Pilih Annual Audit (Planned / In Progress) sebagai dasar draft SPT. SPT hanya dapat dibuat oleh Penyelia yang ditetapkan pada Annual Audit; yang sudah memiliki SPT tidak dapat dipilih lagi. Tipe Annual Audit menentukan form: PKPT (DA-001SPT), Desk Audit (DA-002SPT), atau Special Audit (DA-003SPT).</p>
                                </div>
                                <button type="button" @click="open = false" class="text-white/70 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                            </div>
                            <div class="px-6 py-3 border-b border-gray-100">
                                <div class="relative">
                                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                                    <input type="search" x-model="search" placeholder="Cari nomor, program kerja audit, tipe, Group Divisi..."
                                        class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
                                </div>
                            </div>
                            <div class="flex-1 overflow-y-auto divide-y divide-gray-100">
                                <template x-for="plan in filtered" :key="plan.id">
                                    <a :href="plan.locked ? null : plan.url" :aria-disabled="plan.locked" @click="plan.locked && $event.preventDefault()"
                                        :title="plan.locked ? plan.lock_reason : ''"
                                        class="flex items-center gap-4 px-6 py-3.5 transition group"
                                        :class="plan.locked ? 'bg-gray-50 cursor-not-allowed opacity-60' : 'hover:bg-emerald-50/60'">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-mono text-[11px] font-bold text-citilinkDarkGreen" x-text="plan.code"></span>
                                                <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase"
                                                    :class="{ 'PKPT': 'bg-emerald-100 text-citilinkDarkGreen', 'Desk Audit': 'bg-blue-100 text-blue-700', 'Special Audit': 'bg-amber-100 text-amber-700' }[plan.type]"
                                                    x-text="plan.type + ' · ' + plan.spt_type"></span>
                                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-gray-100 text-gray-600" x-text="plan.status"></span>
                                                <template x-if="plan.spt_count > 0">
                                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-50 text-sky-700" x-text="plan.spt_count + ' SPT sudah dibuat'"></span>
                                                </template>
                                            </div>
                                            <p class="mt-1 text-sm font-bold text-gray-900" :class="plan.locked ? '' : 'group-hover:text-citilinkDarkGreen'" x-text="plan.title"></p>
                                            <p class="text-[11px] text-gray-500">
                                                <i class="fa-solid fa-building mr-0.5"></i> <span x-text="plan.department"></span> ·
                                                <i class="fa-solid fa-flag mr-0.5"></i> Prioritas <span x-text="plan.priority"></span> ·
                                                <i class="fa-solid fa-user-tie mr-0.5"></i> Penyelia <span x-text="plan.penyelia || 'belum ditetapkan'"></span>
                                            </p>
                                        </div>
                                        <span x-show="!plan.locked" class="shrink-0 px-3 py-1.5 rounded-lg bg-citilinkDarkGreen text-white text-[11px] font-bold opacity-80 group-hover:opacity-100">Buat Draft SPT <i class="fa-solid fa-arrow-right text-[9px]"></i></span>
                                        <span x-show="plan.locked" class="shrink-0 px-3 py-1.5 rounded-lg bg-gray-200 text-gray-500 text-[11px] font-bold"><i class="fa-solid fa-lock text-[9px] mr-1"></i> <span x-text="plan.lock_reason"></span></span>
                                    </a>
                                </template>
                                <template x-if="filtered.length === 0">
                                    <div class="px-6 py-12 text-center text-sm text-gray-500">
                                        <i class="fa-regular fa-calendar-xmark text-2xl text-gray-300 mb-2 block"></i>
                                        <p x-text="plans.length ? 'Tidak ada Annual Audit yang cocok dengan pencarian.' : 'Belum ada Annual Audit berstatus Planned / In Progress.'"></p>
                                        <a x-show="!plans.length" href="{{ route('audit-plans.create') }}" class="mt-2 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">Buat Annual Audit terlebih dahulu</a>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if (session('warning'))
        <div class="mb-6 bg-amber-50 text-amber-800 p-4 rounded-lg shadow-sm border border-amber-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i> {{ session('warning') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-6 bg-red-50 text-red-800 p-4 rounded-lg shadow-sm border border-red-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-red-600"></i> {{ session('error') }}
        </div>
    @endif

    <div x-data="amsRowTable()" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden min-h-[480px] flex flex-col justify-between">
        <div>
            <div class="p-4 sm:p-5 border-b border-gray-100 bg-gray-50 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <h3 class="font-bold text-gray-700 text-sm flex items-center gap-2">
                    <i class="fa-solid fa-list text-citilinkDarkGreen"></i> Daftar Surat Perintah Tugas
                </h3>
                <div class="flex items-center gap-3">
                    <div class="relative w-full sm:w-72">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari di tabel SPT (No, Judul, Tim, Status)..." class="w-full pl-9 pr-3 py-1.5 bg-white border border-gray-200 rounded-lg text-xs focus:ring-2 focus:ring-citilinkGreen focus:border-citilinkGreen transition shadow-2xs">
                    </div>
                    <span class="text-xs font-semibold text-gray-500 bg-white px-3 py-1.5 rounded-lg border border-gray-200 shrink-0 shadow-2xs">Total: {{ count($spts) }} Dokumen</span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-4 px-6">No. SPT</th>
                            <th class="py-4 px-6">Perihal / Judul Audit</th>
                            <th class="py-4 px-6">Group Divisi</th>
                            <th class="py-4 px-6">Tanggal Penugasan</th>
                            <th class="py-4 px-6">Penyelia</th>
                            <th class="py-4 px-6">Ditugaskan Oleh</th>
                            <th class="py-4 px-6">Status</th>
                            <th class="py-4 px-6">SPT Bertanda Tangan</th>
                            <th class="py-4 px-6 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                        @forelse($spts as $spt)
                            @php
                                $currentUser = auth()->user();
                                $isApprover = $spt->isApprover($currentUser);
                                $canReview = $spt->isReviewParticipant($currentUser);
                            @endphp
                            <tr class="hover:bg-gray-50/80 transition">
                                <td class="py-4 px-6 font-mono font-bold text-citilinkDarkGreen">{{ $spt->nomor_surat }}</td>
                                <td class="py-4 px-6 font-semibold text-gray-900">{{ $spt->perihal ?? 'Audit Internal Operasional' }}</td>
                                <td class="py-4 px-6">
                                    @if ($spt->department)
                                        {{ $spt->department->name }}
                                    @else
                                        <span class="text-gray-400 italic">Belum ditentukan</span>
                                    @endif
                                </td>
                                <td class="py-4 px-6 whitespace-nowrap">
                                    {{ \Carbon\Carbon::parse($spt->tanggal_surat)->format('d M Y') }}
                                </td>
                                <td class="py-4 px-6">
                                    @if ($spt->penyelia)
                                        <div class="flex items-center gap-2.5 min-w-[12rem]">
                                            <x-user-avatar :user="$spt->penyelia" class="h-8 w-8 rounded-full text-[10px]" />
                                            <div class="min-w-0">
                                                <div class="font-semibold text-gray-800 leading-snug">{{ $spt->penyelia->name }}</div>
                                                @if ($spt->penyelia->employee_code)
                                                    <div class="text-[10px] text-gray-500 font-mono">NIP {{ $spt->penyelia->employee_code }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        <span class="text-gray-400 italic">Belum ditentukan</span>
                                    @endif
                                </td>
                                <td class="py-4 px-6 min-w-[9rem]">
                                    @if ($spt->ditugaskan_oleh)
                                        <span class="font-semibold text-gray-800">{{ $spt->ditugaskan_oleh }}</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-4 px-6">
                                    @if ($spt->isCompleted())
                                        <span class="inline-flex items-center gap-[0.4em] whitespace-nowrap leading-none bg-citilinkDarkGreen text-white font-bold px-[0.9em] py-[0.5em] rounded-full text-[10px]"><i class="fa-solid fa-flag-checkered w-[1em] text-[1em] leading-none text-center"></i><span>COMPLETED</span></span>
                                    @elseif($spt->status === 'APPROVED')
                                        <span class="inline-flex items-center gap-[0.4em] whitespace-nowrap leading-none bg-green-100 text-citilinkDarkGreen font-bold px-[0.9em] py-[0.5em] rounded-full text-[10px]"><i class="fa-solid fa-circle-check w-[1em] text-[1em] leading-none text-center"></i><span>APPROVED</span></span>
                                    @else
                                        <span class="inline-flex items-center gap-[0.4em] whitespace-nowrap leading-none bg-amber-100 text-amber-800 font-bold px-[0.9em] py-[0.5em] rounded-full text-[10px]"><i class="fa-solid fa-clock-rotate-left w-[1em] text-[1em] leading-none text-center"></i><span>REVIEW</span></span>
                                        @if ($spt->open_comments_count)
                                            <div class="mt-1.5 inline-flex items-center gap-1 whitespace-nowrap text-[10px] font-semibold text-amber-700"><i class="fa-regular fa-comment-dots"></i> {{ $spt->open_comments_count }} komentar terbuka</div>
                                        @endif
                                    @endif
                                </td>
                                {{-- SPT bertanda tangan basah: diunggah Penyelia SPT setelah SPT disetujui (→ Completed) --}}
                                <td class="py-4 px-6 min-w-[10rem]" data-spt-signed>
                                    @if ($spt->signed_file_path)
                                        <a href="{{ route('spt.signed', $spt) }}" target="_blank" class="inline-flex items-center gap-1.5 font-semibold text-citilinkDarkGreen hover:underline" title="{{ $spt->signed_file_name }}">
                                            <i class="fa-solid fa-file-signature"></i> Lihat File
                                        </a>
                                        <div class="text-[10px] text-gray-400 mt-0.5">{{ $spt->signed_uploaded_at?->locale('id')->translatedFormat('d M Y H:i') }}</div>
                                        @if ($spt->canUploadSigned(auth()->user()))
                                            <form method="POST" action="{{ route('spt.signed.store', $spt) }}" enctype="multipart/form-data" class="inline">
                                                @csrf
                                                <label class="inline-flex items-center gap-1 text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen cursor-pointer whitespace-nowrap">
                                                    <i class="fa-solid fa-rotate"></i> Ganti file
                                                    <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.submit()">
                                                </label>
                                            </form>
                                        @endif
                                    @elseif ($spt->canUploadSigned(auth()->user()))
                                        <form method="POST" action="{{ route('spt.signed.store', $spt) }}" enctype="multipart/form-data" class="inline">
                                            @csrf
                                            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer whitespace-nowrap transition">
                                                <i class="fa-solid fa-upload"></i> Upload SPT TTD
                                                <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.submit()">
                                            </label>
                                        </form>
                                        <div class="text-[10px] text-gray-400 mt-1">PDF / PNG / JPG, maks. 10 MB</div>
                                    @elseif ($spt->status === 'APPROVED')
                                        <span class="text-[11px] text-amber-700 whitespace-nowrap"><i class="fa-solid fa-hourglass-half"></i> Belum diunggah</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-4 px-6 text-center">
                                    @if($spt->status === 'APPROVED')
                                        <a href="{{ route('spt.show', $spt->id) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-lg transition text-[11px]">
                                            <i class="fa-solid fa-eye text-blue-600"></i> Cetak / Detail
                                        </a>
                                    @else
                                        @if($canReview)
                                            <div class="flex items-center justify-center gap-2">
                                                <a href="{{ route('spt.show', $spt->id) }}" class="inline-flex items-center gap-1 whitespace-nowrap px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold rounded-lg transition text-[11px] border border-blue-200">
                                                    <i class="fa-solid fa-comments text-blue-600"></i> Review
                                                </a>
                                                @if($isApprover)
                                                <form action="{{ route('spt.approve', $spt->id) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" onclick="return confirm('Apakah Anda yakin ingin menyetujui (Approve) SPT ini?')" class="inline-flex items-center gap-1 px-3 py-1.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen font-bold rounded-lg transition text-[11px] shadow-sm cursor-pointer">
                                                        <i class="fa-solid fa-check-double"></i> Setujui
                                                    </button>
                                                </form>
                                                @endif
                                            </div>
                                        @else
                                            <button type="button" disabled title="Menunggu Approval Penanggungjawab" class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-gray-100 text-gray-400 font-semibold rounded-lg text-[11px] cursor-not-allowed opacity-60">
                                                <i class="fa-solid fa-lock text-gray-400"></i> Cetak / Detail
                                            </button>
                                        @endif
                                    @endif
                                    {{-- Edit SPT hanya dari dalam halaman review / detail; di daftar hanya Hapus (Administrator) --}}
                                    @can('manage-data')
                                        <div class="mt-2 flex items-center justify-center gap-2">
                                            <form action="{{ route('spt.destroy', $spt) }}" method="POST" class="inline" onsubmit="return confirm(@js("Hapus SPT {$spt->nomor_surat}?"))">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 font-semibold rounded-lg transition text-[11px]">
                                                    <i class="fa-solid fa-trash-can"></i> Hapus
                                                </button>
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip>
                                <td colspan="9" class="text-center py-24 text-gray-400">
                                    <div class="w-16 h-16 rounded-full bg-gray-100 mx-auto flex items-center justify-center">
                                        <i class="fa-regular fa-folder-open text-3xl text-gray-400"></i>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                        <tr data-pager-skip x-show="rows.length && !matches.length" x-cloak>
                            <td colspan="9" class="text-center py-12 text-sm text-gray-400">Tidak ada SPT yang cocok dengan pencarian.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <x-table-pager items="matches" label="SPT" />
    </div>
</x-app-layout>
