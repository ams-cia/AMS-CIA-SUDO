{{-- Aksi dokumen: VIEW (popup pratinjau), Download, Riwayat Versi; Ganti / Pindah kategori / Ubah / Arsipkan bagi yang berhak --}}
@php $version = $document->currentVersion; $btn = 'aa-act'; @endphp
<div class="flex flex-wrap items-center gap-1.5">
    @if ($version)
        <button type="button" @click="view({{ $document->id }})" class="aa-act aa-act-primary">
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
            <button type="submit" class="aa-act aa-act-danger" title="Arsipkan dokumen">
                <i class="fa-solid fa-box-archive"></i>
            </button>
        </form>
    @endif
</div>
