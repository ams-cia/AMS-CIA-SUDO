@use('App\Models\Lhp')
<x-app-layout>
    @php
        $fmt = fn ($date) => $date?->locale('id')->translatedFormat('d M Y H:i');
        $spt = $lhp->spt;
        $texts = $lhp->narrativeTexts();
        $mtlByCode = $mtlRows->keyBy('code');
        $has = fn ($value) => \App\Support\ReviewText::plain($value) !== '';

        // Ruang kerja review: bagian Laporan — Kesimpulan, Pendahuluan, uraian tiap temuan, Matriks Tindak Lanjut
        $parts = collect([
            [
                'key' => 'kesimpulan', 'mark' => 'I', 'title' => 'Kesimpulan dan Rekomendasi', 'target' => '[data-lhp-page="letter"]', 'badge' => 'Bagian I',
                'meta' => 'Surat pengantar Laporan Hasil Pemeriksaan', 'need' => ['kesimpulan'],
                'blocks' => collect(['pembuka' => 'Paragraf Pembuka', 'kesimpulan' => 'Kesimpulan', 'rekomendasi' => 'Rekomendasi', 'penutup' => 'Penutup'])
                    ->map(fn ($label, $field) => ['label' => $label, 'text' => $lhp->{$field}, 'target' => '[data-lhp-field="'.$field.'"]', 'field' => $field])->values()->all(),
            ],
            [
                'key' => 'pendahuluan', 'mark' => 'A', 'title' => 'Pendahuluan', 'target' => '[data-lhp-page="result"]', 'badge' => 'Bagian II.A',
                'meta' => 'Hasil Pemeriksaan', 'need' => Lhp::PENDAHULUAN,
                'blocks' => collect(Lhp::PENDAHULUAN)->map(fn ($field) => ['label' => Lhp::RICH_FIELDS[$field], 'text' => $lhp->{$field}, 'target' => '[data-lhp-field="'.$field.'"]', 'field' => $field])->all(),
            ],
        ]);
        foreach ($lhp->uraianFindings() as $index => $finding) {
            $row = $mtlByCode->get($finding->nomor_dts);
            $mtlTarget = '[data-lhp-mtl-row="'.($mtlRows->search(fn ($item) => $item['code'] === $finding->nomor_dts) + 1).'"]';
            $parts->push([
                'key' => 'temuan-'.$finding->id, 'mark' => (string) ($index + 1), 'title' => $finding->title, 'target' => '[data-lhp-uraian-finding="'.$finding->id.'"]', 'badge' => $finding->nomor_dts,
                'meta' => 'Risk '.$finding->risk_level.' · '.($finding->classification ?: '-').' · PIC: '.($finding->pic ?: '-'), 'need' => ['uraian', 'mtl_temuan', 'mtl_rekomendasi'],
                'blocks' => [
                    ['label' => 'Uraian Hasil Pemeriksaan', 'text' => $texts[$finding->id] ?? '', 'target' => '[data-lhp-narrative="'.$finding->id.'"]', 'field' => 'uraian'],
                    ['label' => 'Temuan (Matriks Tindak Lanjut)', 'text' => $row['temuan'] ?? '', 'target' => $mtlTarget, 'field' => 'mtl_temuan'],
                    ['label' => 'Rekomendasi (Matriks Tindak Lanjut)', 'text' => implode("\n", $row['rekomendasi'] ?? []), 'target' => $mtlTarget, 'field' => 'mtl_rekomendasi'],
                ],
            ]);
        }
        $parts->push([
            'key' => 'mtl', 'mark' => 'C', 'title' => 'Matriks Tindak Lanjut', 'target' => '[data-lhp-page="mtl"]', 'badge' => 'Lampiran',
            'meta' => $mtlRows->count().' temuan pada matriks', 'need' => array_map(fn ($i) => 'row'.$i, $mtlRows->keys()->all()),
            'blocks' => $mtlRows->map(fn ($row, $i) => [
                'label' => $row['code'].' · '.$row['status'].' · Target '.($row['target'] ?: '-'), 'text' => filled($row['temuan']) && $row['rekomendasi'] !== [] ? $row['judul'] : '',
                'target' => '[data-lhp-mtl-row="'.($i + 1).'"]', 'field' => 'row'.$i,
            ])->values()->all(),
        ]);
        // Terisi (hijau) bila seluruh isian wajib bagian itu sudah ada
        $parts = $parts->map(function ($part) use ($has) {
            $missing = collect($part['blocks'])->filter(fn ($block) => in_array($block['field'], $part['need'], true) && ! $has($block['text']))->pluck('label');

            return $part + ['missing' => $missing, 'tone' => $missing->isEmpty() && $part['need'] !== [] ? 'done' : 'wait'];
        })->values();
        $active = $parts->first()['key'];
        $fields = $parts->flatMap(fn ($part) => collect($part['blocks'])->map(fn ($block) => $block + ['value' => $block['text'], 'item' => $part['key'], 'mark' => $part['mark'], 'tone' => $part['tone']]))
            ->concat([
                ['label' => 'Nomor Laporan', 'value' => $lhp->nomor_lhp, 'target' => '[data-lhp-page="letter"] .lhp-meta tr:nth-child(5)'],
                ['label' => 'Tanggal', 'value' => $lhp->tanggal_lhp?->locale('id')->translatedFormat('d F Y'), 'target' => '[data-lhp-page="letter"] .lhp-meta tr:nth-child(7)'],
                ['label' => 'Kepada Yth', 'value' => $lhp->kepada, 'target' => '[data-lhp-page="letter"] .lhp-meta tr:nth-child(1)'],
                ['label' => 'Tembusan', 'value' => $lhp->tembusan, 'target' => '[data-lhp-page="letter"] .lhp-meta tr:nth-child(2)'],
                ['label' => 'Dari', 'value' => $lhp->dari, 'target' => '[data-lhp-page="letter"] .lhp-meta tr:nth-child(3)'],
                ['label' => 'Surat Tugas', 'value' => $spt?->nomor_surat, 'target' => '[data-lhp-spt]'],
            ]);
        $isImage = fn ($path) => in_array(strtolower(pathinfo((string) $path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true);
        $files = collect([
            'spt' => $spt?->signed_file_path ? ['Surat Tugas', 'Bertanda tangan', route('spt.signed', $spt), $isImage($spt->signed_file_path)] : null,
            'kuasa' => $lhp->surat_kuasa_path ? ['Surat Kuasa', 'Lampiran', route('lhps.surat-kuasa', $lhp), $lhp->suratKuasaIsImage()] : null,
            'signed' => $lhp->isCompleted() ? ['Laporan Bertanda Tangan', 'Completed', route('lhps.signed', $lhp), $isImage($lhp->signed_file_path)] : null,
        ])->filter();
        $tabs = ['doc' => ['label' => 'Laporan Audit', 'sub' => $lhp->nomor_lhp ?: 'Draft']] + $files->map(fn ($file) => ['label' => $file[0], 'sub' => $file[1]])->all();
    @endphp

    <div class="rvw-host">
        <x-review.workspace :back="route('lhps.index')" :code="$lhp->nomor_lhp ?: 'Draft LHP'" :title="$lhp->judul_lhp" :items="$parts" :active="$active" :tabs="$tabs"
            item-name="Bagian" :print="route('lhps.print', $lhp)">
            <x-slot:actions>
                @if ($canEdit)
                    <a href="{{ route('lhps.edit', $lhp) }}" class="rvw-btn"><i class="fa-solid fa-pen"></i> Edit</a>
                @endif
                @if ($canInlineEdit)
                    {{-- Edit isi langsung di halaman review: hanya Penyelia SPT selama Draft --}}
                    <button type="button" data-inline-start class="rvw-btn is-amber"><i class="fa-solid fa-i-cursor"></i> Edit di Review</button>
                @endif
                <a href="{{ route('lhps.print', $lhp) }}" target="_blank" class="rvw-btn is-primary"><i class="fa-solid fa-print"></i> Cetak / Save LHP PDF</a>
            </x-slot:actions>

            <x-slot:alerts>
                @include('components.review.flash')
            </x-slot:alerts>

            <x-slot:left>
                @foreach ($parts as $part)
                    @php
                        $missing = $part['missing'];
                        $alert = $missing->isEmpty() ? null : ['title' => 'Isian belum lengkap', 'text' => $missing->implode(PHP_EOL), 'tone' => 'wait'];
                        $by = $lhp->approved_at ? ($lhp->approver->name ?? 'Penanggungjawab').' menyetujui · '.$fmt($lhp->approved_at) : null;
                        $filled = $part['tone'] === 'done' ? 'Terisi lengkap' : 'Belum lengkap';
                    @endphp
                    <x-review.item :item="$part" :active="$part['key'] === $active" :status="$filled" :badge="$part['badge']" :meta="$part['meta']"
                        :alert="$alert" :blocks="$part['blocks']" :verdict="'Status Laporan: '.$lhp->status_meta['label']" :by="$by" />
                @endforeach
            </x-slot:left>

            <x-slot:tools>
                @if ($canInlineEdit)
                    <button type="button" class="rvw-icon" data-inline-start title="Edit di Review"><i class="fa-solid fa-i-cursor"></i></button>
                @endif
            </x-slot:tools>

            <x-slot:doc>
                @include('lhp.document', ['inlineEdit' => $canInlineEdit])
            </x-slot:doc>

            <x-slot:fields>
                <x-review.fields :rows="$fields" :active="$active" />
            </x-slot:fields>

            <x-slot:panes>
                {{-- Berkas dimuat saat tab-nya dibuka --}}
                @foreach ($files as $key => [$label, $sub, $url, $image])
                    <div class="rvw-pane is-frame" data-rvw-pane="{{ $key }}" hidden>
                        @if ($image)
                            <img data-src="{{ $url }}" alt="{{ $label }}">
                        @else
                            <iframe data-src="{{ $url }}" title="{{ $label }}"></iframe>
                        @endif
                    </div>
                @endforeach
            </x-slot:panes>

            <x-slot:right>
                <div class="rvw-result">
                    <h3 class="rvw-result-code">{{ $lhp->nomor_lhp ?: 'Draft LHP' }}</h3>
                    <p class="rvw-result-title">{{ $lhp->judul_lhp }}</p>
                    <div class="rvw-flow mt-4">
                        @include('partials.spt-approval-workflow', ['doc' => $lhp, 'name' => 'LHP & MTL', 'action' => route('lhps.workflow', $lhp), 'showFlash' => false])
                    </div>
                    @if ($canManageMtl)
                        <p class="rvw-empty" style="margin-top: .8rem;">
                            Matriks Tindak Lanjut (lampiran): Temuan &amp; Rekomendasi diisi Penyelia di form Laporan (II.C), ikut disetujui bersama LHP,
                            lalu masuk ke menu Recommendations setelah Laporan bertanda tangan diunggah.
                            <a href="{{ route('recommendations.index') }}" class="font-bold text-citilinkDarkGreen hover:underline">Kelola rekomendasi (MTL)</a>
                        </p>
                    @endif
                </div>

                {{-- Laporan bertanda tangan basah: setelah disetujui, Penyelia mengunggah file → Completed & isi MTL masuk menu Recommendations --}}
                @if ($lhp->isApproved())
                    <details class="rvw-sec" open data-lhp-signed>
                        <summary>Laporan Bertanda Tangan <small>{{ $lhp->isCompleted() ? 'Completed' : 'Menunggu' }}</small></summary>
                        <div class="rvw-sec-body text-xs space-y-2">
                            @if ($lhp->isCompleted())
                                <p class="text-green-700 font-bold"><i class="fa-solid fa-flag-checkered mr-1"></i>
                                    Completed — Laporan bertanda tangan diunggah oleh {{ $lhp->signedUploader->name ?? 'Penyelia' }} pada {{ $lhp->signed_uploaded_at?->locale('id')->translatedFormat('d F Y H:i') }}.
                                    <a href="{{ route('lhps.signed', $lhp) }}" target="_blank" class="ml-1 text-citilinkDarkGreen underline"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                                </p>
                                <p class="text-gray-500">Temuan &amp; Rekomendasi Matriks Tindak Lanjut sudah masuk ke <a href="{{ route('recommendations.index') }}" class="font-bold text-citilinkDarkGreen hover:underline">menu Recommendations</a>.</p>
                            @else
                                <p class="text-amber-700 font-bold"><i class="fa-solid fa-hourglass-half mr-1"></i>
                                    Menunggu Penyelia {{ $lhp->spt?->penyelia->name ?? '-' }} mengunggah Laporan Audit yang sudah ditandatangani basah.
                                </p>
                                <p class="text-gray-500">Setelah diunggah, Temuan &amp; Rekomendasi Matriks Tindak Lanjut masuk ke menu Recommendations.</p>
                            @endif
                            @if ($canUploadSigned)
                                <form method="POST" action="{{ route('lhps.signed.store', $lhp) }}" enctype="multipart/form-data">
                                    @csrf
                                    <label class="inline-flex items-center gap-1.5 px-3 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer transition">
                                        <i class="fa-solid fa-upload"></i> {{ $lhp->isCompleted() ? 'Ganti Laporan Audit Bertanda Tangan' : 'Upload Laporan Audit yang sudah Tertanda Tangani' }}
                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
                                    </label>
                                    <span class="block mt-1 text-[10px] text-gray-400">PDF / PNG / JPG, maks. 10 MB</span>
                                </form>
                            @endif
                        </div>
                    </details>
                @endif

                <details class="rvw-sec" open>
                    <summary>Kelengkapan Isi <small>{{ $parts->where('tone', 'done')->count() }}/{{ $parts->count() }} bagian</small></summary>
                    <div class="rvw-sec-body">
                        <ol class="rvw-steps">
                            @foreach ($parts as $part)
                                <li data-step="{{ $part['tone'] === 'done' ? 'done' : 'todo' }}">
                                    <span class="rvw-step-dot">@if ($part['tone'] === 'done')<i class="fa-solid fa-check"></i>@endif</span>
                                    <span><b>{{ $part['title'] }}</b><small>{{ $part['tone'] === 'done' ? 'Terisi' : 'Belum lengkap' }}</small></span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </details>

                @if ($riskLogs->isNotEmpty())
                    <details class="rvw-sec" open>
                        <summary>Log Aktivitas <small>{{ $riskLogs->count() }}</small></summary>
                        <div class="rvw-sec-body">@include('lhp.partials.risk-log', ['riskLogs' => $riskLogs])</div>
                    </details>
                @endif
            </x-slot:right>
        </x-review.workspace>
    </div>

    @if ($canInlineEdit)
        @include('partials.inline-edit-bar', [
            'url' => route('lhps.inline', $lhp), 'doc' => '[data-lhp-document]', 'paginatedClass' => 'lhp-paginated',
            'hint' => 'Hanya isi Laporan yang dapat diedit di sini; perubahan dirapikan otomatis saat disimpan (maks. 3 baris kosong beruntun).',
        ])
    @endif
</x-app-layout>
