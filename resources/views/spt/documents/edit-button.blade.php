{{-- Tombol Edit bagian draft untuk Penyelia (di margin kiri kertas, tidak ikut tercetak) --}}
@if ($canEdit ?? false)
    <button type="button" x-show="editing !== '{{ $field }}'" @click="startEdit('{{ $field }}')"
        class="spt-edit-btn print:hidden inline-flex items-center gap-1 text-[10px] font-bold font-sans text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 border border-blue-200 px-2 py-0.5 rounded-md transition">
        <i class="fa-solid fa-pen text-[9px]"></i> Edit
    </button>
@endif
