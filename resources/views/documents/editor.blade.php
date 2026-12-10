@use('App\Models\AuditDocument')
{{-- Membuka & mengedit satu file di menu Documents. Perilaku: resources/js/documents/editor.js; gaya: resources/css/documents.css --}}
<x-app-layout>
    @php
        $icons = ['sheet' => ['fa-file-excel', 'is-sheet'], 'word' => ['fa-file-word', 'is-word'], 'pdf' => ['fa-file-pdf', 'is-pdf'], 'image' => ['fa-file-image', 'is-image'], 'none' => ['fa-file', 'is-file']];
        [$icon, $iconClass] = $icons[$document->editor_kind];
        $editable = in_array($document->editor_kind, ['sheet', 'word'], true);
        $back = $document->folder_id
            ? route('documents.index', ['folder' => $document->folder_id])
            : route('documents.index', $document->category === AuditDocument::GENERAL ? [] : ['category' => $document->category]);
        $reason = match (true) {
            $canEdit || ! $editable => null,
            $document->superseded_at !== null => 'Versi lama — hanya dapat dibaca.',
            $document->status === 'Final' => 'Dokumen berstatus Final — hanya dapat dibaca. Administrator dapat mengubah statusnya lewat Detail.',
            $document->isModuleAttachment() && ! $canManage => 'Lampiran modul (DTS / Audit Program) — hanya dapat dibaca di sini.',
            default => 'Hanya '.($document->uploader->name ?? 'pengunggah').' (pengunggah) atau Administrator yang dapat mengedit file ini.',
        };
    @endphp

    <div class="dw{{ $document->editor_kind === 'sheet' ? '' : ' no-outline' }}" data-doc-editor data-kind="{{ $document->editor_kind }}" data-config="{{ json_encode($config) }}">
        <header class="dw-top">
            <a href="{{ $back }}" class="dw-icon" title="Kembali ke Documents" aria-label="Kembali"><i class="fa-solid fa-chevron-left"></i></a>
            @if ($document->editor_kind === 'sheet')
                <button type="button" class="dw-icon" data-outline-toggle title="Daftar sheet" aria-label="Daftar sheet"><i class="fa-solid fa-bars-staggered"></i></button>
            @endif
            <span class="dw-file {{ $iconClass }}"><i class="fa-solid {{ $icon }}"></i></span>
            <div class="dw-name">
                @if ($canManage)
                    <input type="text" value="{{ $document->title }}" maxlength="200" data-title aria-label="Nama file" title="Klik untuk mengganti nama">
                @else
                    <span data-title>{{ $document->title }}</span>
                @endif
                <small>{{ $document->doc_code }} · {{ strtoupper($document->extension) }} · {{ $document->status }} · <span data-status>{{ $editable ? 'Memuat…' : 'Mode baca' }}</span></small>
            </div>
            <div class="dw-actions">
                @if ($editable)
                    <button type="button" class="dw-btn is-primary" data-save hidden disabled title="Simpan (Ctrl+S)"><i class="fa-solid fa-floppy-disk"></i> <span>Simpan</span></button>
                    <button type="button" class="dw-icon" data-pdf hidden title="Unduh sebagai PDF" aria-label="Unduh sebagai PDF"><i class="fa-regular fa-file-pdf"></i></button>
                    <button type="button" class="dw-icon" data-copy title="Unduh salinan isi yang sedang tampil" aria-label="Unduh salinan"><i class="fa-solid fa-file-export"></i></button>
                @endif
                <a href="{{ route('documents.download', $document) }}" class="dw-icon" title="Unduh file tersimpan" aria-label="Unduh"><i class="fa-solid fa-download"></i></a>
                @if ($editable)
                    <button type="button" class="dw-icon" data-panel-btn="history" title="Riwayat revisi" aria-label="Riwayat revisi"><i class="fa-solid fa-clock-rotate-left"></i></button>
                @endif
                <button type="button" class="dw-icon" data-panel-btn="info" title="Informasi file" aria-label="Informasi file"><i class="fa-solid fa-circle-info"></i></button>
                <button type="button" class="dw-icon" data-full title="Layar penuh" aria-label="Layar penuh"><i class="fa-solid fa-expand"></i></button>
            </div>
        </header>

        @if (session('status'))
            <p class="dw-flash"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</p>
        @endif
        @if ($reason)
            <p class="dw-flash is-wait"><i class="fa-solid fa-lock"></i> {{ $reason }}</p>
        @endif
        <div class="dw-banner" data-banner hidden><i class="fa-solid fa-triangle-exclamation"></i><span></span><button type="button" class="dw-btn" data-take hidden>Edit di sini</button><button type="button" data-close aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="dw-banner is-note" data-note hidden><i class="fa-solid fa-circle-info"></i><span></span><button type="button" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button></div>

        <div class="dw-body">
            @if ($document->editor_kind === 'sheet')
                <aside class="dw-outline">
                    <p class="dw-outline-title">{{ $document->title }}</p>
                    <div data-outline></div>
                </aside>
            @else
                <div data-outline hidden></div>
            @endif

            <div class="dw-main">
                @if ($editable)
                    <div class="dw-mount{{ $document->editor_kind === 'sheet' ? ' theme-light' : '' }}" data-mount></div>
                    <div class="dw-loading" data-loading><i class="fa-solid fa-spinner fa-spin"></i> Membuka {{ $document->file_name }}…</div>
                    <div class="dw-failed" data-failed hidden>
                        <i class="fa-regular fa-file"></i>
                        <p></p>
                        <a href="{{ route('documents.download', $document) }}" class="dw-btn is-primary"><i class="fa-solid fa-download"></i> Unduh {{ $document->file_name }}</a>
                    </div>
                @elseif ($document->editor_kind === 'pdf')
                    <iframe class="dw-frame" src="{{ route('documents.preview', $document) }}" title="{{ $document->title }}"></iframe>
                @elseif ($document->editor_kind === 'image')
                    <div class="dw-image"><img src="{{ route('documents.preview', $document) }}" alt="{{ $document->title }}"></div>
                @else
                    <div class="dw-failed">
                        <i class="fa-regular fa-file"></i>
                        <p>File {{ strtoupper($document->extension) }} belum dapat dibuka di AMS. Unduh untuk membukanya dengan aplikasinya.@if ($document->extension === 'doc') Simpan sebagai .docx lalu unggah kembali agar dapat diedit di sini.@endif</p>
                        <a href="{{ route('documents.download', $document) }}" class="dw-btn is-primary"><i class="fa-solid fa-download"></i> Unduh {{ $document->file_name }}</a>
                    </div>
                @endif
            </div>

            <aside class="dw-panel" data-panel="history" hidden>
                <p class="dw-panel-title"><i class="fa-solid fa-clock-rotate-left"></i> Riwayat Revisi</p>
                <ol class="dw-revs" data-history><li>Memuat…</li></ol>
                <p class="dw-panel-note">Setiap sesi edit menyimpan satu revisi. Isi sebelumnya dapat diunduh atau dipulihkan.</p>
            </aside>
            <aside class="dw-panel" data-panel="info" hidden>
                <p class="dw-panel-title"><i class="fa-solid fa-circle-info"></i> Informasi File</p>
                <dl class="dw-info">
                    @foreach ([
                        'Document ID' => $document->doc_code, 'Nama file' => $document->file_name, 'Kategori' => $document->category, 'Folder' => $document->folder->name ?? '-',
                        'Status' => $document->status, 'Version' => $document->version, 'Ukuran' => $document->size_label, 'Dibuat oleh' => $document->uploader->name ?? '-',
                        'Terakhir diubah' => ($document->edited_at ?? $document->created_at)->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i').' · '.(($document->editor ?? $document->uploader)->name ?? '-'),
                        'Related Audit' => $document->related_label,
                    ] as $label => $value)
                        <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                    @endforeach
                </dl>
                <a href="{{ route('documents.show', $document) }}" class="dw-btn"><i class="fa-solid fa-sliders"></i> Detail &amp; versi</a>
            </aside>
        </div>
    </div>

    @if ($editable)
        @vite('resources/js/documents/editor.js')
    @else
        <script>
            document.querySelectorAll('[data-panel-btn]').forEach(function (button) {
                button.addEventListener('click', function () { var panel = document.querySelector('[data-panel="' + button.dataset.panelBtn + '"]'); panel.hidden = !panel.hidden; button.classList.toggle('is-active', !panel.hidden); });
            });
            document.querySelector('[data-full]').addEventListener('click', function () { document.querySelector('.dw').classList.toggle('is-full'); });
        </script>
    @endif
</x-app-layout>
