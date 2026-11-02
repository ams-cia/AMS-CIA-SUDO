    <x-feature-banner
        badge="KALENDER KERJA"
        icon="fa-solid fa-calculator"
        title="Perhitungan Hari Kerja"
        description="Hitung tanggal selesai berdasarkan jumlah hari kerja. Weekend, hari libur nasional, cuti bersama, dan libur khusus perusahaan otomatis dilewati — termasuk saat melewati pergantian tahun."
    >
        <x-slot name="actions">
            <a href="{{ route('calendar.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-calendar-days"></i> Kalender Kerja
            </a>
        </x-slot>
    </x-feature-banner>
