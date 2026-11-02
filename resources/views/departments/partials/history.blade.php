{{-- Riwayat perubahan Group Divisi / Direktorat (halaman Edit). Variabel: $history dari historyEntries(). Versi side panel: x-history-timeline. --}}
@forelse ($history as $entry)
    <div class="relative pl-6 pb-4 last:pb-0 border-l-2 {{ $loop->last ? 'border-transparent' : 'border-gray-200' }}" data-history-entry>
        <span class="absolute -left-[7px] top-0.5 w-3 h-3 rounded-full ring-4 ring-white {{ ['Dibuat' => 'bg-citilinkGreen', 'Diubah' => 'bg-amber-500', 'Dihapus' => 'bg-red-500'][$entry['action']] ?? 'bg-violet-500' }}"></span>
        <p class="text-xs text-gray-800">
            <span class="font-bold">{{ $entry['action'] }}</span> oleh <span class="font-bold">{{ $entry['user'] }}</span>
        </p>
        <p class="text-[11px] text-gray-500">{{ $entry['at'] }}</p>
        @if (filled($entry['meta'] ?? null))
            <p class="text-[11px] font-semibold text-violet-700">{{ $entry['meta'] }}</p>
        @endif

        @if ($entry['changes'])
            <ul class="mt-2 space-y-1">
                @foreach ($entry['changes'] as $change)
                    <li class="text-[11px] text-gray-700">
                        <span class="font-semibold">{{ $change['field'] }}:</span>
                        <span class="line-through text-red-600/80">{{ filled($change['before']) ? $change['before'] : '(kosong)' }}</span>
                        <i class="fa-solid fa-arrow-right text-[9px] text-gray-400 mx-0.5"></i>
                        <span class="font-semibold text-emerald-700">{{ filled($change['after']) ? $change['after'] : '(kosong)' }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if (filled($entry['note']))
            <p class="mt-2 text-[11px] text-gray-700 bg-gray-50 border border-gray-100 rounded-md px-2.5 py-1.5 whitespace-pre-line"><span class="font-semibold">Catatan:</span> {{ $entry['note'] }}</p>
        @endif
    </div>
@empty
    <p class="text-xs text-gray-400">Belum ada riwayat perubahan. Perubahan berikutnya akan tercatat di sini.</p>
@endforelse
