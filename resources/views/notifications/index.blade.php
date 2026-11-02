<x-app-layout>
    @php
        $tones = [
            'emerald' => 'bg-emerald-100 text-emerald-700',
            'blue' => 'bg-blue-100 text-blue-700',
            'amber' => 'bg-amber-100 text-amber-700',
            'purple' => 'bg-purple-100 text-purple-700',
            'rose' => 'bg-rose-100 text-rose-700',
            'gray' => 'bg-gray-100 text-gray-600',
        ];
        $tabs = [
            'all' => ['label' => 'Semua', 'icon' => 'fa-inbox'],
            'unread' => ['label' => 'Belum dibaca', 'icon' => 'fa-envelope'],
            'read' => ['label' => 'Sudah dibaca', 'icon' => 'fa-envelope-open'],
            'important' => ['label' => 'Penting', 'icon' => 'fa-star'],
        ];
        $empty = [
            'all' => 'Belum ada notifikasi. Aktivitas SPT, temuan, tindak lanjut, dan LHP yang melibatkan Anda akan muncul di sini.',
            'unread' => 'Tidak ada notifikasi yang belum dibaca.',
            'read' => 'Belum ada notifikasi yang sudah dibaca.',
            'important' => 'Tidak ada notifikasi penting.',
        ];
    @endphp

    <x-feature-banner
        badge="Pusat Notifikasi"
        icon="fa-solid fa-bell"
        title="Notifikasi Anda"
        description="Seluruh pemberitahuan aktivitas audit yang melibatkan Anda: persetujuan SPT, penugasan tim, temuan baru, perubahan status tindak lanjut, dan penerbitan LHP."
    >
        <x-slot name="actions">
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" @disabled($unreadCount === 0)
                    class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 disabled:opacity-50 disabled:cursor-not-allowed text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-check-double"></i> Tandai semua dibaca
                </button>
            </form>
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="p-4 border-b border-gray-100 bg-gray-50 flex flex-wrap items-center justify-between gap-3">
            <nav class="flex flex-wrap gap-1.5" aria-label="Filter notifikasi">
                @foreach ($tabs as $key => $tab)
                    <a href="{{ route('notifications.index', $key === 'all' ? [] : ['filter' => $key]) }}"
                        class="px-3.5 py-2 rounded-lg text-xs font-bold transition inline-flex items-center gap-1.5 {{ $filter === $key ? 'bg-citilinkDarkGreen text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:border-citilinkGreen hover:text-citilinkDarkGreen' }}">
                        <i class="fa-solid {{ $tab['icon'] }} text-[11px]"></i> {{ $tab['label'] }}
                        <span class="{{ $filter === $key ? 'bg-white/20' : 'bg-gray-100' }} px-1.5 py-0.5 rounded-md text-[10px]">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>
            <span class="text-xs text-gray-500">
                <span class="font-bold text-gray-700">{{ $unreadCount }}</span> belum dibaca
            </span>
        </div>

        <div class="divide-y divide-gray-100">
            @forelse ($items as $item)
                <div class="relative flex items-start gap-4 px-5 py-4 transition {{ $item['read'] ? 'hover:bg-gray-50' : 'bg-emerald-50/50 hover:bg-emerald-50' }}">
                    @unless ($item['read'])
                        <span class="absolute left-0 top-0 bottom-0 w-1 bg-citilinkGreen"></span>
                    @endunless

                    <div class="w-11 h-11 rounded-xl {{ $tones[$item['tone']] ?? $tones['gray'] }} flex items-center justify-center shrink-0">
                        <i class="fa-solid {{ $item['icon'] }}"></i>
                    </div>

                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap mb-1">
                            <span class="text-[10px] font-extrabold uppercase tracking-wide text-gray-600 bg-gray-100 px-2 py-0.5 rounded-md">{{ $item['label'] }}</span>
                            @if ($item['important'])
                                <span class="text-[10px] font-bold text-red-700 bg-red-50 border border-red-200 px-2 py-0.5 rounded-md"><i class="fa-solid fa-star text-[9px] mr-0.5"></i>Penting</span>
                            @endif
                            @unless ($item['read'])
                                <span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-md">Baru</span>
                            @endunless
                            <span class="ml-auto text-xs text-gray-400 whitespace-nowrap" title="{{ $item['created_at'] }}">{{ $item['time'] }}</span>
                        </div>

                        <a href="{{ $item['open_url'] }}" class="block text-sm leading-snug hover:text-citilinkDarkGreen transition {{ $item['read'] ? 'font-semibold text-gray-700' : 'font-bold text-gray-900' }}">
                            {{ $item['title'] }}
                        </a>
                        <p class="text-sm text-gray-600 mt-1 leading-relaxed break-words">
                            {{ $item['message'] }}
                            @if ($item['actor'])
                                <span class="text-gray-400">· oleh {{ $item['actor'] }}</span>
                            @endif
                        </p>

                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <a href="{{ $item['open_url'] }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-[11px] font-bold rounded-lg transition">
                                Buka detail <i class="fa-solid fa-arrow-right text-[9px]"></i>
                            </a>
                            @if ($item['read'])
                                <span class="text-[11px] text-gray-400 font-medium inline-flex items-center gap-1"><i class="fa-solid fa-check-double text-[10px]"></i> Sudah dibaca</span>
                            @else
                                <form method="POST" action="{{ $item['read_url'] }}">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold rounded-lg transition">
                                        <i class="fa-solid fa-check text-[10px]"></i> Tandai dibaca
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-14 px-6">
                    <div class="w-14 h-14 mx-auto mb-3 rounded-2xl bg-gray-100 text-gray-400 flex items-center justify-center">
                        <i class="fa-solid fa-bell-slash text-xl"></i>
                    </div>
                    <p class="text-sm font-bold text-gray-700">Tidak ada notifikasi</p>
                    <p class="text-xs text-gray-400 mt-1 max-w-md mx-auto">{{ $empty[$filter] }}</p>
                </div>
            @endforelse
        </div>

        {{ $notifications->links(null, ['label' => 'notifikasi']) }}
    </div>
</x-app-layout>
