@use('App\Models\WorkCalendar')
<x-app-layout>
    @php
        $fmt = fn ($date) => $date->locale('id')->translatedFormat('d-m-Y');
        $rowClasses = [
            WorkCalendar::WORKING => '',
            WorkCalendar::WEEKEND => 'bg-gray-50 text-gray-400',
            WorkCalendar::HOLIDAY => 'bg-red-50/70 text-red-700',
            WorkCalendar::COMPANY_HOLIDAY => 'bg-amber-50/70 text-amber-700',
        ];
        $badgeClasses = [
            WorkCalendar::WORKING => 'bg-emerald-100 text-emerald-700',
            WorkCalendar::WEEKEND => 'bg-gray-200 text-gray-600',
            WorkCalendar::HOLIDAY => 'bg-red-100 text-red-700',
            WorkCalendar::COMPANY_HOLIDAY => 'bg-amber-100 text-amber-700',
        ];
        $holidays = array_filter($result['skipped'], fn ($d) => $d['status'] !== WorkCalendar::WEEKEND);
    @endphp

    @include('workdays.partials.banner')

    <div class="max-w-5xl mx-auto space-y-6">
        @include('workdays.partials.form')

        <!-- Hasil -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 bg-citilinkDarkGreen text-white text-sm font-black tracking-wide">HASIL PERHITUNGAN</div>
            <dl class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-gray-100">
                <div class="p-5">
                    <dt class="text-xs font-semibold text-gray-500">Tanggal Mulai</dt>
                    <dd class="text-lg font-black text-gray-900">{{ $fmt($result['start_date']) }}</dd>
                    <dd class="text-xs text-gray-500">{{ $result['start_date']->locale('id')->dayName }}</dd>
                </div>
                <div class="p-5">
                    <dt class="text-xs font-semibold text-gray-500">Jumlah Hari Kerja</dt>
                    <dd class="text-lg font-black text-gray-900">{{ $result['work_days'] }}</dd>
                    <dd class="text-xs text-gray-500">dalam {{ $result['calendar_days'] }} hari kalender</dd>
                </div>
                <div class="p-5 bg-emerald-50/60">
                    <dt class="text-xs font-semibold text-emerald-700">Tanggal Selesai</dt>
                    <dd class="text-lg font-black text-citilinkDarkGreen">{{ $fmt($result['end_date']) }}</dd>
                    <dd class="text-xs text-emerald-700">{{ $result['end_date']->locale('id')->dayName }}</dd>
                </div>
            </dl>
            <div class="px-5 py-3 border-t border-gray-100 flex flex-wrap gap-2 text-xs">
                @foreach (WorkCalendar::STATUSES as $status => $meta)
                    <span class="px-2.5 py-1 rounded-md font-semibold {{ $badgeClasses[$status] }}">{{ $meta['label'] }}: {{ $result['summary'][$status] }}</span>
                @endforeach
            </div>
        </div>

        <!-- Hari libur yang dilewati -->
        @if (count($holidays))
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h3 class="text-sm font-black text-gray-900 mb-3">Hari Libur yang Dilewati ({{ count($holidays) }})</h3>
                <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                    @foreach ($holidays as $day)
                        <li class="flex items-center gap-2 px-3 py-2 rounded-lg {{ $badgeClasses[$day['status']] }}">
                            <span class="font-bold">{{ $fmt($day['date']) }}</span>
                            <span class="truncate">{{ $day['description'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Detail -->
        <div x-data="amsRowTable()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-black text-gray-900">Detail Perhitungan</h3>
                <span class="text-xs text-gray-500">{{ $result['calendar_days'] }} tanggal diperiksa</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-100 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-2.5 px-5">Tanggal</th>
                            <th class="py-2.5 px-5">Hari</th>
                            <th class="py-2.5 px-5">Status</th>
                            <th class="py-2.5 px-5">Keterangan</th>
                            <th class="py-2.5 px-5 text-center">Hari Kerja Ke-</th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100">
                        @foreach ($result['details'] as $day)
                            <tr class="{{ $rowClasses[$day['status']] }} {{ $day['date']->equalTo($result['end_date']) ? 'font-bold ring-2 ring-inset ring-citilinkGreen' : '' }}">
                                <td class="py-2 px-5 font-mono whitespace-nowrap">{{ $fmt($day['date']) }}</td>
                                <td class="py-2 px-5">{{ $day['day_name'] }}</td>
                                <td class="py-2 px-5"><span class="px-2 py-0.5 rounded font-bold text-[10px] {{ $badgeClasses[$day['status']] }}">{{ $day['status'] }}</span></td>
                                <td class="py-2 px-5">{{ $day['description'] }}</td>
                                <td class="py-2 px-5 text-center font-bold">{{ $day['counter'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-table-pager items="matches" label="tanggal" />
        </div>
    </div>
</x-app-layout>
