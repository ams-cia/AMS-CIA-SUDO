{{--
    Filter bersama daftar & dashboard. Variabel: $action (URL form), $filters, $options.
    Opsional: $showSearch, $showCategory, $sorts + $sort (urutan daftar), $rankOptions + $rankBy (ranking dashboard).
--}}
@php
    $selectClass = 'border-gray-200 rounded-lg text-sm py-2 pl-3 pr-8 focus:border-citilinkGreen focus:ring-citilinkGreen bg-white';
    $hasFilter = \App\Support\Risk\RiskFilters::active($filters) !== [];
@endphp

<form method="GET" action="{{ $action }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-end gap-3">
    @if ($showSearch ?? false)
        <div class="w-full sm:w-64">
            <label for="filter-q" class="block text-[11px] font-bold text-gray-500 mb-1">Cari</label>
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input id="filter-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Risiko, proses, PIC, Group Divisi..."
                    class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
        </div>
    @endif

    <div>
        <label for="filter-year" class="block text-[11px] font-bold text-gray-500 mb-1">Periode/Tahun</label>
        <select id="filter-year" name="year" class="{{ $selectClass }}">
            <option value="">Semua tahun</option>
            @foreach ($options['years'] as $year)
                <option value="{{ $year }}" @selected($filters['year'] === $year)>{{ $year }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="filter-department" class="block text-[11px] font-bold text-gray-500 mb-1">Group Divisi</label>
        <select id="filter-department" name="department" class="{{ $selectClass }} max-w-[15rem]">
            <option value="">Semua Group Divisi</option>
            @foreach ($options['departments'] as $department)
                <option value="{{ $department->id }}" @selected($filters['department'] === $department->id)>{{ $department->name }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="filter-level" class="block text-[11px] font-bold text-gray-500 mb-1">Risk Level</label>
        <select id="filter-level" name="level" class="{{ $selectClass }}">
            <option value="">Semua level</option>
            @foreach ($options['levels'] as $level)
                <option value="{{ $level }}" @selected($filters['level'] === $level)>{{ $level }}</option>
            @endforeach
        </select>
    </div>

    @if ($showCategory ?? false)
        <div>
            <label for="filter-category" class="block text-[11px] font-bold text-gray-500 mb-1">Jenis Risiko</label>
            <select id="filter-category" name="category" class="{{ $selectClass }}">
                <option value="">Semua jenis</option>
                @foreach ($options['categories'] as $category)
                    <option value="{{ $category }}" @selected($filters['category'] === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </div>
    @endif

    <div>
        <label for="filter-status" class="block text-[11px] font-bold text-gray-500 mb-1">Status Mitigasi</label>
        <select id="filter-status" name="status" class="{{ $selectClass }}">
            <option value="">Semua status</option>
            @foreach ($options['statuses'] as $status)
                <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $status }}</option>
            @endforeach
        </select>
    </div>

    @isset($sorts)
        <div>
            <label for="filter-sort" class="block text-[11px] font-bold text-gray-500 mb-1">Urutkan</label>
            <select id="filter-sort" name="sort" class="{{ $selectClass }}">
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endisset

    @isset($rankOptions)
        <div>
            <label for="filter-rank" class="block text-[11px] font-bold text-gray-500 mb-1">Ranking berdasarkan</label>
            <select id="filter-rank" name="rank_by" class="{{ $selectClass }}">
                @foreach ($rankOptions as $value => $label)
                    <option value="{{ $value }}" @selected($rankBy === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endisset

    <div class="flex items-center gap-2">
        <button type="submit" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg transition">Terapkan</button>
        @if ($hasFilter || request()->hasAny(['sort', 'rank_by']))
            <a href="{{ $action }}" class="px-3 py-2 text-sm font-semibold text-gray-500 hover:text-gray-800">Reset</a>
        @endif
    </div>
</form>
