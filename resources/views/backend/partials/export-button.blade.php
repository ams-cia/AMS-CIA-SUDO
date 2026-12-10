{{-- Tombol Export Excel data backend (Super Admin). Parameter: $dataset (kunci App\Support\Backend\BackendExports::DATASETS atau 'all'), $label (opsional) --}}
@can('manage-system')
    <a href="{{ route('backend.export', $dataset) }}" data-backend-export="{{ $dataset }}"
        title="Unduh data {{ \App\Support\Backend\BackendExports::label($dataset) }} dalam format Excel (.xlsx)"
        class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-2 border border-white/20">
        <i class="fa-solid fa-file-excel"></i> {{ $label ?? 'Export Excel' }}
    </a>
@endcan
