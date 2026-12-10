{{-- Backend · Perubahan Format Surat · editor draft seperti Word (resources/js/formats/editor.js, TinyMCE) --}}
<x-app-layout>
    <div class="fmted" x-data="formatEditor(@js($config))" data-format-editor="{{ $type->key }}" @keydown.window.ctrl.s.prevent="save()">
        <!-- Bilah atas -->
        <div class="fmted-top">
            <a href="{{ route('backend.formats.group', $type->group()) }}" class="fmted-icon" title="Kembali" aria-label="Kembali"><i class="fa-solid fa-arrow-left"></i></a>
            <div class="fmted-name">
                <small>{{ $type->label() }} · Draft</small>
                <input type="text" x-model="name" maxlength="150" @input="dirty = true" aria-label="Nama format">
            </div>
            <span class="fmted-status" :class="dirty ? 'is-dirty' : ''" x-text="status"></span>
            <div class="fmted-actions">
                <label class="fmted-btn" title="Unggah file Word (.docx) format baru sebagai bahan edit">
                    <i class="fa-solid" :class="importing ? 'fa-spinner fa-spin' : 'fa-file-word'"></i> Import Word
                    <input type="file" accept=".docx" class="sr-only" @change="importWord($event)" :disabled="importing">
                </label>
                <button type="button" class="fmted-btn" @click="preview()"><i class="fa-regular fa-eye"></i> Pratinjau</button>
                <button type="button" class="fmted-btn is-primary" @click="save()" :disabled="saving"><i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> Simpan Draft</button>
                <button type="button" class="fmted-btn is-amber" @click="publish()" :disabled="saving"><i class="fa-solid fa-bolt"></i> Aktifkan</button>
            </div>
        </div>
        @if (session('error'))
            <p class="rvw-flash is-bad"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</p>
        @endif

        <div class="fmted-body">
            <!-- Kiri: kotak data -->
            <aside class="fmted-side" data-fmted-fields>
                <div class="fmted-side-head"><strong>Data Sistem</strong><small>Klik untuk menyisipkan di posisi kursor</small>
                    <input type="search" x-model="search" placeholder="Cari data…" aria-label="Cari data"></div>
                <div class="fmted-scroll">
                    <template x-if="missing.length">
                        <div class="fmted-missing"><strong><i class="fa-solid fa-triangle-exclamation"></i> Wajib ada sebelum diaktifkan</strong>
                            <template x-for="item in missing" :key="item"><span x-text="item"></span></template></div>
                    </template>
                    <template x-for="group in groups()" :key="group.name">
                        <div class="fmted-group">
                            <p x-text="group.name"></p>
                            <template x-for="field in group.fields" :key="field.key">
                                <button type="button" :class="used[field.key] ? 'is-used' : (field.required ? 'is-required' : '')" @mousedown.prevent @click="insertField(field.key)" :title="used[field.key] ? 'Sudah ada di dokumen' : (field.required ? 'Wajib ada di dokumen' : 'Sisipkan')">
                                    <i class="fa-solid" :class="used[field.key] ? 'fa-circle-check' : (field.required ? 'fa-circle-exclamation' : 'fa-plus')"></i><span x-text="field.label"></span>
                                </button>
                            </template>
                        </div>
                    </template>
                </div>
            </aside>

            <!-- Tengah: kertas -->
            <section class="fmted-center">
                <div class="fmted-tabs" x-show="Object.keys(parts).length > 1">
                    <template x-for="(label, key) in parts" :key="key">
                        <button type="button" :class="part === key ? 'is-active' : ''" @click="setPart(key)" x-text="label"></button>
                    </template>
                </div>
                <div class="fmted-paper"><textarea x-ref="editor" class="sr-only" aria-label="Isi format"></textarea></div>
                <p class="fmted-hint"><i class="fa-solid fa-circle-info"></i> Kotak <b class="k1">biru</b> = data dari sistem (klik dua kali untuk mengatur). Garis <b class="k2">oranye</b> = bagian yang diulang otomatis. Garis <b class="k3">ungu</b> = tampil hanya bila datanya ada / kosong.</p>
            </section>

            <!-- Kanan: pengaturan halaman -->
            <aside class="fmted-side is-right" data-fmted-settings>
                <div class="fmted-side-head"><strong>Pengaturan Halaman</strong><small>Satuan milimeter</small></div>
                <div class="fmted-scroll fmted-form">
                    <label>Ukuran kertas
                        <select x-model="settings.paper" @change="layout()"><template x-for="(size, key) in config.papers" :key="key"><option :value="key" :selected="settings.paper === key" x-text="`${key} (${size[0]} × ${size[1]} mm)`"></option></template></select></label>
                    <label>Orientasi
                        <select x-model="settings.orientation" @change="layout()"><option value="portrait">Potret (tegak)</option><option value="landscape">Lanskap (mendatar)</option></select></label>
                    <fieldset><legend>Margin</legend>
                        <template x-for="[side, label] in sides" :key="side"><label><span x-text="label"></span><input type="number" step="0.1" min="0" max="120" x-model.number="settings.margin[side]" @input="layout()"></label></template></fieldset>
                    <label>Jenis huruf
                        <select x-model="settings.font" @change="layout()"><template x-for="(stack, key) in config.fonts" :key="key"><option :value="key" :selected="settings.font === key" x-text="key"></option></template></select></label>
                    <fieldset><legend>Huruf</legend>
                        <label><span>Ukuran (pt)</span><input type="number" step="0.5" min="5" max="36" x-model.number="settings.size" @input="layout()"></label>
                        <label><span>Spasi baris</span><input type="number" step="0.05" min="0.8" max="4" x-model.number="settings.line" @input="layout()"></label></fieldset>
                    <label>Kop surat (logo)
                        <select x-model="settings.header" @change="layout()"><option value="all">Di setiap halaman</option><option value="first">Halaman pertama saja</option><option value="none">Tanpa kop</option></select></label>
                    <label>Jarak kop dari tepi atas <input type="number" step="0.1" min="0" max="100" x-model.number="settings.header_top" @input="layout()"></label>
                    <label>Kaki halaman
                        <select x-model="settings.footer" @change="layout()"><option value="all">Di setiap halaman</option><option value="none">Tanpa kaki halaman</option></select></label>
                    <label>Jarak kaki dari tepi bawah <input type="number" step="0.1" min="0" max="100" x-model.number="settings.footer_bottom" @input="layout()"></label>

                    <template x-if="Object.keys(parts).length > 1">
                        <div class="fmted-part">
                            <p>Khusus bagian “<span x-text="parts[part]"></span>”</p>
                            <label>Orientasi <select x-model="partSettings().orientation" @change="layout()"><option value="">Ikuti umum</option><option value="portrait">Potret</option><option value="landscape">Lanskap</option></select></label>
                            <label>Kop <select x-model="partSettings().header" @change="layout()"><option value="">Ikuti umum</option><option value="all">Setiap halaman</option><option value="first">Halaman pertama</option><option value="none">Tanpa kop</option></select></label>
                            <label>Kaki halaman <select x-model="partSettings().footer" @change="layout()"><option value="">Ikuti umum</option><option value="all">Setiap halaman</option><option value="none">Tanpa kaki</option></select></label>
                            <fieldset><legend>Margin (kosong = umum)</legend>
                                <template x-for="[side, label] in sides" :key="side"><label><span x-text="label"></span><input type="number" step="0.1" min="0" max="120" x-model="partSettings().margin[side]" @input="layout()"></label></template></fieldset>
                            <label class="is-check"><input type="checkbox" x-model="partSettings().restart" @change="layout()"> Nomor halaman mulai dari 1</label>
                        </div>
                    </template>

                    <label>Catatan perubahan
                        <textarea rows="3" maxlength="2000" x-model="note" @input="dirty = true" placeholder="Mis. mengikuti DA-005KKP revisi 2027"></textarea></label>
                </div>
            </aside>
        </div>

        <form x-ref="publishForm" method="POST" action="{{ route('backend.formats.publish', $type->key) }}" class="hidden">@csrf</form>

        <!-- Pratinjau -->
        <div class="fmted-modal" x-show="previewUrl" x-cloak @keydown.escape.window="previewUrl = ''">
            <div class="fmted-modal-box">
                <div class="fmted-modal-head"><strong>Pratinjau format</strong><button type="button" class="fmted-icon" @click="previewUrl = ''" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button></div>
                <iframe :src="previewUrl || 'about:blank'" title="Pratinjau format"></iframe>
            </div>
        </div>
    </div>

    <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    <script>window.fmtDraftMeta = @js(['name' => $draft->name, 'note' => $draft->note ?? '']);</script>
</x-app-layout>
