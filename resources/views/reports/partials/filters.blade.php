{{-- Filter laporan: Tahun & Divisi (dikirim ulang otomatis saat berubah) --}}
<form method="GET" action="{{ $action }}" class="bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-3.5 flex flex-wrap items-center gap-x-5 gap-y-2">
    <span class="text-xs font-bold text-gray-700"><i class="fa-solid fa-filter mr-1 text-gray-400"></i> Filters:</span>
    <label class="flex items-center gap-2 text-xs text-gray-500">
        Year
        <select name="year" onchange="this.form.submit()" class="py-1.5 pl-3 pr-8 border-gray-200 rounded-lg text-sm font-semibold text-gray-800 focus:border-citilinkGreen focus:ring-citilinkGreen">
            @foreach ($years as $option)
                <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
            @endforeach
        </select>
    </label>
    <label class="flex items-center gap-2 text-xs text-gray-500">
        Group Divisi
        <select name="department" onchange="this.form.submit()" class="py-1.5 pl-3 pr-8 min-w-[12rem] border-gray-200 rounded-lg text-sm font-semibold text-gray-800 focus:border-citilinkGreen focus:ring-citilinkGreen">
            <option value="">Semua Group Divisi</option>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}" @selected($department->id === $departmentId)>{{ $department->option_label }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button class="px-3 py-1.5 bg-citilinkDarkGreen text-white text-xs font-bold rounded-lg">Terapkan</button></noscript>
</form>
