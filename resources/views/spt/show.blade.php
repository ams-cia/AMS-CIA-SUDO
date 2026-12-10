@use('App\Models\Spt')
@use('App\Support\AuditAccess')
{{--
    Review SPT memakai ruang kerja review yang sama dengan Audit Program, KKP, DTS, dan Laporan Audit (components/review/workspace),
    ditambah pita tahapan persetujuan (bola Draft SPT → Review → Approved → Completed) yang menonjol di bawah bilah atas.
    Komentar ala Google Docs & edit bagian oleh Penyelia: spt/partials/review-script (sptReview).
--}}
<x-app-layout>
    @php
        $user = auth()->user();
        $isReview = $spt->status === 'REVIEW';
        $showReviewPanel = $isReview || count($review['threads']) > 0;
        $reviewConfig = array_merge($review, ['isReview' => $isReview]);
        $fmt = fn ($date) => $date ? \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d M Y H:i') : null;
        $day = fn ($date) => $date ? \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y') : null;
        $members = $spt->anggotaTim ?? collect();
        $engagement = $spt->engagements->first();
        $canOpenAudit = AuditAccess::canOpenSpt($spt, $user);

        // Pita tahapan: setiap bola memuat siapa & kapan
        $stepIndex = $spt->stepIndex();
        $stepMeta = [
            'Draft SPT' => trim(($spt->creator->name ?? $spt->penyelia->name ?? 'Penyelia').' · '.$fmt($spt->created_at), ' ·'),
            'Review' => 'Penanggungjawab: '.($spt->penanggungjawab->name ?? '-'),
            'Approved' => $spt->status === 'APPROVED' ? trim(($spt->approver->name ?? $spt->penanggungjawab->name ?? 'Penanggungjawab').' · '.$fmt($spt->approved_at), ' ·') : null,
            'Completed' => $spt->isCompleted() ? trim(($spt->signedUploader->name ?? 'Penyelia').' · '.$fmt($spt->signed_uploaded_at), ' ·') : null,
        ];
        // Tahap berjalan yang menunggu tindakan seseorang ditandai kuning menyala
        $waiting = $stepIndex < count(Spt::STEPS);

        // Panel kiri: satu item per bagian dokumen yang dapat dikomentari
        $threads = collect($review['threads'])->where('kind', '!=', 'edit');
        $person = fn ($member) => $member?->formatted_name ?? $member?->name ?? '-';
        $texts = [
            'nomor' => $spt->nomor_surat,
            'menimbang' => $spt->menimbang,
            'mengingat' => $spt->mengingat,
            'kepada' => collect([
                'Penanggungjawab: '.$person($spt->penanggungjawab),
                'Penyelia: '.$person($spt->penyelia),
                'Ketua Tim: '.$person($spt->ketuaTim),
                'Anggota Tim: '.($members->isNotEmpty() ? $members->map($person)->implode(', ') : '-'),
            ])->implode("\n"),
            'memutuskan' => $spt->memutuskan,
            'penutup' => 'Dikeluarkan di '.($spt->lokasi ?: 'Tangerang').', '.$day($spt->tanggal_surat)."\nDitandatangani: ".($spt->ditugaskan_oleh ?: '-'),
        ];
        $items = collect(Spt::COMMENTABLE_SECTIONS)->keys()->values()->map(function (string $section, int $index) use ($threads, $spt, $isReview) {
            $open = $threads->where('section', $section)->where('resolved', false);
            $done = $threads->where('section', $section)->where('resolved', true)->count();

            return [
                'key' => $section, 'mark' => (string) ($index + 1), 'title' => Spt::COMMENTABLE_SECTIONS[$section],
                'tone' => match (true) {
                    $open->isNotEmpty() => 'wait',
                    $spt->status === 'APPROVED' => 'done',
                    $done > 0 => 'done',
                    default => $isReview ? 'info' : 'idle',
                },
                'target' => '[data-section="'.$section.'"]', 'open' => $open, 'resolved' => $done,
            ];
        });
        $active = ($items->firstWhere('tone', 'wait') ?? $items->first())['key'];

        $fields = collect([
            ['label' => 'Nomor Surat', 'value' => $spt->nomor_surat, 'target' => '[data-section="nomor"]'],
            ['label' => 'Jenis SPT', 'value' => $spt->documentType().(($layout = $spt->officialLayout()) ? ' · '.$layout['label'] : '')],
            ['label' => 'Perihal', 'value' => $spt->perihal],
            ['label' => 'Annual Audit', 'value' => $spt->auditPlan ? $spt->auditPlan->nomor_pkpt.' — '.$spt->auditPlan->title : null],
            ['label' => 'Group Divisi', 'value' => $spt->department ? $spt->department->name.' ('.$spt->department->code.')' : null],
            ['label' => 'Periode Pemeriksaan', 'value' => $spt->tanggal_mulai ? $day($spt->tanggal_mulai).' s.d. '.$day($spt->tanggal_selesai) : null],
            ['label' => 'Penanggungjawab', 'value' => $spt->penanggungjawab->name ?? null, 'target' => '[data-section="kepada"]'],
            ['label' => 'Penyelia', 'value' => $spt->penyelia->name ?? null, 'target' => '[data-section="kepada"]'],
            ['label' => 'Ketua Tim', 'value' => $spt->ketuaTim->name ?? null, 'target' => '[data-section="kepada"]'],
            ['label' => 'Anggota Tim', 'value' => $members->pluck('name')->implode(', '), 'target' => '[data-section="kepada"]'],
            ['label' => 'Tanggal Surat', 'value' => $day($spt->tanggal_surat), 'target' => '[data-section="penutup"]'],
            ['label' => 'Lokasi', 'value' => $spt->lokasi, 'target' => '[data-section="penutup"]'],
            ['label' => 'Ditugaskan Oleh', 'value' => $spt->ditugaskan_oleh, 'target' => '[data-section="penutup"]'],
        ]);

        $isImage = in_array(strtolower(pathinfo((string) $spt->signed_file_path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true);
        $tabs = ['doc' => ['label' => 'Surat Perintah Tugas', 'sub' => $spt->documentType()]]
            + ($spt->isCompleted() ? ['signed' => ['label' => 'SPT Bertanda Tangan', 'sub' => 'Completed']] : []);
    @endphp

    <style>
        /* Highlight teks yang dikomentari (ala Google Docs) */
        mark.spt-mark { background: rgba(251, 191, 36, .32); border-bottom: 2px solid rgba(217, 119, 6, .65); color: inherit; cursor: pointer; border-radius: 2px; transition: background-color .15s ease; }
        mark.spt-mark:hover, mark.spt-mark.is-active { background: rgba(251, 191, 36, .72); }
        mark.spt-mark.is-draft { background: rgba(56, 189, 248, .35); border-bottom-color: rgba(2, 132, 199, .8); cursor: default; }
    </style>

    <div class="rvw-host" x-data="sptReview(@js($reviewConfig))">
        <x-review.workspace :back="route('spt.index')" :code="$spt->nomor_surat" :title="$spt->perihal" :items="$items" :active="$active" :tabs="$tabs"
            item-name="Bagian" :print="$isReview ? null : route('spt.pdf', $spt->id)">
            <x-slot:actions>
                @if ($spt->canEdit($user))
                    <a href="{{ route('spt.edit', $spt) }}" class="rvw-btn"><i class="fa-solid fa-pen"></i> Edit SPT</a>
                @endif
                {{-- Setelah SPT disetujui, Ketua Tim SPT dapat membuat Audit Program (engagement dibuat otomatis dari SPT bila belum ada) --}}
                @if (\App\Models\AuditProcedure::canCreateFromSpt($spt, $user))
                    <a href="{{ route('audit-programs.create', ['spt' => $spt->id]) }}" class="rvw-btn is-amber"><i class="fa-solid fa-plus"></i> Buat Audit Program</a>
                @endif
                @if (! $isReview && $engagement && $canOpenAudit)
                    <a href="{{ route('audit-programs.index', ['engagement' => $engagement->id]) }}" class="rvw-btn">
                        <i class="fa-solid fa-list-check"></i> Audit Program ({{ $engagement->procedures()->count() }})
                    </a>
                @endif
                @if ($isReview)
                    @if ($review['isApprover'])
                        <form action="{{ route('spt.approve', $spt->id) }}" method="POST" :data-confirm="approveMessage()">
                            @csrf
                            <button type="submit" class="rvw-btn is-primary"><i class="fa-solid fa-check-double"></i> Setujui (Approve) SPT</button>
                        </form>
                    @endif
                @else
                    <a href="{{ route('spt.pdf', $spt->id) }}" target="_blank" class="rvw-btn is-primary"><i class="fa-solid fa-print"></i> Cetak / Export PDF</a>
                @endif
            </x-slot:actions>

            <x-slot:alerts>
                @include('components.review.flash')

                {{-- Pita tahapan persetujuan SPT: selalu di atas & menonjol --}}
                <section class="spt-flow {{ $waiting ? 'is-waiting' : 'is-finished' }}" data-spt-steps>
                    <ol class="spt-flow-steps" data-spt-stepper style="--spt-progress: {{ min(1, $stepIndex / (count(Spt::STEPS) - 1)) }}">
                        @foreach (Spt::STEPS as $step => $hint)
                            @php $state = $loop->index < $stepIndex ? 'done' : ($loop->index === $stepIndex ? 'current' : 'todo'); @endphp
                            <li class="spt-flow-step is-{{ $state }}" data-step="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                                <span class="spt-ball" aria-hidden="true">
                                    @if ($state === 'done')
                                        <i class="fa-solid {{ $loop->last ? 'fa-flag-checkered' : 'fa-check' }}"></i>
                                    @elseif ($state === 'current')
                                        <i class="fa-solid fa-hourglass-half"></i>
                                    @else
                                        <b>{{ $loop->iteration }}</b>
                                    @endif
                                </span>
                                <span class="spt-flow-label">{{ $step }}</span>
                                <span class="spt-flow-hint">{{ $hint }}</span>
                                @if ($stepMeta[$step])<span class="spt-flow-meta" title="{{ $stepMeta[$step] }}">{{ $stepMeta[$step] }}</span>@endif
                            </li>
                        @endforeach
                    </ol>

                    <div class="spt-flow-status">
                        @if ($spt->status === 'APPROVED')
                            <p class="is-ok"><i class="fa-solid fa-circle-check"></i>
                                <span>Disetujui oleh {{ $spt->approver->name ?? ($spt->penanggungjawab->name ?? 'Penanggungjawab') }}@if ($spt->approved_at) pada {{ $fmt($spt->approved_at) }}@endif.</span>
                            </p>
                            @if ($spt->isCompleted())
                                <p class="is-ok"><i class="fa-solid fa-flag-checkered"></i>
                                    <span>Completed — SPT bertanda tangan diunggah oleh {{ $spt->signedUploader->name ?? 'Penyelia' }} pada {{ $fmt($spt->signed_uploaded_at) }}.
                                        <a href="{{ route('spt.signed', $spt) }}" target="_blank"><i class="fa-solid fa-file-signature"></i> Lihat File</a></span>
                                </p>
                            @else
                                <p class="is-wait"><i class="fa-solid fa-hourglass-half"></i>
                                    <span>Menunggu Penyelia {{ $spt->penyelia->name ?? '-' }} mengunggah SPT yang sudah ditandatangani basah.</span>
                                </p>
                            @endif
                            @if ($spt->canUploadSigned($user))
                                <form method="POST" action="{{ route('spt.signed.store', $spt) }}" enctype="multipart/form-data" class="spt-flow-upload">
                                    @csrf
                                    <label class="rvw-btn is-primary">
                                        <i class="fa-solid fa-upload"></i> {{ $spt->isCompleted() ? 'Ganti SPT Bertanda Tangan' : 'Upload SPT Bertanda Tangan' }}
                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
                                    </label>
                                    <small>PDF / PNG / JPG, maks. 10 MB</small>
                                </form>
                            @endif
                        @else
                            <p class="is-wait"><i class="fa-solid fa-hourglass-half"></i>
                                <span>Draft disusun {{ $spt->creator->name ?? ($spt->penyelia->name ?? 'Penyelia') }}@if ($spt->created_at) pada {{ $fmt($spt->created_at) }}@endif
                                    — menunggu persetujuan Penanggungjawab {{ $spt->penanggungjawab->name ?? '-' }}.</span>
                            </p>
                            <p class="is-note"><i class="fa-regular fa-comment-dots"></i>
                                <span><b x-text="openThreads.length">{{ $threads->where('resolved', false)->count() }}</b> komentar terbuka ·
                                    <b x-text="resolvedThreads.length">{{ $threads->where('resolved', true)->count() }}</b> selesai</span>
                            </p>
                        @endif
                    </div>
                </section>
            </x-slot:alerts>

            <x-slot:left>
                @foreach ($items as $item)
                    @php
                        $open = $item['open'];
                        $alert = $open->isEmpty() ? null : [
                            'title' => $open->count().' komentar perlu diperbaiki',
                            'text' => $open->take(3)->map(fn ($thread) => '• '.\Illuminate\Support\Str::limit($thread['body'], 140))->implode(PHP_EOL),
                            'tone' => 'wait',
                        ];
                        $status = match (true) {
                            $open->isNotEmpty() => $open->count().' komentar terbuka',
                            $spt->status === 'APPROVED' => 'Disetujui Penanggungjawab',
                            $item['resolved'] > 0 => 'Komentar selesai',
                            $isReview => 'Belum ada komentar',
                            default => 'Pratinjau',
                        };
                    @endphp
                    <x-review.item :item="$item" :active="$item['key'] === $active" :status="$status" :badge="'Bagian '.$item['mark']"
                        :meta="'Surat Perintah Tugas · '.$spt->documentType()" :alert="$alert"
                        :blocks="[['label' => $item['title'], 'text' => $texts[$item['key']] ?? '', 'target' => $item['target']]]"
                        :verdict="'Status SPT: '.$spt->display_status" />
                @endforeach
            </x-slot:left>

            <x-slot:tools>
                @if ($review['canComment'])
                    <button type="button" class="rvw-icon" @click="openComposer(true); $dispatch('rvw-open-right')" title="Komentar umum"><i class="fa-regular fa-comment-dots"></i></button>
                @endif
            </x-slot:tools>

            <x-slot:doc>
                <div class="spt-doc" data-spt-document data-rvw-static>
                    @if ($spt->hasOfficialLayout())
                        @include('spt.documents.official', ['interactive' => true])
                    @else
                        @include('spt.documents.legacy')
                    @endif
                </div>
            </x-slot:doc>

            <x-slot:fields>
                <x-review.fields :rows="$fields" :active="$active" />
            </x-slot:fields>

            <x-slot:panes>
                @if ($spt->isCompleted())
                    <div class="rvw-pane is-frame" data-rvw-pane="signed" hidden>
                        @if ($isImage)
                            <img data-src="{{ route('spt.signed', $spt) }}" alt="SPT Bertanda Tangan">
                        @else
                            <iframe data-src="{{ route('spt.signed', $spt) }}" title="SPT Bertanda Tangan"></iframe>
                        @endif
                    </div>
                @endif
            </x-slot:panes>

            <x-slot:right>
                <div class="rvw-result">
                    <h3 class="rvw-result-code">{{ $spt->nomor_surat }}</h3>
                    <p class="rvw-result-title">{{ $spt->perihal }}</p>
                    <p class="spt-result-status is-{{ $spt->display_status === 'REVIEW' ? 'wait' : 'done' }}">
                        <i class="fa-solid {{ $spt->isCompleted() ? 'fa-flag-checkered' : ($isReview ? 'fa-hourglass-half' : 'fa-circle-check') }}"></i> {{ $spt->display_status }}
                    </p>
                    @if ($isReview && $review['isApprover'])
                        <form action="{{ route('spt.approve', $spt->id) }}" method="POST" :data-confirm="approveMessage()" class="mt-3">
                            @csrf
                            <button type="submit" class="rvw-btn is-primary w-full justify-center"><i class="fa-solid fa-check-double"></i> Setujui (Approve) SPT</button>
                        </form>
                    @endif
                </div>

                @if ($showReviewPanel)
                    <details class="rvw-sec" open>
                        <summary>Komentar <small><span x-text="openThreads.length">0</span> terbuka · <span x-text="resolvedThreads.length">0</span> selesai</small></summary>
                        @if ($isReview)
                            <div class="rvw-sec-body">
                                <p class="rvw-note" style="margin-top: 0; white-space: normal;"><strong>Mode Review</strong> — menunggu persetujuan Penanggungjawab
                                    <strong>{{ $spt->penanggungjawab->name ?? '-' }}</strong>. Penyelia: <strong>{{ $spt->penyelia->name ?? '-' }}</strong>.
                                    @if ($review['canComment'])
                                        Blok teks pada draft lalu klik <strong>Tambah komentar</strong>.
                                    @endif
                                    @if ($review['canEdit'])
                                        Perbaiki bagian yang dikomentari lewat tombol <strong>Edit</strong> di samping bagian dokumen, lalu balas komentar untuk mengonfirmasi perbaikan.
                                    @elseif ($review['isApprover'])
                                        Tandai komentar <strong>selesai</strong> setelah diperbaiki.
                                    @endif
                                </p>
                            </div>
                        @endif
                        <div class="rvw-comments">@include('spt.partials.review-panel')</div>
                    </details>
                @endif

                <details class="rvw-sec" open>
                    <summary>Tim Audit <small>{{ 3 + $members->count() }} orang</small></summary>
                    <div class="rvw-sec-body">
                        <dl class="spt-team">
                            @foreach (['Penanggungjawab' => [$spt->penanggungjawab], 'Penyelia' => [$spt->penyelia], 'Ketua Tim' => [$spt->ketuaTim], 'Anggota Tim' => $members->all()] as $role => $people)
                                <dt>{{ $role }}</dt>
                                <dd>{{ collect($people)->filter()->pluck('name')->implode(', ') ?: '-' }}</dd>
                            @endforeach
                        </dl>
                    </div>
                </details>

                @if (! $isReview && $engagement && $canOpenAudit)
                    <details class="rvw-sec" open>
                        <summary>Audit Engagement <small>{{ $engagement->engagement_code }}</small></summary>
                        <div class="rvw-sec-body text-xs space-y-1.5">
                            <p>Tahap: <strong>{{ \App\Models\AuditEngagement::stageMeta($engagement->current_stage)['label'] }}</strong> · {{ $engagement->progress }}%</p>
                            <a href="{{ route('audit-programs.index', ['engagement' => $engagement->id]) }}" class="font-bold text-citilinkDarkGreen hover:underline">
                                <i class="fa-solid fa-list-check"></i> Buka Audit Program
                            </a>
                        </div>
                    </details>
                @endif
            </x-slot:right>
        </x-review.workspace>

        <!-- Pesan singkat hasil aksi -->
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
