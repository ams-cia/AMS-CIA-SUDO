{{--
    Ruang kerja review (SPT, Audit Program, KKP, DTS, Laporan Audit): panel kiri (item yang ditinjau) · tengah (dokumen A4: tab, thumbnail, alat,
    zoom, pencarian, Data Dokumen) · panel kanan (hasil tinjauan & aksi). Perilaku: resources/js/review-workspace.js,
    gaya: resources/css/review-workspace.css. Halaman pemakai dibungkus <div class="rvw-host">.

    $items  : [['key', 'mark', 'title', 'tone' => done|wait|bad|info|idle, 'target' => selector dokumen, 'url' => (opsional) pindah halaman]]
    $active : key item yang terbuka pertama kali
    $tabs   : [key => ['label', 'sub']] — tab "doc" = dokumen; tab lain berisi slot pane di [data-rvw-pane]
    Slot    : actions, alerts, left, doc (dokumen), tools (alat tambahan), fields, panes, right, extra
--}}
@props(['back', 'code', 'title', 'items', 'active', 'tabs', 'itemName' => 'Item', 'rightTitle' => 'Hasil Tinjauan', 'print' => null, 'followPage' => false])
@php $activeIndex = max(0, (int) collect($items)->search(fn ($item) => (string) $item['key'] === (string) $active)); @endphp

