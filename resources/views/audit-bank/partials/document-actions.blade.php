{{-- Aksi dokumen: VIEW (popup pratinjau), Download, Riwayat Versi; Ganti / Pindah kategori / Ubah / Arsipkan bagi yang berhak --}}
@php $version = $document->currentVersion; $btn = 'px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition inline-flex items-center gap-1.5'; @endphp
<div class="flex flex-wrap items-center gap-1.5">
    @if ($version)
        <button type="button" @click="view({{ $document->id }})" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
            <i class="fa-regular fa-eye"></i> VIEW
        </button>
        <a href="{{ route('audit-bank.files.show', $version) }}?download=1" class="{{ $btn }}" title="Unduh versi aktif">
            <i class="fa-solid fa-download"></i> Download
        </a>
    @endif
    <button type="button" @click="openHistory({{ $document->id }})" class="{{ $btn }}" title="Riwayat versi">
        <i class="fa-solid fa-clock-rotate-left"></i> Versi
    </button>
    @if ($canManage)
        <button type="button" @click="openReplace({{ $document->id }})" class="{{ $btn }}" title="Unggah file pengganti (versi baru)">
            <i class="fa-solid fa-arrow-up-from-bracket"></i> Ganti
        </button>
        @if (($supportingCategories ?? collect())->count() > 1 && $document->category?->group === \App\Models\BankDocumentCategory::GROUP_SUPPORTING)
            <button type="button" @click="openMove({{ $document->id }})" class="{{ $btn }}" title="Pindahkan ke kategori lain (mis. salah unggah)" data-bank-move>
                <i class="fa-solid fa-right-left"></i> Pindah
            </button>
        @endif
        <button type="button" @click="openEdit({{ $document->id }})" class="{{ $btn }}" title="Ubah nama & deskripsi dokumen">
            <i class="fa-solid fa-pen"></i>
        </button>
        <form method="POST" action="{{ route('audit-bank.documents.archive', $document) }}"
            data-confirm="{{ 'Arsipkan dokumen "'.$document->title.'"? File dan riwayat versinya tetap tersimpan dan dapat dipulihkan.' }}">
            @csrf @method('PATCH')
            <button type="submit" class="{{ $btn }} hover:!border-red-300 hover:!text-red-600" title="Arsipkan dokumen">
                <i class="fa-solid fa-box-archive"></i>
            </button>
        </form>
    @endif
</div>
