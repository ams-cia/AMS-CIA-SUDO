{{--
    Satu isian editor rich text pada form Edit DTS (seperti KKP): penggaris, tabel, jenis & ukuran huruf, tempel tabel /
    chart / gambar dari Word, Excel, PowerPoint. Editor TinyMCE dipasang saat kartu temuan dibuka (findings/form, amsDtsEditors).
    Isian yang masih mengikuti KKP (Judul KKP belum disetujui) tampil hanya-baca.

    $item, $field, $n, $fid, $old, $sheetInput dari findings/partials/form-temuan · $locked (bool) · $placeholder · $rows (opsional)
--}}
@use('App\Support\RichText')
@if ($locked)
    {{-- Satu baris: teks polos lama tampil dengan white-space: pre-line (tanpa baris kosong tambahan) --}}
    <div class="dts-rich-view mt-1" data-dts-rich-view="{{ $field }}">@if (filled($item->{$field})){{ $item->documentHtml($field) }}@else<span class="text-gray-400 italic">{{ $placeholder }}</span>@endif</div>
@else
    <div class="dts-editor mt-1">
        <textarea id="{{ $fid($field) }}" name="{{ $n($field) }}" rows="{{ $rows ?? 4 }}" data-dts-editor
            data-upload-url="{{ route('findings.images.store', $item) }}" placeholder="{{ $placeholder }}"
            class="{{ $sheetInput }}">{{ RichText::forEditor(RichText::templateFont($old($field, $item->{$field})), true) }}</textarea>
        <p class="dts-editor-hint"><i class="fa-regular fa-clipboard mr-1"></i> Tempel (Ctrl+V) tabel dari Word / Excel atau chart / gambar langsung ke kolom ini · jenis &amp; ukuran huruf dapat diatur dari toolbar.</p>
    </div>
@endif