<div class="rvw" data-rvw data-view="doc" @if ($followPage) data-rvw-follow-page @endif>
    <!-- Bilah atas -->
    <div class="rvw-top">
        <div class="rvw-top-title">
            <span class="rvw-code">{{ $code }}</span>
            <span class="rvw-title" title="{{ $title }}">{{ $title }}</span>
        </div>
        <div class="rvw-top-actions">
            {{-- Kembali ke daftar menu asal: selalu paling kiri, sebelum tombol aksi menu (Edit, Cetak, ...) --}}
            <a href="{{ $back }}" class="rvw-btn" data-rvw-back><i class="fa-solid fa-arrow-left"></i> Kembali</a>
            {{ $actions ?? '' }}
        </div>
    </div>

    {{ $alerts ?? '' }}

    <!-- Layar sempit: pilih panel -->
    <div class="rvw-switch">
        <button type="button" data-rvw-view-btn="left"><i class="fa-solid fa-list-ul"></i> {{ $itemName }}</button>
        <button type="button" data-rvw-view-btn="doc" class="is-active"><i class="fa-regular fa-file-lines"></i> Dokumen</button>
        <button type="button" data-rvw-view-btn="right"><i class="fa-solid fa-clipboard-check"></i> Tinjauan</button>
    </div>

    <div class="rvw-body">
        <!-- Kiri: item yang ditinjau -->
        <aside class="rvw-left" data-rvw-panel="left">
            <div class="rvw-left-head">
                <a href="{{ $back }}" class="rvw-icon" title="Kembali" aria-label="Kembali"><i class="fa-solid fa-arrow-left"></i></a>
                <div class="rvw-chips" role="tablist" aria-label="Daftar {{ $itemName }}">
                    @foreach ($items as $item)
                        @php $isActive = $loop->index === $activeIndex; @endphp
                        <a href="{{ $item['url'] ?? '#' }}" role="tab" class="rvw-chip is-{{ $item['tone'] }}{{ $isActive ? ' is-active' : '' }}" aria-selected="{{ $isActive ? 'true' : 'false' }}"
                            data-rvw-chip="{{ $item['key'] }}" data-target="{{ $item['target'] ?? '' }}" @isset($item['url']) data-url="1" @endisset title="{{ $item['title'] }}">
                            <span class="rvw-mark"><b>{{ $item['mark'] }}</b></span><span class="rvw-dot"></span>
                        </a>
                    @endforeach
                </div>
                <div class="rvw-pager">
                    <button type="button" class="rvw-icon" data-rvw-step="-1" title="{{ $itemName }} sebelumnya" aria-label="{{ $itemName }} sebelumnya"><i class="fa-solid fa-chevron-left"></i></button>
                    <span data-rvw-pager>{{ $activeIndex + 1 }} / {{ count($items) }}</span>
                    <button type="button" class="rvw-icon" data-rvw-step="1" title="{{ $itemName }} berikutnya" aria-label="{{ $itemName }} berikutnya"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>
            <div class="rvw-scroll" data-rvw-left-scroll>{{ $left }}</div>
        </aside>

        <!-- Tengah: dokumen -->
        <section class="rvw-center">
            <div class="rvw-tabs">
                <button type="button" class="rvw-icon" data-rvw-toggle="left" title="Tampilkan / sembunyikan panel kiri" aria-label="Panel kiri"><i class="fa-solid fa-table-columns"></i></button>
                <div class="rvw-tablist" role="tablist">
                    @foreach ($tabs as $key => $tab)
                        <button type="button" role="tab" class="rvw-tab{{ $loop->first ? ' is-active' : '' }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-rvw-tab="{{ $key }}">
                            <span>{{ $tab['label'] }}</span><small>{{ $tab['sub'] }}</small>
                        </button>
                    @endforeach
                </div>
                <button type="button" class="rvw-icon" data-rvw-toggle="right" title="Tampilkan / sembunyikan panel kanan" aria-label="Panel kanan"><i class="fa-solid fa-table-columns fa-flip-horizontal"></i></button>
            </div>

            <div class="rvw-viewer" data-rvw-pane="doc">
                <div class="rvw-thumbs" data-rvw-thumbs aria-label="Halaman dokumen"></div>
                <div class="rvw-tools" role="toolbar" aria-label="Alat dokumen">
                    <button type="button" class="rvw-icon is-active" data-rvw-tool="select" title="Pilih teks"><i class="fa-solid fa-arrow-pointer"></i></button>
                    <button type="button" class="rvw-icon" data-rvw-tool="pan" title="Geser dokumen"><i class="fa-regular fa-hand"></i></button>
                    {{ $tools ?? '' }}
                    <span class="rvw-tools-line"></span>
                    <button type="button" class="rvw-icon" data-rvw-fit="width" title="Sesuaikan lebar"><i class="fa-solid fa-arrows-left-right"></i></button>
                    <button type="button" class="rvw-icon" data-rvw-fit="page" title="Sesuaikan satu halaman"><i class="fa-solid fa-arrows-up-down"></i></button>
                    <button type="button" class="rvw-icon" data-rvw-full title="Layar penuh (Esc untuk keluar)"><i class="fa-solid fa-expand"></i></button>
                    @if ($print)
                        <a href="{{ $print }}" target="_blank" class="rvw-icon" title="Cetak"><i class="fa-solid fa-print"></i></a>
                    @endif
                </div>
                <div class="rvw-stagewrap">
                    <div class="rvw-pill" role="toolbar" aria-label="Navigasi halaman">
                        <button type="button" class="rvw-icon" data-rvw-toggle="thumbs" title="Thumbnail halaman"><i class="fa-regular fa-images"></i></button>
                        <span class="rvw-pageno" data-rvw-pageno>… / …</span>
                        <button type="button" class="rvw-icon" data-rvw-page="-1" title="Halaman sebelumnya"><i class="fa-solid fa-arrow-left"></i></button>
                        <button type="button" class="rvw-icon" data-rvw-page="1" title="Halaman berikutnya"><i class="fa-solid fa-arrow-right"></i></button>
                        <button type="button" class="rvw-icon" data-rvw-zoom="1" title="Perbesar"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
                        <span class="rvw-zoomno" data-rvw-zoomno>100%</span>
                        <button type="button" class="rvw-icon" data-rvw-zoom="-1" title="Perkecil"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
                        <button type="button" class="rvw-icon" data-rvw-search-toggle title="Cari di dokumen"><i class="fa-solid fa-magnifying-glass"></i></button>
                        <div class="rvw-search" data-rvw-search hidden>
                            <input type="search" placeholder="Cari di dokumen…" aria-label="Cari di dokumen" data-rvw-search-input>
                            <span data-rvw-search-count></span>
                            <button type="button" class="rvw-icon" data-rvw-search-step="-1" title="Hasil sebelumnya"><i class="fa-solid fa-chevron-up"></i></button>
                            <button type="button" class="rvw-icon" data-rvw-search-step="1" title="Hasil berikutnya"><i class="fa-solid fa-chevron-down"></i></button>
                        </div>
                    </div>
                    <div class="rvw-canvas" data-rvw-canvas tabindex="0" aria-label="Dokumen">
                        <p class="rvw-loading" data-rvw-loading><i class="fa-solid fa-spinner fa-spin"></i> Menyusun halaman dokumen…</p>
                        <div class="rvw-stage" data-rvw-stage>
                            <div class="rvw-doc theme-light" data-rvw-doc>{{ $doc }}</div>
                            <div class="rvw-overlay" data-rvw-overlay aria-hidden="true"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{ $panes ?? '' }}

            <!-- Data Dokumen -->
            <div class="rvw-fields" data-rvw-fields>
                <button type="button" class="rvw-fields-head" data-rvw-toggle="fields"><i class="fa-solid fa-chevron-down"></i> Data Dokumen</button>
                <div class="rvw-fields-body">{{ $fields }}</div>
            </div>
        </section>

        <!-- Kanan: hasil tinjauan -->
        <aside class="rvw-right" data-rvw-panel="right">
            <div class="rvw-right-head">
                <span><i class="fa-solid fa-chevron-down"></i> {{ $rightTitle }}</span>
                <button type="button" class="rvw-icon" data-rvw-toggle="right" title="Tutup panel" aria-label="Tutup panel"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="rvw-scroll" data-rvw-right-scroll>{{ $right }}</div>
        </aside>
    </div>
</div>
