@use('App\Models\WorkCalendar')
<x-app-layout>
    @php
        $cellClasses = [
            WorkCalendar::WORKING => 'bg-white text-gray-800 border-gray-200 hover:border-citilinkGreen',
            WorkCalendar::WEEKEND => 'bg-gray-100 text-gray-400 border-gray-100',
            WorkCalendar::HOLIDAY => 'bg-red-50 text-red-700 border-red-200 font-bold',
            WorkCalendar::COMPANY_HOLIDAY => 'bg-amber-50 text-amber-700 border-amber-200 font-bold',
        ];
        $dotClasses = [
            WorkCalendar::WORKING => 'bg-white border border-gray-300',
            WorkCalendar::WEEKEND => 'bg-gray-200',
            WorkCalendar::HOLIDAY => 'bg-red-200',
            WorkCalendar::COMPANY_HOLIDAY => 'bg-amber-200',
        ];
        $badgeClasses = [
            WorkCalendar::WORKING => 'bg-emerald-100 text-emerald-700',
            WorkCalendar::WEEKEND => 'bg-gray-100 text-gray-600',
            WorkCalendar::HOLIDAY => 'bg-red-100 text-red-700',
            WorkCalendar::COMPANY_HOLIDAY => 'bg-amber-100 text-amber-700',
        ];
    @endphp

    <x-feature-banner
        badge="KALENDER KERJA"
        icon="fa-solid fa-calendar-days"
        title="Kalender Kerja {{ $year }}"
        description="Sumber data perhitungan hari kerja: Senin–Jumat hari kerja, Sabtu–Minggu akhir pekan, ditambah hari libur nasional, cuti bersama, dan libur khusus perusahaan."
    >
        <x-slot name="actions">
            {{-- Export hari libur: Super Admin (Backend Panel) --}}
            @include('backend.partials.export-button', ['dataset' => 'calendar', 'label' => 'Export Hari Libur'])
            <a href="{{ route('workdays.index') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                <i class="fa-solid fa-calculator"></i> Hitung Hari Kerja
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

    <div x-data="{ day: null, open(el) { this.day = { ...el.dataset } }, close() { this.day = null } }" @keydown.escape.window="close()">
        <!-- Pilih tahun -->
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <a href="{{ route('calendar.index', ['year' => $year - 1]) }}" class="w-9 h-9 rounded-lg bg-white border border-gray-200 hover:border-citilinkGreen flex items-center justify-center text-gray-600" title="Tahun sebelumnya"><i class="fa-solid fa-chevron-left text-xs"></i></a>
                <span class="px-4 h-9 rounded-lg bg-white border border-gray-200 flex items-center text-sm font-black text-gray-900">{{ $year }}</span>
                <a href="{{ route('calendar.index', ['year' => $year + 1]) }}" class="w-9 h-9 rounded-lg bg-white border border-gray-200 hover:border-citilinkGreen flex items-center justify-center text-gray-600" title="Tahun berikutnya"><i class="fa-solid fa-chevron-right text-xs"></i></a>
                @if ($availableYears->isNotEmpty())
                    <span class="ml-2 text-xs text-gray-500">Tersedia:</span>
                    @foreach ($availableYears as $available)
                        <a href="{{ route('calendar.index', ['year' => $available]) }}"
                            class="px-2.5 py-1 rounded-md text-xs font-bold {{ $available == $year ? 'bg-citilinkDarkGreen text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-citilinkGreen' }}">{{ $available }}</a>
                    @endforeach
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600">
                @foreach (WorkCalendar::STATUSES as $status => $meta)
                    <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded {{ $dotClasses[$status] }}"></span> {{ $meta['label'] }}</span>
                @endforeach
            </div>
        </div>

        @if (! $hasCalendar)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-10 text-center">
                <div class="w-14 h-14 mx-auto mb-3 rounded-2xl bg-amber-50 text-amber-500 flex items-center justify-center"><i class="fa-solid fa-calendar-xmark text-xl"></i></div>
                <p class="text-sm font-bold text-gray-800">Kalender kerja untuk tahun {{ $year }} belum tersedia.</p>
                <p class="text-xs text-gray-500 mt-1">Silakan generate kalender terlebih dahulu agar perhitungan hari kerja dapat dilakukan.</p>
                @if ($isAdmin)
                    <form method="POST" action="{{ route('calendar.generate') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <button class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                            <i class="fa-solid fa-wand-magic-sparkles"></i> Generate Kalender {{ $year }}
                        </button>
                    </form>
                @else
                    <p class="text-xs text-gray-500 mt-3">Hubungi Admin untuk membuat kalender tahun ini.</p>
                @endif
            </div>
        @else
            <div class="grid grid-cols-1 xl:grid-cols-[1fr_20rem] gap-6 items-start">
                <!-- 12 bulan -->
                <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-4">
                    @foreach ($months as $month)
                        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                            <h3 class="text-sm font-black text-gray-900 mb-3">{{ $month['name'] }}</h3>
                            <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-bold text-gray-400 mb-1">
                                @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $dayName)
                                    <span>{{ $dayName }}</span>
                                @endforeach
                            </div>
                            <div class="grid grid-cols-7 gap-1">
                                @for ($i = 0; $i < $month['offset']; $i++)
                                    <span></span>
                                @endfor
                                @foreach ($month['days'] as $day)
                                    @php $title = $day->date->locale('id')->translatedFormat('l, d F Y').' — '.($day->description ?: WorkCalendar::STATUSES[$day->status]['label']); @endphp
                                    <button type="button" title="{{ $title }}"
                                        class="aspect-square rounded-md border text-xs flex items-center justify-center transition {{ $cellClasses[$day->status] }} {{ $isAdmin ? 'cursor-pointer hover:ring-2 hover:ring-citilinkGreen/40' : 'cursor-default' }}"
                                        @if ($isAdmin)
                                            data-id="{{ $day->id }}" data-label="{{ $day->date->locale('id')->translatedFormat('l, d F Y') }}"
                                            data-status="{{ $day->status }}" data-description="{{ $day->description }}"
                                            @click="open($el)"
                                        @endif>{{ $day->date->day }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Panel samping -->
                <div class="space-y-4 xl:sticky xl:top-0">
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                        <h3 class="text-sm font-black text-gray-900 mb-3">Ringkasan {{ $year }}</h3>
                        <dl class="grid grid-cols-2 gap-2 text-xs">
                            @foreach (WorkCalendar::STATUSES as $status => $meta)
                                <div class="rounded-lg p-2.5 {{ $badgeClasses[$status] }}">
                                    <dt class="font-semibold">{{ $meta['short'] }}</dt>
                                    <dd class="text-xl font-black">{{ $summary[$status] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>

                    @if ($isAdmin)
                        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                            <h3 class="text-sm font-black text-gray-900 mb-2"><i class="fa-solid fa-flag text-red-600 mr-1"></i> Libur Nasional {{ $year }}</h3>
                            @if ($nationalHolidays)
                                <p class="text-[11px] text-gray-600 leading-relaxed">
                                    {{ count($nationalHolidays['holidays']) }} libur nasional & {{ count($nationalHolidays['joint_leave']) }} cuti bersama resmi.
                                    <span class="block text-gray-400 mt-0.5">{{ $nationalHolidays['source'] }}</span>
                                </p>
                                <form method="POST" action="{{ route('calendar.sync-holidays') }}" class="mt-2.5">
                                    @csrf
                                    <input type="hidden" name="year" value="{{ $year }}">
                                    <button class="w-full py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-bold rounded-lg inline-flex items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-arrows-rotate"></i> Sinkronkan Libur Nasional
                                    </button>
                                </form>
                                <p class="mt-2 text-[11px] text-gray-500">Menerapkan ulang daftar SKB ke tanggal-tanggal tersebut. Tanggal lain & libur perusahaan tidak berubah.</p>
                            @else
                                <p class="text-[11px] text-gray-500 leading-relaxed">Data SKB 3 Menteri untuk {{ $year }} belum tersedia di sistem. Tambahkan hari libur secara manual di bawah.</p>
                            @endif
                        </div>

                        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                            <h3 class="text-sm font-black text-gray-900 mb-3"><i class="fa-solid fa-plus text-citilinkDarkGreen mr-1"></i> Tambah Hari Libur</h3>
                            <form method="POST" action="{{ route('calendar.holidays.store') }}" class="space-y-2.5 text-xs">
                                @csrf
                                <input type="date" name="date" value="{{ old('date') }}" required class="w-full border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                                <select name="status" class="w-full border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                                    <option value="HOLIDAY" @selected(old('status') === 'HOLIDAY')>Libur Nasional / Cuti Bersama</option>
                                    <option value="COMPANY_HOLIDAY" @selected(old('status') === 'COMPANY_HOLIDAY')>Libur Khusus Perusahaan</option>
                                </select>
                                <input type="text" name="description" value="{{ old('description') }}" required maxlength="255" placeholder="Keterangan, mis. Hari Kemerdekaan"
                                    class="w-full border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                                <button class="w-full py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg">Simpan Hari Libur</button>
                            </form>
                            <p class="mt-2 text-[11px] text-gray-500"><i class="fa-solid fa-circle-info"></i> Klik tanggal pada kalender untuk mengubah status (mis. hari kerja pengganti di hari Sabtu).</p>
                        </div>

                        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                            <h3 class="text-sm font-black text-gray-900 mb-3"><i class="fa-solid fa-wand-magic-sparkles text-citilinkDarkGreen mr-1"></i> Generate Tahun</h3>
                            <form method="POST" action="{{ route('calendar.generate') }}" class="flex gap-2 text-xs">
                                @csrf
                                <input type="number" name="year" min="1901" max="2155" value="{{ ($availableYears->max() ?? $year) + 1 }}" required
                                    class="flex-1 min-w-0 border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                                <button class="px-3 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen font-black rounded-lg whitespace-nowrap">Generate</button>
                            </form>
                            <p class="mt-2 text-[11px] text-gray-500">Membuat 1 Januari – 31 Desember. Tanggal yang sudah ada tidak diubah.</p>
                        </div>
                    @endif

                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
                        <h3 class="text-sm font-black text-gray-900 px-4 pt-4 pb-2">Hari Libur & Perubahan ({{ $adjusted->count() }})</h3>
                        <ul class="divide-y divide-gray-100 max-h-96 overflow-y-auto">
                            @forelse ($adjusted as $day)
                                <li class="px-4 py-2.5 flex items-start gap-2 text-xs">
                                    <span class="mt-1 w-2.5 h-2.5 rounded-full shrink-0 {{ $dotClasses[$day->status] }}"></span>
                                    @if ($isAdmin)
                                        <button type="button" class="min-w-0 flex-1 text-left group" title="Klik untuk mengubah"
                                            data-id="{{ $day->id }}" data-label="{{ $day->date->locale('id')->translatedFormat('l, d F Y') }}"
                                            data-status="{{ $day->status }}" data-description="{{ $day->description }}"
                                            @click="open($el)">
                                            <p class="font-bold text-gray-800 group-hover:text-citilinkDarkGreen">{{ $day->date->locale('id')->translatedFormat('D, d M Y') }} <i class="fa-solid fa-pen text-[9px] text-gray-300 group-hover:text-citilinkDarkGreen"></i></p>
                                            <p class="text-gray-500 truncate">{{ $day->description }}</p>
                                        </button>
                                    @else
                                        <div class="min-w-0 flex-1">
                                            <p class="font-bold text-gray-800">{{ $day->date->locale('id')->translatedFormat('D, d M Y') }}</p>
                                            <p class="text-gray-500 truncate" title="{{ $day->description }}">{{ $day->description }}</p>
                                        </div>
                                    @endif
                                    @if ($isAdmin)
                                        <form method="POST" action="{{ route('calendar.reset', $day) }}">
                                            @csrf @method('PATCH')
                                            <button class="text-gray-400 hover:text-red-600" title="Kembalikan ke status bawaan"><i class="fa-solid fa-rotate-left"></i></button>
                                        </form>
                                    @endif
                                </li>
                            @empty
                                <li class="px-4 pb-4 text-xs text-gray-500">Belum ada hari libur. Semua tanggal masih mengikuti pola Senin–Jumat kerja.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        @if ($isAdmin)
            <!-- Modal ubah status tanggal -->
            <template x-if="day">
            <div class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="close()">
                <form method="POST" :action="'{{ route('calendar.update', '__ID__') }}'.replace('__ID__', day.id)"
                    class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-5 space-y-3 text-sm">
                    @csrf @method('PUT')
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Ubah status tanggal</p>
                            <h3 class="font-black text-gray-900" x-text="day.label"></h3>
                        </div>
                        <button type="button" @click="close()" class="text-gray-400 hover:text-gray-700"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (WorkCalendar::STATUSES as $status => $meta)
                            <label class="flex items-center gap-2 p-2 rounded-lg border cursor-pointer text-xs"
                                :class="day.status === '{{ $status }}' ? 'border-citilinkDarkGreen bg-emerald-50' : 'border-gray-200'">
                                <input type="radio" name="status" value="{{ $status }}" x-model="day.status" class="text-citilinkDarkGreen focus:ring-citilinkGreen">
                                {{ $meta['label'] }}
                            </label>
                        @endforeach
                    </div>
                    <input type="text" name="description" x-model="day.description" maxlength="255" placeholder="Keterangan"
                        class="w-full border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="close()" class="px-3 py-2 text-xs font-bold text-gray-600 hover:bg-gray-100 rounded-lg">Batal</button>
                        <button class="px-4 py-2 text-xs font-bold bg-citilinkDarkGreen hover:bg-emerald-800 text-white rounded-lg">Simpan</button>
                    </div>
                </form>
            </div>
            </template>
        @endif
    </div>
</x-app-layout>
