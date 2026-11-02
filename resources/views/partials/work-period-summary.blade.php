{{-- Ringkasan perhitungan N hari kerja (dipakai di dalam komponen Alpine workPeriod) --}}
<div class="mt-2 rounded-lg border px-3 py-2 text-[11px] leading-relaxed"
    :class="error || (manual && manualInfo && (manualInfo.invalid || manualInfo.message)) ? 'border-amber-200 bg-amber-50 text-amber-800' : (manual ? 'border-sky-200 bg-sky-50 text-sky-800' : 'border-emerald-100 bg-emerald-50/60 text-emerald-800')">
    <template x-if="loading">
        <p><i class="fa-solid fa-spinner fa-spin mr-1"></i> Menghitung {{ $days }} hari kerja...</p>
    </template>

    {{-- Tanggal selesai diubah manual --}}
    <template x-if="!loading && manual">
        <p>
            <i class="fa-solid fa-pen-to-square mr-1"></i>
            <strong>Tanggal selesai diubah manual</strong>
            <template x-if="manualInfo && manualInfo.invalid"><span>— tanggal selesai tidak boleh sebelum tanggal mulai.</span></template>
            <template x-if="manualInfo && manualInfo.message"><span x-text="'— ' + manualInfo.message"></span></template>
            <template x-if="manualInfo && manualInfo.work_days !== undefined">
                <span>
                    — <strong x-text="manualInfo.work_days + ' hari kerja'"></strong>
                    (<span x-text="manualInfo.calendar_days"></span> hari kalender)
                    <span x-show="manualInfo.work_days > {{ $days }}" class="font-semibold">· melebihi standar {{ $days }} hari kerja</span>
                    <span x-show="manualInfo.work_days < {{ $days }}" class="font-semibold">· kurang dari standar {{ $days }} hari kerja</span>
                </span>
            </template>
            <template x-if="standardEnd">
                <span>
                    · Standar {{ $days }} hari kerja: <span x-text="info ? info.end_date_display : standardEnd"></span>.
                    <button type="button" @click="resetToStandard()" class="font-bold underline whitespace-nowrap">Kembalikan ke {{ $days }} hari kerja</button>
                </span>
            </template>
        </p>
    </template>

    <template x-if="!loading && !manual && error">
        <p>
            <i class="fa-solid fa-triangle-exclamation mr-1"></i> <span x-text="error"></span>
            <a href="{{ route('calendar.index') }}" target="_blank" class="font-bold underline">Buka Kalender Kerja</a>
        </p>
    </template>
    <template x-if="!loading && !manual && !error && info">
        <p>
            <i class="fa-solid fa-calendar-check mr-1"></i>
            <strong x-text="info.work_days + ' hari kerja'"></strong> —
            selesai <strong x-text="info.end_date_display"></strong>
            (<span x-text="info.calendar_days"></span> hari kalender, melewati
            <span x-text="info.weekend_count"></span> hari weekend<span x-show="info.holiday_count > 0">
            dan <span x-text="info.holiday_count"></span> hari libur</span>).
            <a :href="info.detail_url" target="_blank" class="font-bold underline whitespace-nowrap">Lihat detail</a>
            <span class="text-emerald-700/80">· Tanggal selesai dapat diubah bila audit di luar {{ $days }} hari kerja.</span>
        </p>
    </template>
    <template x-if="!loading && !manual && !error && !info">
        <p><i class="fa-solid fa-circle-info mr-1"></i> Tanggal selesai dihitung otomatis {{ $days }} hari kerja dari tanggal mulai (weekend & hari libur tidak dihitung) dan tetap dapat diubah.</p>
    </template>
</div>
