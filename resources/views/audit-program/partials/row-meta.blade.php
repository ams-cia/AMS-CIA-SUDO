{{-- Keterangan untuk satu bagian dokumen Audit Program (I & II). Pelaksana & Waktu dihapus untuk bagian ini
     (AuditProcedure::ROWS_WITHOUT_EXECUTOR). Parameter: $rowKey, $rowLabel. --}}
<div class="border border-gray-200 rounded-lg p-3" data-preview-target="{{ $rowKey }}">
    <p class="text-xs font-bold text-citilinkDarkGreen mb-2">{{ $rowLabel }}</p>
    <div>
        <label class="{{ $metaLabel }}">Keterangan</label>
        <input type="text" name="program_rows[{{ $rowKey }}][keterangan]" maxlength="1000" value="{{ $oldRows[$rowKey]['keterangan'] ?? $procedure?->row($rowKey, 'keterangan') }}" class="{{ $metaInput }}">
    </div>
</div>
