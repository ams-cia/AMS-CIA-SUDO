{{-- Pelaksana (checklist) / Waktu / Keterangan untuk satu bagian dokumen Audit Program (I & II). Parameter: $rowKey, $rowLabel. --}}
@php $checked = (array) ($oldRows[$rowKey]['pelaksana'] ?? ($procedure?->rowExecutors($rowKey) ?? [])); @endphp
<div class="border border-gray-200 rounded-lg p-3">
    <p class="text-xs font-bold text-citilinkDarkGreen mb-2">{{ $rowLabel }}</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <p class="{{ $metaLabel }}">Pelaksana</p>
            <div class="flex flex-wrap gap-x-3 gap-y-1">
                @foreach ($executors as $executor)
                    <label class="inline-flex items-center gap-1.5 text-xs text-gray-700">
                        <input type="checkbox" name="program_rows[{{ $rowKey }}][pelaksana][]" value="{{ $executor }}" @checked(in_array($executor, $checked, true))
                            class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen"> {{ $executor }}
                    </label>
                @endforeach
            </div>
        </div>
        <div>
            <label class="{{ $metaLabel }}">Waktu</label>
            <input type="text" name="program_rows[{{ $rowKey }}][waktu]" maxlength="255" value="{{ $oldRows[$rowKey]['waktu'] ?? $procedure?->row($rowKey, 'waktu') }}" class="{{ $metaInput }}">
            <p class="mt-1 text-[10px] text-gray-400">{{ $waktuHint }}</p>
        </div>
        <div>
            <label class="{{ $metaLabel }}">Keterangan</label>
            <input type="text" name="program_rows[{{ $rowKey }}][keterangan]" maxlength="1000" value="{{ $oldRows[$rowKey]['keterangan'] ?? $procedure?->row($rowKey, 'keterangan') }}" class="{{ $metaInput }}">
        </div>
    </div>
</div>
