<x-app-layout>
    <x-feature-banner
        title="Monitoring Tindak Lanjut (BATL)"
        description="Pemantauan, verifikasi status, dan evaluasi penyelesaian tindak lanjut atas rekomendasi hasil audit internal oleh Group Divisi sesuai Standar IAM 2023 Bab 7."
    />

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="amsRowTable()" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="p-4 border-b border-gray-100 bg-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-700 text-sm"><i class="fa-solid fa-square-check mr-2 text-citilinkDarkGreen"></i> Matriks Pemantauan Tindak Lanjut Rekomendasi</h3>
            <span class="text-xs text-gray-500">Total: {{ count($findings) }} Rekomendasi</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                        <th class="py-3 px-4">No. Temuan</th>
                        <th class="py-3 px-4">Judul Temuan & Rekomendasi</th>
                        <th class="py-3 px-4">Group Divisi</th>
                        <th class="py-3 px-4">Target Selesai</th>
                        <th class="py-3 px-4">Status Pemantauan</th>
                        <th class="py-3 px-4 text-center">Aksi Verifikasi</th>
                    </tr>
                </thead>
                <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                    @forelse($findings as $finding)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="py-3 px-4 font-mono font-bold text-citilinkDarkGreen">{{ $finding->nomor_dts ?? 'DTS-001' }}</td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-gray-900 mb-1">{{ $finding->title }}</div>
                                <div class="text-[11px] text-gray-600 bg-gray-50 p-2 rounded border border-gray-200"><i class="fa-solid fa-comment-dots text-citilinkGreen mr-1"></i> {{ Str::limit($finding->rekomendasi, 120) }}</div>
                            </td>
                            <td class="py-3 px-4 font-medium">{{ $finding->department->name ?? '-' }}</td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                @if($finding->target_selesai)
                                    <span class="font-bold {{ \Carbon\Carbon::parse($finding->target_selesai)->isPast() && $finding->status !== 'CLOSED' ? 'text-red-600' : 'text-gray-800' }}">
                                        {{ \Carbon\Carbon::parse($finding->target_selesai)->format('d M Y') }}
                                    </span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                @if($finding->status === 'CLOSED')
                                    <span class="bg-green-100 text-citilinkDarkGreen font-bold px-2.5 py-1 rounded-full text-[10px]"><i class="fa-solid fa-circle-check mr-1"></i> CLOSED (SELESAI)</span>
                                @elseif($finding->status === 'OVERDUE' || (\Carbon\Carbon::parse($finding->target_selesai)->isPast() && $finding->status !== 'CLOSED'))
                                    <span class="bg-red-100 text-red-700 font-bold px-2.5 py-1 rounded-full text-[10px]"><i class="fa-solid fa-triangle-exclamation mr-1"></i> OVERDUE</span>
                                @else
                                    <span class="bg-yellow-100 text-yellow-800 font-bold px-2.5 py-1 rounded-full text-[10px]"><i class="fa-solid fa-spinner fa-spin mr-1"></i> IN_PROGRESS</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                <form action="{{ route('tindak-lanjut.update', $finding->id) }}" method="POST" class="inline-flex items-center gap-1">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" onchange="this.form.submit()" class="border-gray-300 rounded text-xs py-1 px-2 focus:border-citilinkGreen">
                                        <option value="DTS_ISSUED" {{ $finding->status == 'DTS_ISSUED' ? 'selected' : '' }}>PROSES</option>
                                        <option value="CLOSED" {{ $finding->status == 'CLOSED' ? 'selected' : '' }}>CLOSED (SELESAI)</option>
                                        <option value="OVERDUE" {{ $finding->status == 'OVERDUE' ? 'selected' : '' }}>OVERDUE</option>
                                    </select>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr data-pager-skip>
                            <td colspan="6" class="text-center py-8 text-gray-400">
                                <i class="fa-regular fa-folder-open text-3xl mb-2 block"></i>
                                Belum ada rekomendasi yang perlu dipantau.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pager items="matches" label="rekomendasi" />
    </div>
</x-app-layout>
