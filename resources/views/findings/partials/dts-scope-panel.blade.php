{{--
    Mode DTS (dibuka lewat "Lihat DTS" di daftar DTS): aksi alur yang berlaku untuk seluruh temuan dalam DTS
    yang memenuhi syarat (FindingController::workflow, scope=dts). Status per temuan: dts-scope-table.

    Variabel dari findings/show: $finding, $roles, $has, $eligibleCounts, $btn
--}}
@php
    $count = fn (string $action) => (int) ($eligibleCounts[$action] ?? 0);
    $bulkButton = function (string $action, string $label, string $color, string $icon, ?string $confirm = null) use ($count, $btn) {
        $n = $count($action);

        return '<button name="action" value="'.$action.'" data-bulk-action="'.$action.'" class="'.$btn.' '.$color.' disabled:opacity-50 disabled:cursor-not-allowed"'
            .($confirm ? ' data-confirm-tone="danger" data-confirm-ok="'.e($label).'" data-confirm="'.e(str_replace(':n', (string) $n, $confirm)).'"' : '')
            .($n === 0 ? ' disabled title="Tidak ada temuan yang memenuhi syarat"' : '').'>'
            .'<i class="fa-solid '.$icon.'"></i> '.e($label).' <span class="px-1.5 py-0.5 rounded bg-white/25 text-[10px]">'.$n.' temuan</span></button>';
    };
@endphp

<!-- Aksi untuk seluruh temuan dalam DTS -->
{{-- Penanggungjawab hanya melihat DTS (tanpa aksi / catatan) --}}
@if (array_intersect($roles, ['Anggota Tim', 'Ketua Tim', 'Penyelia']))
    <form method="POST" action="{{ route('findings.workflow', $finding) }}" class="mt-4 rvw-form" data-dts-bulk-form>
        @csrf @method('PATCH')
        <input type="hidden" name="scope" value="dts">
        <p class="text-xs text-gray-600"><i class="fa-solid fa-layer-group text-citilinkDarkGreen mr-1"></i>
            Aksi di bawah berlaku untuk <strong>seluruh temuan dalam DTS ini yang memenuhi syarat</strong> (jumlahnya tertera pada tombol). Untuk satu temuan saja, buka temuannya lewat tombol <strong>Buka temuan ini saja</strong> di panel kiri.</p>
        <label for="note" class="block text-xs font-semibold text-gray-700">Catatan Review / Arahan</label>
        <textarea id="note" name="note" rows="2" maxlength="3000" class="w-full"
            placeholder="Opsional saat menyetujui; wajib diisi saat menolak temuan, mengembalikan DTS, atau memberi arahan. Dicatat pada riwayat setiap temuan yang diproses.">{{ old('note') }}</textarea>
        <div class="rvw-form-buttons">
            @if ($has('Ketua Tim'))
                {!! $bulkButton('to_dts', 'Setujui Temuan', 'bg-sky-600 hover:bg-sky-700', 'fa-thumbs-up') !!}
                {!! $bulkButton('reject_ketua', 'Tolak Temuan', 'bg-red-600 hover:bg-red-700', 'fa-thumbs-down',
                    'Tolak :n temuan ini? Seluruhnya diteruskan ke Penyelia untuk ditinjau. Pastikan alasan penolakan sudah diisi pada Catatan Review.') !!}
            @endif
            @if ($has('Penyelia'))
                {!! $bulkButton('approve_penyelia', 'Setujui (Penyelia)', 'bg-emerald-600 hover:bg-emerald-700', 'fa-thumbs-up') !!}
                {!! $bulkButton('reject_penyelia', 'Tolak (Penyelia)', 'bg-red-600 hover:bg-red-700', 'fa-thumbs-down',
                    'Tolak :n temuan ini sebagai Penyelia? Temuan yang ditolak tidak dituangkan ke Laporan & Matriks Tindak Lanjut. Pastikan alasan penolakan sudah diisi.') !!}
            @endif
            @if (array_intersect($roles, ['Ketua Tim', 'Penyelia']))
                <button name="action" value="return" data-bulk-action="return" @disabled($count('return') === 0)
                    class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 disabled:opacity-50 disabled:cursor-not-allowed text-xs font-bold rounded-lg inline-flex items-center gap-2">
                    <i class="fa-solid fa-rotate-left"></i> Kembalikan ke Draft DTS <span class="px-1.5 py-0.5 rounded bg-amber-50 text-[10px]">{{ $count('return') }} temuan</span>
                </button>
            @endif
            <button name="action" value="note" class="px-4 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-2"><i class="fa-regular fa-comment"></i> Simpan Catatan (semua temuan)</button>
        </div>
        @error('action')
            <p class="text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2"><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $message }}</p>
        @enderror
    </form>
@endif
