<div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
    <h3 class="text-sm font-black text-gray-900 mb-4"><i class="fa-solid fa-calculator text-citilinkDarkGreen mr-1"></i> Perhitungan Hari Kerja</h3>
    <form method="POST" action="{{ route('workdays.calculate') }}" class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_auto] gap-3 items-end">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Mulai</label>
            <input type="date" name="start" value="{{ old('start', $start) }}" required
                class="w-full border-gray-300 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            @error('start') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Jumlah Hari Kerja</label>
            <input type="number" name="days" min="1" max="{{ \App\Services\WorkDayCalculator::MAX_WORK_DAYS }}" value="{{ old('days', $days) }}" required
                class="w-full border-gray-300 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            @error('days') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <button class="h-[38px] px-6 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-black rounded-lg inline-flex items-center justify-center gap-2">
            <i class="fa-solid fa-play text-xs"></i> HITUNG
        </button>
    </form>
    <p class="mt-3 text-[11px] text-gray-500">
        Hanya tanggal berstatus <strong>Hari Kerja</strong> di <a href="{{ route('calendar.index') }}" class="text-citilinkDarkGreen font-bold hover:underline">Kalender Kerja</a> yang dihitung.
        Tanggal mulai dihitung sebagai hari kerja ke-1 bila merupakan hari kerja.
    </p>
</div>
