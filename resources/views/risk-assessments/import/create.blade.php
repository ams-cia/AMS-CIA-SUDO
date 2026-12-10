@use('App\Models\RiskImportLog')
<x-app-layout form3d>
    @php
        $statusClasses = [
            RiskImportLog::STATUS_IMPORTED => 'bg-green-50 text-green-700 border-green-200',
            RiskImportLog::STATUS_VALIDATED => 'bg-blue-50 text-blue-700 border-blue-200',
            RiskImportLog::STATUS_FAILED => 'bg-red-50 text-red-700 border-red-200',
            RiskImportLog::STATUS_CANCELLED => 'bg-gray-50 text-gray-600 border-gray-200',
        ];
        $statusLabels = [
            RiskImportLog::STATUS_IMPORTED => 'Berhasil diimpor',
            RiskImportLog::STATUS_VALIDATED => 'Menunggu konfirmasi',
            RiskImportLog::STATUS_FAILED => 'Gagal validasi',
            RiskImportLog::STATUS_CANCELLED => 'Dibatalkan',
        ];
    @endphp

    <x-feature-banner
        badge="RISK ASSESSMENT"
        icon="fa-solid fa-file-import"
        title="Import Risk Assessment"
        description="Masukkan banyak data risiko sekaligus dari template Excel. Data baru disimpan setelah seluruh baris valid dan Anda menekan Import Data."
    />

    @include('risk-assessments.partials.nav')

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-upload mr-2"></i> Unggah File</h3>

                @if ($errors->any())
                    <div class="mb-4 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm">
                        <p class="font-bold"><i class="fa-solid fa-triangle-exclamation mr-1"></i> File ditolak</p>
                        @foreach ($errors->all() as $error)
                            <p class="mt-1">{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('risk-assessments.import.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label for="file" class="block text-xs font-semibold text-gray-700 mb-1">File template yang sudah diisi (.xlsx) <span class="text-red-500">*</span></label>
                        <input id="file" type="file" name="file" required accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            class="block w-full text-sm text-gray-600 border border-gray-300 rounded-lg cursor-pointer file:mr-3 file:py-2 file:px-4 file:border-0 file:text-xs file:font-extrabold file:bg-citilinkDarkGreen file:text-white hover:file:bg-emerald-800">
                        <p class="mt-1.5 text-[11px] text-gray-500">
                            Maksimal {{ round(config('risk.import.max_file_kb') / 1024) }} MB dan {{ number_format(config('risk.import.max_rows'), 0, ',', '.') }} baris data.
                            Belum punya template?
                            <a href="{{ route('risk-assessments.template') }}" class="font-semibold text-citilinkDarkGreen hover:underline">Download Template</a>
                        </p>
                    </div>
                    <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md inline-flex items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass-chart"></i> Unggah & Validasi
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-6 pt-5 pb-3">
                    <h3 class="text-sm font-black text-gray-900">Riwayat Import</h3>
                    <p class="text-xs text-gray-500">Seluruh unggahan, terbaru lebih dulu.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[13px]">
                        <thead class="bg-gray-50 border-y border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-3 px-4">Waktu</th>
                                <th class="py-3 px-4">File</th>
                                <th class="py-3 px-4">Oleh</th>
                                <th class="py-3 px-4 text-right">Total</th>
                                <th class="py-3 px-4 text-right">Valid</th>
                                <th class="py-3 px-4 text-right">Error</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($logs as $log)
                                <tr class="hover:bg-gray-50/80 transition">
                                    <td class="py-2.5 px-4 whitespace-nowrap text-gray-600">{{ $log->uploaded_at->locale('id')->translatedFormat('d M Y H:i') }}</td>
                                    <td class="py-2.5 px-4 font-medium text-gray-900 max-w-[14rem] truncate" title="{{ $log->file_name }}">{{ $log->file_name }}</td>
                                    <td class="py-2.5 px-4 text-gray-600">{{ $log->uploader?->name ?? '-' }}</td>
                                    <td class="py-2.5 px-4 text-right tabular-nums">{{ $log->total_rows }}</td>
                                    <td class="py-2.5 px-4 text-right tabular-nums">{{ $log->valid_rows }}</td>
                                    <td class="py-2.5 px-4 text-right tabular-nums {{ $log->error_rows ? 'text-red-600 font-bold' : '' }}">{{ $log->error_rows }}</td>
                                    <td class="py-2.5 px-4">
                                        <span class="inline-flex whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold {{ $statusClasses[$log->status] ?? $statusClasses[RiskImportLog::STATUS_CANCELLED] }}">{{ $statusLabels[$log->status] ?? $log->status }}</span>
                                    </td>
                                    <td class="py-2.5 px-4 text-right">
                                        <a href="{{ route('risk-assessments.import.show', $log) }}" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Lihat</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="py-10 text-center text-gray-400 text-sm">Belum ada riwayat import.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $logs->links(null, ['label' => 'unggahan']) }}
            </div>
        </div>

        <aside class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-sm font-black text-gray-900 mb-3">Cara Import</h3>
            <ol class="space-y-3 text-sm text-gray-700">
                @foreach ([
                    'Download template Excel.',
                    'Isi data pada sheet "Data Risiko". Jangan mengubah header.',
                    'Unggah file. Sistem memeriksa struktur dan isi setiap baris.',
                    'Bila ada kesalahan, sistem menunjukkan baris dan kolomnya. Perbaiki, lalu unggah ulang.',
                    'Bila semua valid, periksa preview lalu tekan Import Data.',
                ] as $index => $step)
                    <li class="flex gap-3">
                        <span class="shrink-0 w-6 h-6 rounded-full bg-citilinkDarkGreen text-white text-xs font-bold flex items-center justify-center">{{ $index + 1 }}</span>
                        <span class="leading-snug">{{ $step }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-4 text-xs text-gray-500 bg-gray-50 border border-gray-200 rounded-lg p-3">
                <i class="fa-solid fa-circle-info mr-1"></i> Bila ada satu saja baris yang salah, tidak ada data yang disimpan. Ini mencegah data masuk setengah-setengah.
            </p>
        </aside>
    </div>
</x-app-layout>
