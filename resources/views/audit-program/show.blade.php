@use('App\Models\AuditProcedure')
<x-app-layout>
    @php
        // Tahap: status tersimpan + tahap akhir Completed (Audit Program bertanda tangan diunggah Ketua Tim)
        $statuses = [...array_keys(AuditProcedure::STATUSES), 'Signed'];
        $currentIndex = $procedure->stepIndex();
        $engagement = $procedure->engagement;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : '-';
        $user = auth()->user();
        $spt = $engagement?->spt;
        // Dikembalikan untuk perbaikan: catatan tinjauan terakhir menunggu diperbaiki Ketua Tim
        $returned = $procedure->status === 'In Progress' && filled($procedure->review_note);
        $statusTone = match (true) {
            $procedure->isSigned() => 'done',
            $returned => 'bad',
            default => ['Not Started' => 'idle', 'In Progress' => 'info'][$procedure->status] ?? 'wait',
        };

        // Ruang kerja review: satu item per bagian I–V DA-004AP
        $detail = fn (array $pelaksana, ?string $waktu, ?string $keterangan) => collect([
            'Pelaksana' => implode(', ', $pelaksana ?: AuditProcedure::DEFAULT_EXECUTORS), 'Waktu' => $waktu, 'Keterangan' => $keterangan,
        ])->filter(fn ($value) => filled($value))->map(fn ($value, $label) => "{$label}: {$value}")->implode("\n");
        $single = fn (string $row, string $field, string $label) => [
            ['label' => $label, 'text' => $procedure->{$field}, 'target' => '[data-section="'.$field.'"]', 'need' => true],
            // I & II tanpa Pelaksana & Waktu (AuditProcedure::ROWS_WITHOUT_EXECUTOR): hanya Keterangan
            ['label' => 'Keterangan', 'text' => $procedure->row($row, 'keterangan'), 'target' => '[data-ap-row="'.$row.'"]'],
        ];
        $butir = fn (string $row, array $list) => collect($list)->map(fn ($item, $i) => [
            'label' => 'Butir '.($i + 1), 'text' => trim(\App\Support\RichText::plain($item['text'])."\n".$detail($item['pelaksana'], $item['waktu'], $item['keterangan'])),
            'target' => '[data-ap-item="'.$row.'.'.$i.'"]', 'need' => true, 'butir' => true,
        ])->values()->all();
        $steps = fn (string $row) => $butir($row, $procedure->stepItems($row)) ?: [['label' => 'Langkah Kerja', 'text' => '', 'target' => '[data-ap-row="'.$row.'"]', 'need' => true]];
        $blocks = [
            'tujuan' => $single('tujuan', 'objective', 'Tujuan'),
            'ruang_lingkup' => $single('ruang_lingkup', 'scope', 'Ruang Lingkup'),
            'pendahuluan' => $steps('pendahuluan'),
            'lanjutan' => [
                ...(filled($procedure->risk_identification) ? [['label' => 'Identifikasi Risiko', 'text' => $procedure->risk_identification, 'target' => '[data-section="risk_identification"]']] : []),
                ...$steps('lanjutan'),
            ],
            'penyelesaian' => $butir('penyelesaian', $procedure->completionItems()),
        ];
        // Komentar tinjauan yang masih terbuka pada tiap bagian
        $sectionRow = fn (string $section) => ['objective' => 'tujuan', 'scope' => 'ruang_lingkup', 'risk_identification' => 'lanjutan'][$section] ?? \Illuminate\Support\Str::before($section, '.');
        $openComments = collect($review['threads'])->filter(fn ($thread) => ! $thread['resolved'] && $thread['section'])->countBy(fn ($thread) => $sectionRow($thread['section']));
        $parts = collect(AuditProcedure::PROGRAM_ROWS)->map(function ($label, $key) use ($blocks, $openComments) {
            [$mark, $title] = explode('. ', $label, 2);
            $missing = collect($blocks[$key])->filter(fn ($block) => ! empty($block['need']) && \App\Support\ReviewText::plain($block['text']) === '')->pluck('label');
            $open = $openComments[$key] ?? 0;
            $butirCount = collect($blocks[$key])->where('butir', true)->count();

            return [
                'key' => $key, 'mark' => $mark, 'title' => $title, 'target' => '[data-ap-row="'.$key.'"]', 'blocks' => $blocks[$key], 'missing' => $missing, 'open' => $open,
                'badge' => $butirCount ? $butirCount.' butir' : null, 'tone' => $open > 0 || $missing->isNotEmpty() ? 'wait' : 'done',
            ];
        })->values();
        $active = ($parts->firstWhere('open', '>', 0) ?? $parts->first())['key'];

        $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->locale('id')->translatedFormat('d F Y') : null;
        [$start, $end] = match (true) {
            (bool) $procedure->execution_start => [$procedure->execution_start, $procedure->execution_end],
            (bool) $spt?->tanggal_mulai => [$spt->tanggal_mulai, $spt->tanggal_selesai],
            default => [$engagement?->start_date, $engagement?->end_date],
        };
        $fields = $parts->flatMap(fn ($part) => collect($part['blocks'])->map(fn ($block) => ['label' => $block['label'], 'value' => $block['text'], 'target' => $block['target'], 'item' => $part['key'], 'mark' => $part['mark'], 'tone' => $part['tone']]))
            ->concat([
                ['label' => 'No. KKP', 'value' => $procedure->working_paper_code, 'target' => '[data-ap-field="kkp"]'],
                ['label' => 'Ref. SPT', 'value' => $spt?->nomor_surat, 'target' => '[data-ap-field="ref"]'],
                ['label' => 'Obyek Pemeriksaan', 'value' => $engagement?->department?->name, 'target' => '[data-ap-field="obyek"]'],
                ['label' => 'Sasaran Pemeriksaan', 'value' => $procedure->area, 'target' => '[data-ap-field="sasaran"]'],
                ['label' => 'Periode Pemeriksaan', 'value' => $procedure->audit_period, 'target' => '[data-ap-field="periode"]'],
                ['label' => 'Tanggal Pelaksanaan', 'value' => $start ? $date($start).' s.d. '.($date($end) ?? '-') : null, 'target' => '[data-ap-field="pelaksanaan"]'],
                ['label' => 'Disiapkan Oleh', 'value' => $spt?->ketuaTim?->name ?? $procedure->creator?->name, 'target' => '[data-ap-sign="1"]'],
                ['label' => 'Diperiksa Oleh', 'value' => $spt?->penyelia?->name, 'target' => '[data-ap-sign="2"]'],
                ['label' => 'Disetujui Oleh', 'value' => $spt?->penanggungjawab?->name, 'target' => '[data-ap-sign="3"]'],
            ]);

        $tabs = [
            'doc' => ['label' => 'Audit Program', 'sub' => $procedure->procedure_code],
            'info' => ['label' => 'Informasi & Dokumen', 'sub' => $procedure->documents->count().' file pendukung'],
        ];
        if ($procedure->isSigned()) {
            $tabs['signed'] = ['label' => 'AP Bertanda Tangan', 'sub' => 'Completed'];
        }
        $signedIsImage = in_array(strtolower(pathinfo((string) $procedure->signed_file_path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true);

        // Peran sesuai SPT: [peran, nama, progres, sudah selesai, peran saya]
        $roles = [
            ['Ketua Tim', $spt?->ketuaTim?->name ?? $procedure->creator?->name, $procedure->isDone() ? 'Diajukan '.$fmt($procedure->completed_at) : 'Belum diajukan', $procedure->isDone(), $spt?->ketua_tim_id && (int) $spt->ketua_tim_id === (int) $user->id],
            ['Penyelia', $spt?->penyelia?->name, $procedure->penyelia_reviewed_at ? 'Disetujui '.$fmt($procedure->penyelia_reviewed_at) : 'Belum menyetujui', (bool) $procedure->penyelia_reviewed_at, $procedure->isPenyelia($user)],
            ['Penanggung Jawab', $spt?->penanggungjawab?->name, $procedure->reviewed_at ? 'Disetujui '.$fmt($procedure->reviewed_at) : 'Belum menyetujui', (bool) $procedure->reviewed_at, $procedure->isPenanggungjawab($user)],
        ];
        $history = collect([
            ['Audit Program dibuat', $procedure->creator?->name, $procedure->created_at],
            ['Pengujian dimulai', null, $procedure->started_at],
            ['Diajukan untuk ditinjau', null, $procedure->completed_at],
            ['Disetujui Penyelia', $procedure->penyeliaReviewer?->name, $procedure->penyelia_reviewed_at],
            ['Disetujui Penanggung Jawab', $procedure->reviewer?->name, $procedure->reviewed_at],
            ['AP bertanda tangan diunggah', $procedure->signedUploader?->name, $procedure->isSigned() ? $procedure->signed_uploaded_at : null],
        ])->filter(fn ($entry) => $entry[2])->reverse()->sortByDesc(fn ($entry) => $entry[2]->timestamp)->values();
    @endphp

    <style>
        /* Highlight teks yang dikomentari (ala Google Docs, sama seperti review SPT & KKP) */
        mark.spt-mark { background: rgba(251, 191, 36, .32); border-bottom: 2px solid rgba(217, 119, 6, .65); color: inherit; cursor: pointer; border-radius: 2px; transition: background-color .15s ease; }
        mark.spt-mark:hover, mark.spt-mark.is-active { background: rgba(251, 191, 36, .72); }
        mark.spt-mark.is-draft { background: rgba(56, 189, 248, .35); border-bottom-color: rgba(2, 132, 199, .8); cursor: default; }
    </style>

    <div class="rvw-host" x-data="sptReview(@js($review))" data-ap-review>
        <x-review.workspace :back="route('audit-programs.index', ['engagement' => $procedure->audit_engagement_id])" :code="$procedure->procedure_code"
            :title="$spt?->perihal ?: ($engagement->title ?? $procedure->area)" :items="$parts" :active="$active" :tabs="$tabs" item-name="Bagian" :print="route('audit-programs.print', $procedure)">
            <x-slot:actions>
                @if ($canEdit)
                    <a href="{{ route('audit-programs.edit', $procedure) }}" class="rvw-btn"><i class="fa-solid fa-pen"></i> Edit</a>
                @elseif ($editLocked)
                    {{-- Sudah Approved Penanggung Jawab: Ketua Tim tidak dapat mengubah Audit Program lagi --}}
                    <button type="button" disabled data-edit-locked class="rvw-btn" title="Audit Program sudah disetujui (Approved) Penanggung Jawab sehingga tidak dapat diubah lagi."><i class="fa-solid fa-lock"></i> Edit</button>
                @endif
                <a href="{{ route('audit-programs.print', $procedure) }}" target="_blank" class="rvw-btn is-primary"><i class="fa-solid fa-print"></i> Cetak Audit Program</a>
                @can('manage-data')
                    <form method="POST" action="{{ route('audit-programs.destroy', $procedure) }}" data-confirm="{{ "Hapus prosedur {$procedure->procedure_code}?" }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rvw-btn is-danger"><i class="fa-solid fa-trash-can"></i> Hapus</button>
                    </form>
                @endcan
            </x-slot:actions>

            <x-slot:alerts>
                @include('components.review.flash')
            </x-slot:alerts>

            <x-slot:left>
                @foreach ($parts as $part)
                    @php
                        $alert = match (true) {
                            $part['open'] > 0 => ['title' => $part['open'].' komentar tinjauan terbuka', 'text' => 'Lihat kartu komentar pada panel kanan.', 'tone' => 'wait'],
                            $part['missing']->isNotEmpty() => ['title' => 'Isian belum lengkap', 'text' => $part['missing']->implode(PHP_EOL), 'tone' => 'wait'],
                            default => null,
                        };
                        $filled = $part['missing']->isEmpty() ? 'Terisi lengkap' : 'Belum lengkap';
                    @endphp
                    <x-review.item :item="$part" :active="$part['key'] === $active" :status="$filled" :badge="$part['badge']" :meta="'Bagian '.$part['mark'].' Audit Program'"
                        :alert="$alert" :blocks="$part['blocks']" :verdict="'Status Audit Program: '.$procedure->status_label" />
                @endforeach
            </x-slot:left>

            <x-slot:tools>
                @if ($review['canComment'])
                    <button type="button" class="rvw-icon" @click="openComposer(true); $dispatch('rvw-open-right')" title="Komentar umum"><i class="fa-regular fa-comment-dots"></i></button>
                @endif
            </x-slot:tools>

            <x-slot:doc>
                <div x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)">
                    @include('audit-program.partials.document')
                </div>
            </x-slot:doc>

            <x-slot:fields>
                <x-review.fields :rows="$fields" :active="$active" />
            </x-slot:fields>

            <x-slot:panes>
                <div class="rvw-pane" data-rvw-pane="info" hidden>
                    @include('audit-program.partials.meta')
                </div>
                @if ($procedure->isSigned())
                    {{-- Berkas dimuat saat tab-nya dibuka --}}
                    <div class="rvw-pane is-frame" data-rvw-pane="signed" hidden>
                        @if ($signedIsImage)
                            <img data-src="{{ route('audit-programs.signed', $procedure) }}" alt="Audit Program bertanda tangan">
                        @else
                            <iframe data-src="{{ route('audit-programs.signed', $procedure) }}" title="Audit Program bertanda tangan"></iframe>
                        @endif
                    </div>
                @endif
            </x-slot:panes>

            <x-slot:right>
                <div class="rvw-result">
                    <h3 class="rvw-result-code">{{ $procedure->procedure_code }}</h3>
                    <p class="rvw-result-title">{{ 'Sasaran: '.$procedure->area.' · '.($engagement->engagement_code ?? '-').' · Auditor: '.$procedure->auditor_names }}</p>

                    <div class="rvw-status is-{{ $statusTone }}">
                        @if ($procedure->isSigned())
                            <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold bg-citilinkDarkGreen text-white border-citilinkDarkGreen"><i class="fa-solid fa-flag-checkered"></i> Completed</span>
                        @else
                            @include('audit-program.partials.status-badge', ['status' => $procedure->status])
                        @endif
                        <span class="text-[11px] font-mono font-bold text-citilinkDarkGreen">{{ $procedure->working_paper_code }}</span>
                    </div>

                    @if ($returned)
                        <div class="rvw-alert is-bad">
                            <i class="fa-solid fa-rotate-left"></i>
                            <div><strong>Dikembalikan untuk diperbaiki</strong><span>{{ $procedure->review_note }}</span></div>
                        </div>
                    @elseif (filled($procedure->review_note) && $procedure->isDone())
                        <p class="rvw-note"><i class="fa-regular fa-note-sticky"></i> Catatan tinjauan{{ $procedure->status === 'Completed' ? ' sebelumnya' : '' }}: {{ $procedure->review_note }}</p>
                    @endif

                    <!-- Aksi sesuai peran -->
                    <div class="mt-4">
                        @include('audit-program.partials.actions')
                    </div>
                </div>

                {{-- Tahap akhir: Ketua Tim mengunggah Audit Program yang sudah ditandatangani basah Penyelia & Penanggungjawab --}}
                @if ($procedure->status === 'Reviewed')
                    <details class="rvw-sec" open data-ap-signed>
                        <summary>AP Bertanda Tangan <small>{{ $procedure->isSigned() ? 'Completed' : 'Menunggu' }}</small></summary>
                        <div class="rvw-sec-body text-xs space-y-2">
                            @if ($procedure->isSigned())
                                <p class="text-green-700 font-bold"><i class="fa-solid fa-flag-checkered mr-1"></i>
                                    Completed — Audit Program bertanda tangan diunggah oleh {{ $procedure->signedUploader->name ?? 'Ketua Tim' }} pada {{ $fmt($procedure->signed_uploaded_at) }}.
                                    <a href="{{ route('audit-programs.signed', $procedure) }}" target="_blank" class="ml-1 text-citilinkDarkGreen underline"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                                </p>
                            @else
                                <p class="text-amber-700 font-bold"><i class="fa-solid fa-hourglass-half mr-1"></i>
                                    Menunggu Ketua Tim {{ $spt?->ketuaTim?->name ?? '-' }} mengunggah Audit Program yang sudah ditandatangani basah oleh Penyelia dan Penanggungjawab.
                                </p>
                            @endif
                            @if ($procedure->canUploadSigned($user))
                                <form method="POST" action="{{ route('audit-programs.signed.store', $procedure) }}" enctype="multipart/form-data">
                                    @csrf
                                    <label class="inline-flex items-center gap-1.5 px-3 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer transition">
                                        <i class="fa-solid fa-upload"></i> {{ $procedure->isSigned() ? 'Ganti Audit Program Bertanda Tangan' : 'Upload Audit Program Bertanda Tangan' }}
                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
                                    </label>
                                    <span class="block mt-1 text-[10px] text-gray-400">PDF / PNG / JPG, maks. 10 MB</span>
                                </form>
                            @endif
                        </div>
                    </details>
                @endif

                <details class="rvw-sec" open>
                    <summary>Komentar <small><span x-text="openThreads.length">0</span> terbuka · <span x-text="resolvedThreads.length">0</span> selesai</small></summary>
                    @if ($review['canComment'])
                        <!-- Petunjuk mode tinjauan -->
                        <div class="rvw-sec-body">
                            <p class="rvw-note" style="margin-top: 0; white-space: normal;"><strong>Mode Tinjauan Audit Program</strong> — blok teks pada dokumen lalu klik <strong>Tambah komentar</strong>.
                                @if ($canEdit) Perbaiki bagian yang dikomentari lewat tombol <strong>Edit</strong>, lalu balas komentarnya. @endif</p>
                        </div>
                    @endif
                    <div class="rvw-comments">@include('spt.partials.review-panel')</div>
                </details>

                <details class="rvw-sec" open>
                    <summary>Alur Audit Program <small>{{ $currentIndex }}/{{ count($statuses) }} tahap</small></summary>
                    <div class="rvw-sec-body">
                        <ol class="rvw-steps" data-ap-stepper>
                            @foreach ($statuses as $index => $status)
                                @php
                                    $state = $index < $currentIndex ? 'done' : ($index === $currentIndex ? 'current' : 'todo');
                                    // Tahap tinjauan yang belum disetujui tetap "Direview oleh ...", yang sudah disetujui menjadi "Approved ..."
                                    [$stepTitle, $stepHint] = match (true) {
                                        $status === 'Signed' => AuditProcedure::FINAL_STEP,
                                        $state !== 'done' && isset(AuditProcedure::PENDING_STEP_LABELS[$status]) => AuditProcedure::PENDING_STEP_LABELS[$status],
                                        default => AuditProcedure::STEP_LABELS[$status] ?? [$status, AuditProcedure::STATUSES[$status]],
                                    };
                                @endphp
                                <li data-step="{{ $state }}">
                                    <span class="rvw-step-dot">@if ($state === 'done')<i class="fa-solid fa-check"></i>@endif</span>
                                    <span><b>{{ $stepTitle }}</b><small>{{ $stepHint }}</small></span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </details>

                <details class="rvw-sec" open>
                    <summary>Peran &amp; Progres</summary>
                    <div class="rvw-sec-body rvw-roles">
                        @foreach ($roles as [$role, $name, $progress, $done, $isMe])
                            <div class="rvw-role{{ $isMe ? ' is-me' : '' }}">
                                <div class="rvw-role-head"><b>{{ $role }}@if ($isMe) <em class="rvw-me not-italic">ANDA</em>@endif</b> <span>{{ $name ?? '-' }}</span></div>
                                <div class="text-[11.5px] mt-1 {{ $done ? 'text-green-700 font-semibold' : 'text-gray-400' }}"><i class="{{ $done ? 'fa-solid fa-circle-check' : 'fa-regular fa-clock' }}"></i> {{ $progress }}</div>
                            </div>
                        @endforeach
                    </div>
                </details>

                <details class="rvw-sec" open>
                    <summary>Riwayat <small>{{ $history->count() }}</small></summary>
                    <div class="rvw-sec-body">
                        <ol class="rvw-history">
                            @foreach ($history as [$action, $by, $at])
                                <li>
                                    <p class="text-gray-800"><strong>{{ $action }}</strong></p>
                                    <p class="text-[11px] text-gray-400">{{ $by ? $by.' · ' : '' }}{{ $fmt($at) }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </details>
            </x-slot:right>
        </x-review.workspace>

        <!-- Pesan singkat hasil aksi komentar -->
        <div x-show="flash.message" x-cloak x-transition.opacity
            class="fixed bottom-6 right-6 z-50 max-w-sm px-4 py-3 rounded-xl shadow-lg border text-sm font-medium flex items-center gap-2"
            :class="flash.type === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-white border-emerald-200 text-gray-800'">
            <i class="fa-solid" :class="flash.type === 'error' ? 'fa-circle-exclamation text-red-500' : 'fa-circle-check text-emerald-600'"></i>
            <span x-text="flash.message"></span>
        </div>

        <!-- Tombol melayang saat teks diblok -->
        <button type="button" x-show="selection" x-cloak
            :style="selection ? `top:${selection.top}px;left:${selection.left}px` : ''"
            @mousedown.prevent @click="openComposer(); $dispatch('rvw-open-right')"
            class="fixed z-50 -translate-x-1/2 inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-full shadow-lg ring-2 ring-white">
            <i class="fa-regular fa-comment-dots"></i> Tambah komentar
        </button>
    </div>

    @include('spt.partials.review-script')
</x-app-layout>
