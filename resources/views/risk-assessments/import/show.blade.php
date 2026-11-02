@use('App\Models\RiskAssessment')
@use('App\Models\RiskImportLog')
<x-app-layout>
    @php
        $failed = $log->status === RiskImportLog::STATUS_FAILED;
        $validated = $log->awaitsConfirmation() && ! $fileMissing;
        $errorCount = $importErrors->count();
    @endphp

    <x-feature-banner
        badge="IMPORT RISK ASSESSMENT"
        icon="fa-solid fa-file-import"
        :title="$log->file_name"
        :description="'Diunggah ' . $log->uploaded_at->locale('id')->translatedFormat('d F Y H:i') . ' oleh ' . ($log->uploader?->name ?? '-')"
    >
        <x-slot name="actions">
            <a href="{{ route('risk-assessments.import.create') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @include('risk-assessments.partials.nav')

    <div class="space-y-6">
        <!-- Hasil validasi -->
        @if ($failed)
            <div class="bg-red-50 border border-red-200 rounded-xl p-5">
                <p class="text-sm font-black text-red-700 uppercase tracking-wide"><i class="fa-solid fa-circle-xmark mr-1.5"></i> Import Gagal</p>
                <p class="mt-1 text-sm text-red-700">
                    Ditemukan {{ $errorCount }} kesalahan pada file Anda.
                    @if ($log->error_rows)
                        Import tidak dapat dilanjutkan karena terdapat {{ $log->error_rows }} data yang harus diperbaiki.
                    @endif
                    Tidak ada data yang disimpan. Perbaiki file berdasarkan tabel di bawah, lalu unggah ulang.
                </p>
            </div>
        @elseif ($validated)
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-5">
                <p class="text-sm font-black text-emerald-800"><i class="fa-solid fa-circle-check mr-1.5"></i> File berhasil divalidasi.</p>
                <p class="mt-1 text-sm text-emerald-800">Data belum disimpan. Periksa preview di bawah, lalu tekan Import Data.</p>
            </div>
        @elseif ($log->status === RiskImportLog::STATUS_IMPORTED)
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-5 text-sm text-emerald-800">
                <i class="fa-solid fa-circle-check mr-1.5"></i> {{ $log->valid_rows }} data berhasil diimpor pada {{ $log->imported_at?->locale('id')->translatedFormat('d F Y H:i') }}.
            </div>
        @else
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 text-sm text-gray-700">
                <i class="fa-solid fa-ban mr-1.5"></i>
                {{ $fileMissing ? 'File sementara sudah tidak tersedia. Unggah ulang file untuk mengimpor.' : 'Import ini dibatalkan. Tidak ada data yang disimpan.' }}
            </div>
        @endif

        <div class="grid grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-citilinkDarkGreen shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $log->total_rows }}</p>
                <p class="text-xs text-gray-500 mt-1">Total Data</p>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-green-500 shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $log->valid_rows }}</p>
                <p class="text-xs text-gray-500 mt-1">Data Valid</p>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-red-500 shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $log->error_rows }}</p>
                <p class="text-xs text-gray-500 mt-1">Data Error</p>
            </div>
        </div>

        <!-- Daftar kesalahan per baris -->
        @if ($errorCount)
            <div x-data="amsRowTable()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 pt-5 pb-3">
                    <h3 class="text-sm font-black text-gray-900">Silakan perbaiki data berikut</h3>
                    <p class="text-xs text-gray-500">Row adalah nomor baris pada file Excel Anda. Baris 1 adalah header.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[13px]">
                        <thead class="bg-gray-50 border-y border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-3 px-4 w-20">Row</th>
                                <th class="py-3 px-4 w-44">Field</th>
                                <th class="py-3 px-4 w-36">Error</th>
                                <th class="py-3 px-4">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody data-pager-rows class="divide-y divide-gray-100">
                            @foreach ($importErrors as $error)
                                <tr class="align-top">
                                    <td class="py-2.5 px-4 font-black text-gray-900 tabular-nums">{{ $error->row_number ?: '-' }}</td>
                                    <td class="py-2.5 px-4 font-semibold text-gray-800">{{ $error->field_name }}</td>
                                    <td class="py-2.5 px-4">
                                        <span class="inline-flex whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold bg-red-50 text-red-700 border-red-200">{{ $error->error_type }}</span>
                                    </td>
                                    <td class="py-2.5 px-4 text-gray-700">{{ $error->error_message }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-table-pager items="matches" label="kesalahan" />
            </div>

            <a href="{{ route('risk-assessments.import.create') }}" class="inline-flex items-center gap-2 px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md">
                <i class="fa-solid fa-upload"></i> Unggah Ulang
            </a>
        @endif

        <!-- Preview sebelum import -->
        @if ($validated)
            <div x-data="amsRowTable()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 pt-5 pb-3">
                    <h3 class="text-sm font-black text-gray-900">Preview Data</h3>
                    <p class="text-xs text-gray-500">
                        Risk Score dan Risk Level dihitung otomatis.
                        @if (count($preview) < $log->valid_rows)
                            Menampilkan {{ count($preview) }} dari {{ $log->valid_rows }} baris; seluruh baris akan diimpor.
                        @endif
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[13px]">
                        <thead class="bg-gray-50 border-y border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-3 px-4">Row</th>
                                <th class="py-3 px-4">Tahun</th>
                                <th class="py-3 px-4">Group Divisi</th>
                                <th class="py-3 px-4">Aktivitas/Proses</th>
                                <th class="py-3 px-4">Risiko</th>
                                <th class="py-3 px-4 text-center">Likelihood</th>
                                <th class="py-3 px-4 text-center">Impact</th>
                                <th class="py-3 px-4 text-center">Score</th>
                                <th class="py-3 px-4">Level</th>
                                <th class="py-3 px-4">PIC</th>
                                <th class="py-3 px-4">Target</th>
                                <th class="py-3 px-4">Status</th>
                            </tr>
                        </thead>
                        <tbody data-pager-rows class="divide-y divide-gray-100">
                            @foreach ($preview as $rowNumber => $row)
                                @php $score = $row['likelihood'] * $row['impact']; @endphp
                                <tr class="align-top">
                                    <td class="py-2.5 px-4 text-gray-500 tabular-nums">{{ $rowNumber }}</td>
                                    <td class="py-2.5 px-4 tabular-nums">{{ $row['year'] }}</td>
                                    <td class="py-2.5 px-4 font-semibold text-gray-900 min-w-[10rem]">{{ $row['division_name'] }}</td>
                                    <td class="py-2.5 px-4 text-gray-700 min-w-[9rem]">{{ $row['process'] }}</td>
                                    <td class="py-2.5 px-4 text-gray-900 min-w-[13rem]">{{ $row['title'] }}</td>
                                    <td class="py-2.5 px-4 text-center tabular-nums">{{ $row['likelihood'] }}</td>
                                    <td class="py-2.5 px-4 text-center tabular-nums">{{ $row['impact'] }}</td>
                                    <td class="py-2.5 px-4 text-center font-black text-gray-900 tabular-nums">{{ $score }}</td>
                                    <td class="py-2.5 px-4">@include('risk-assessments.partials.level-badge', ['level' => RiskAssessment::levelForScore($score)])</td>
                                    <td class="py-2.5 px-4 text-xs text-gray-700">{{ $row['pic'] ?: '-' }}</td>
                                    <td class="py-2.5 px-4 text-xs text-gray-700 whitespace-nowrap">{{ $row['target_date'] ? \Illuminate\Support\Carbon::parse($row['target_date'])->format('d-m-Y') : '-' }}</td>
                                    <td class="py-2.5 px-4 text-xs text-gray-700">{{ $row['status'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-table-pager items="matches" label="baris preview" />
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <form method="POST" action="{{ route('risk-assessments.import.destroy', $log) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-5 py-2.5 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-bold rounded-xl">Cancel</button>
                </form>
                <form method="POST" action="{{ route('risk-assessments.import.confirm', $log) }}">
                    @csrf
                    <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md inline-flex items-center gap-2">
                        <i class="fa-solid fa-file-import"></i> Import Data ({{ $log->valid_rows }})
                    </button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
