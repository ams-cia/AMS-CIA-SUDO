{{-- Informasi dokumen aktif: nama, file, format, ukuran, tanggal upload, pengunggah, versi, deskripsi --}}
@php $version = $document->currentVersion; @endphp
<dl class="grid grid-cols-[7.5rem_1fr] gap-x-3 gap-y-1 text-[11px]">
    <dt class="text-gray-400">Nama dokumen</dt>
    <dd class="text-gray-900 font-semibold break-words">{{ $document->title }}</dd>
    @if ($version)
        <dt class="text-gray-400">Nama file</dt>
        <dd class="text-gray-800 break-all">{{ $version->file_name }}</dd>
        <dt class="text-gray-400">Format · Ukuran</dt>
        <dd class="text-gray-800"><span class="font-bold">{{ strtoupper($version->extension) }}</span> · {{ $version->size_label }}</dd>
        <dt class="text-gray-400">Tanggal upload</dt>
        <dd class="text-gray-800">{{ $version->created_at->translatedFormat('d M Y H:i') }}</dd>
        <dt class="text-gray-400">Pengunggah</dt>
        <dd class="text-gray-800">{{ $version->uploader?->name ?? '-' }}</dd>
        <dt class="text-gray-400">Versi</dt>
        <dd class="text-gray-800"><span class="font-bold text-citilinkDarkGreen">{{ $version->label }}</span> <span class="text-gray-400">(aktif · {{ $document->versions->count() }} versi)</span></dd>
    @endif
    <dt class="text-gray-400">Deskripsi</dt>
    <dd class="text-gray-700 whitespace-pre-line break-words">{{ $document->description ?: '-' }}</dd>
</dl>
