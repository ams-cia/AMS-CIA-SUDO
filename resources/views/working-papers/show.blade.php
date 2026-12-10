@use('App\Models\WorkingPaper')
<x-app-layout>
    @php
        $currentIndex = $paper->stepIndex();
        $engagement = $paper->engagement;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : '-';
        // Tinjauan ala Google Docs: panel komentar tampil bila ada Judul KKP yang menunggu approval atau sudah ada komentar
        $inReview = $paper->sections->contains(fn ($section) => $section->review_status === 'submitted');
        $approvedCount = $paper->sections->where('review_status', 'approved')->count();
        $reviewClasses = [
            'draft' => 'bg-gray-100 text-gray-600',
            'submitted' => 'bg-amber-100 text-amber-800',
            'returned' => 'bg-red-50 text-red-700',
            'approved' => 'bg-emerald-50 text-emerald-700',
        ];
        $reviewIcons = ['draft' => 'fa-pen', 'submitted' => 'fa-hourglass-half', 'returned' => 'fa-rotate-left', 'approved' => 'fa-circle-check'];
        $showReviewPanel = $inReview || count($review['threads']) > 0;
        $review['canComment'] = $review['canComment'] && $showReviewPanel;

        // Ruang kerja review: satu item per Judul KKP; terbuka pada yang menunggu tindakan
        $tones = ['draft' => 'idle', 'submitted' => 'wait', 'returned' => 'bad', 'approved' => 'done'];
        $items = $paper->sections->map(fn ($section) => [
            'key' => (string) $section->id, 'mark' => (string) $section->position, 'title' => $section->title ?: 'Judul KKP '.$section->position,
            'tone' => $tones[$section->review_status ?? 'draft'] ?? 'idle', 'target' => '[data-section^="s'.$section->id.'."]',
        ])->values();
        $active = (string) ($paper->sections->firstWhere('review_status', 'submitted') ?? $paper->sections->firstWhere('review_status', 'returned') ?? $paper->sections->first())?->id;
        $fields = collect([
            ['label' => 'Periode Pemeriksaan', 'value' => $paper->periode_pemeriksaan, 'target' => '[data-section="paper.periode_pemeriksaan"]'],
            ['label' => 'Sasaran Pemeriksaan', 'value' => $paper->sasaran_pemeriksaan, 'target' => '[data-section="paper.sasaran_pemeriksaan"]'],
            ['label' => 'Tujuan Pemeriksaan', 'value' => $paper->tujuan, 'target' => '[data-section="paper.tujuan"]'],
            ['label' => 'Ruang Lingkup', 'value' => $paper->ruang_lingkup, 'target' => '[data-section="paper.ruang_lingkup"]'],
            ['label' => 'Identifikasi Resiko', 'value' => $paper->identifikasi_risiko, 'target' => '[data-section="paper.identifikasi_risiko"]'],
            ['label' => 'Teknik Pengujian', 'value' => $paper->teknik, 'target' => '[data-section="paper.teknik"]'],
        ]);
        foreach ($paper->sections as $section) {
            $mark = ['item' => (string) $section->id, 'mark' => (string) $section->position, 'tone' => $tones[$section->review_status ?? 'draft'] ?? 'idle'];
            $fields->push(['label' => 'Judul KKP', 'value' => $section->title, 'target' => '[data-section="s'.$section->id.'.title"]'] + $mark);
            foreach (WorkingPaper::ANALYSIS_SECTIONS as $field => $label) {
                $fields->push(['label' => $label, 'value' => $section->{$field}, 'target' => '[data-section="s'.$section->id.'.'.$field.'"]'] + $mark);
            }
        }
        // Judul KKP yang terbuka ditampilkan lebih dahulu, lalu isian KKP
        $fields = $fields->sortBy(fn ($row) => isset($row['item']) ? 0 : 1)->values();
        $tabs = [
            'doc' => ['label' => 'Kertas Kerja (KKP)', 'sub' => $paper->wp_code],
            'info' => ['label' => 'Informasi & Lampiran', 'sub' => $paper->attachments->count().' lampiran'],
        ];
    @endphp

    <style>
        /* Highlight teks yang dikomentari (ala Google Docs, sama seperti review SPT) */
        mark.spt-mark { background: rgba(251, 191, 36, .32); border-bottom: 2px solid rgba(217, 119, 6, .65); color: inherit; cursor: pointer; border-radius: 2px; transition: background-color .15s ease; }
        mark.spt-mark:hover, mark.spt-mark.is-active { background: rgba(251, 191, 36, .72); }
        mark.spt-mark.is-draft { background: rgba(56, 189, 248, .35); border-bottom-color: rgba(2, 132, 199, .8); cursor: default; }
    </style>

    <div class="rvw-host" x-data="sptReview(@js($review))">
        <x-review.workspace :back="route('working-papers.index', ['engagement' => $paper->audit_engagement_id])" :code="$paper->wp_code"
            :title="$paper->title" :items="$items" :active="$active" :tabs="$tabs" item-name="Judul KKP" :follow-page="true" :print="route('working-papers.print', $paper)">
            <x-slot:actions>
                @if ($canEdit)
                    {{-- Penyelia membuka form KKP untuk melihat; tombol berlabel "Lihat" --}}
                    @php $viewOnly = $paper->isViewOnlyFor(auth()->user()); @endphp
                    <a href="{{ route('working-papers.edit', $paper) }}" class="rvw-btn">
                        <i class="fa-solid {{ $viewOnly ? 'fa-eye' : 'fa-pen' }}"></i> {{ $viewOnly ? 'Lihat' : 'Isi / Edit KKP' }}
                    </a>
                @endif
                @if ($inlineKeys)
                    {{-- Edit isi HASIL ANALISIS langsung di halaman review: hanya Ketua Tim, Judul KKP yang belum disetujui --}}
                    <button type="button" data-inline-start class="rvw-btn is-amber"><i class="fa-solid fa-i-cursor"></i> Edit di Review</button>
                @endif
                <a href="{{ route('working-papers.print', $paper) }}" target="_blank" class="rvw-btn is-primary"><i class="fa-solid fa-print"></i> Cetak KKP</a>
                @can('manage-data')
                    <form method="POST" action="{{ route('working-papers.destroy', $paper) }}" data-confirm="{{ "Hapus kertas kerja {$paper->wp_code}?" }}">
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
                @foreach ($paper->sections as $section)
                    @php
                        $state = $section->review_status ?? 'draft';
                        $blocks = collect(WorkingPaper::ANALYSIS_SECTIONS)->map(fn ($label, $field) => [
                            'label' => $label, 'text' => $section->{$field}, 'target' => '[data-section="s'.$section->id.'.'.$field.'"]',
                        ])->values()->all();
                        $alert = match (true) {
                            $state === 'returned' => ['title' => 'Dikembalikan untuk diperbaiki', 'text' => $section->review_note, 'tone' => 'bad'],
                            ! $section->finding => ['title' => 'Belum menjadi temuan DTS', 'text' => 'Kondisi, Kriteria, dan Rekomendasi belum lengkap.', 'tone' => 'wait'],
                            default => null,
                        };
                        $by = match (true) {
                            $state === 'approved' => ($section->reviewer->name ?? $paper->ketuaTim->name ?? 'Ketua Tim').' menyetujui'.($section->reviewed_at ? ' · '.$fmt($section->reviewed_at) : ''),
                            $state === 'returned' => ($section->reviewer->name ?? $paper->ketuaTim->name ?? 'Ketua Tim').' mengembalikan'.($section->reviewed_at ? ' · '.$fmt($section->reviewed_at) : ''),
                            default => null,
                        };
                    @endphp
                    <x-review.item :item="$items[$loop->index]" :active="(string) $section->id === $active" :status="$section->review_status_label"
                        :badge="$section->finding?->nomor_dts" :meta="'Disiapkan oleh '.($section->preparer->name ?? '-')"
                        :alert="$alert" :blocks="$blocks" :verdict="$section->review_status_label" :by="$by" />
                @endforeach
            </x-slot:left>

            <x-slot:tools>
                @if ($review['canComment'])
                    <button type="button" class="rvw-icon" @click="openComposer(true); $dispatch('rvw-open-right')" title="Komentar umum"><i class="fa-regular fa-comment-dots"></i></button>
                @endif
                @if ($inlineKeys)
                    <button type="button" class="rvw-icon" data-inline-start title="Edit di Review"><i class="fa-solid fa-i-cursor"></i></button>
                @endif
            </x-slot:tools>

            <x-slot:doc>
                <div x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)">
                    @include('working-papers.partials.document', ['inlineKeys' => $inlineKeys])
                </div>
            </x-slot:doc>

            <x-slot:fields>
                <x-review.fields :rows="$fields" :active="$active" />
            </x-slot:fields>

            <x-slot:panes>
                <div class="rvw-pane" data-rvw-pane="info" hidden>
                    @include('working-papers.partials.meta', ['metaClass' => 'grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4 items-start'])
                </div>
            </x-slot:panes>

            <x-slot:right>
                <div class="rvw-result">
                    <h3 class="rvw-result-code">{{ $paper->wp_code }}</h3>
                    <p class="rvw-result-title">{{ $engagement->engagement_code ?? '-' }} — {{ $engagement->title ?? '-' }} · Area: {{ $paper->area }}</p>

                    <div data-kkp-approvals>
                        @foreach ($paper->sections as $section)
                            @php
                                $state = $section->review_status ?? 'draft';
                                $finding = $section->finding;
                                $canReopen = ! $finding || $finding->dts_stage === 'Draft DTS';
                            @endphp
                            <div data-rvw-item="{{ $section->id }}" data-section-review="{{ $section->position }}" data-state="{{ $state }}" @if ((string) $section->id !== $active) hidden @endif>
                                <p class="rvw-result-title is-{{ $tones[$state] ?? 'idle' }}"><span class="rvw-mark"><b>{{ $section->position }}</b></span> <strong>{{ $section->title }}</strong></p>
                                <div class="rvw-status is-{{ $tones[$state] ?? 'idle' }}">
                                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[11px] font-bold {{ $reviewClasses[$state] ?? $reviewClasses['draft'] }}">
                                        <i class="fa-solid {{ $reviewIcons[$state] ?? 'fa-pen' }}"></i> {{ $section->review_status_label }}
                                        @if ($state === 'approved' && $section->reviewed_at) · {{ $section->reviewed_at->locale('id')->translatedFormat('d M Y') }} @endif
                                    </span>
                                    @if ($finding)
                                        <a href="{{ route('findings.show', $finding) }}" class="text-[11px] font-mono font-bold text-citilinkDarkGreen hover:underline" title="{{ $finding->dts_stage }}">{{ $finding->nomor_dts }}</a>
                                    @endif
                                </div>
                                @if ($section->review_note && in_array($state, ['returned', 'approved'], true))
                                    <p class="rvw-note"><i class="fa-regular fa-note-sticky"></i> Catatan Ketua Tim: {{ $section->review_note }}</p>
                                @endif

                                <div class="rvw-form">
                                    <div class="rvw-form-buttons">
                                        @if ($section->canSubmit(auth()->user()) && ! $canReview)
                                            <form method="POST" action="{{ route('working-papers.sections.review', [$paper, $section]) }}">
                                                @csrf @method('PATCH')
                                                <button name="action" value="submit" class="px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                                                    <i class="fa-solid fa-paper-plane"></i> Ajukan
                                                </button>
                                            </form>
                                        @endif
                                        @if ($canReview && $state !== 'approved')
                                            <form method="POST" action="{{ route('working-papers.sections.review', [$paper, $section]) }}">
                                                @csrf @method('PATCH')
                                                <button name="action" value="approve" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                                                    <i class="fa-solid fa-check"></i> Setujui
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                    @if ($canReview && ($state === 'submitted' || ($state === 'approved' && $canReopen)))
                                        <form method="POST" action="{{ route('working-papers.sections.review', [$paper, $section]) }}" class="space-y-1.5">
                                            @csrf @method('PATCH')
                                            <input type="text" name="review_note" @required($state === 'approved') maxlength="2000" placeholder="{{ $state === 'approved' ? 'Alasan dibuka kembali' : 'Catatan perbaikan (atau lewat komentar)' }}">
                                            <button name="action" value="return" class="px-3 py-1.5 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-1.5 whitespace-nowrap">
                                                <i class="fa-solid fa-rotate-left"></i> {{ $state === 'approved' ? 'Buka kembali' : 'Kembalikan' }}
                                            </button>
                                        </form>
                                    @endif
                                    @if ($state === 'submitted' && ! $canReview)
                                        <span class="rvw-empty"><i class="fa-regular fa-hourglass-half"></i> Menunggu Ketua Tim</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                @if ($showReviewPanel)
                    <details class="rvw-sec" open>
                        <summary>Komentar <small><span x-text="openThreads.length">0</span> terbuka · <span x-text="resolvedThreads.length">0</span> selesai</small></summary>
                        @if ($paper->status !== 'Reviewed')
                            <!-- Petunjuk mode tinjauan -->
                            <div class="rvw-sec-body">
                                <p class="rvw-note" style="margin-top: 0; white-space: normal;"><strong>Mode Tinjauan KKP</strong> — reviewer: Ketua Tim <strong>{{ $paper->ketuaTim->name ?? '-' }}</strong>.
                                    @if ($review['canComment'])
                                        Blok teks pada dokumen KKP lalu klik <strong>Tambah komentar</strong> untuk menandai bagian yang perlu direvisi.
                                    @endif
                                    Penyusun memperbaiki lewat <strong>Isi / Edit KKP</strong>, lalu membalas komentar; Ketua Tim menandai komentar <strong>selesai</strong>.</p>
                            </div>
                        @endif
                        <div class="rvw-comments">@include('spt.partials.review-panel')</div>
                    </details>
                @endif

                <details class="rvw-sec" open>
                    <summary>Alur KKP <small>{{ $approvedCount }}/{{ $paper->sections->count() }} disetujui</small></summary>
                    <div class="rvw-sec-body">
                        {{-- Alur per Judul KKP: mengikuti Judul KKP yang sedang dibuka / dibaca (data-rvw-item ditukar oleh review-workspace.js) --}}
                        @forelse ($paper->sections as $section)
                            @php
                                $sectionStep = $section->stepIndex();
                                $sectionState = $section->review_status ?? 'draft';
                                $lastStep = count(WorkingPaper::STEPS) - 1;
                            @endphp
                            <div data-rvw-item="{{ $section->id }}" data-kkp-flow="{{ $section->position }}" @if ((string) $section->id !== $active) hidden @endif>
                                <p class="rvw-result-title is-{{ $tones[$sectionState] ?? 'idle' }}" style="margin: 0 0 .7rem;"><span class="rvw-mark"><b>{{ $section->position }}</b></span> <strong>{{ $section->title ?: 'Judul KKP '.$section->position }}</strong></p>
                                <ol class="rvw-steps" data-kkp-stepper>
                                    @foreach (WorkingPaper::STEPS as $step => $hint)
                                        @php
                                            $stepState = $loop->index < $sectionStep ? 'done' : ($loop->index === $sectionStep ? 'current' : 'todo');
                                            $hint = match (true) {
                                                $loop->index === $lastStep && $sectionState === 'approved' => 'Disetujui Ketua Tim'.($section->reviewed_at ? ' · '.$section->reviewed_at->locale('id')->translatedFormat('d M Y') : ''),
                                                $loop->index === 0 && $sectionState === 'returned' => 'Dikembalikan Ketua Tim untuk diperbaiki',
                                                default => $hint,
                                            };
                                        @endphp
                                        <li data-step="{{ $stepState }}">
                                            <span class="rvw-step-dot">@if ($stepState === 'done')<i class="fa-solid fa-check"></i>@endif</span>
                                            <span><b>{{ $step }}</b><small>{{ $hint }}</small></span>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @empty
                            <ol class="rvw-steps" data-kkp-stepper>
                                @foreach (WorkingPaper::STEPS as $step => $hint)
                                    @php $stepState = $loop->index < $currentIndex ? 'done' : ($loop->index === $currentIndex ? 'current' : 'todo'); @endphp
                                    <li data-step="{{ $stepState }}">
                                        <span class="rvw-step-dot">@if ($stepState === 'done')<i class="fa-solid fa-check"></i>@endif</span>
                                        <span><b>{{ $step }}</b><small>{{ $hint }}</small></span>
                                    </li>
                                @endforeach
                            </ol>
                        @endforelse
                        <p class="rvw-empty" style="margin-top: .8rem;">Persetujuan per Judul KKP (temuan) oleh Ketua Tim <strong>{{ $paper->ketuaTim->name ?? '-' }}</strong>.
                            Temuan DTS baru dapat dilanjutkan ke laporan setelah Judul KKP-nya disetujui.</p>
                    </div>
                </details>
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

    @if ($inlineKeys)
        @include('partials.inline-edit-bar', [
            'url' => route('working-papers.inline', $paper), 'doc' => '[data-kkp-document]', 'paginatedClass' => 'kkp-paginated',
            'hint' => 'Ketua Tim dapat mengedit HASIL ANALISIS Judul KKP yang belum disetujui; perubahan dicatat di panel tinjauan dan diberitahukan ke penyusunnya.',
        ])
    @endif

    @include('working-papers.partials.file-viewer')
    @include('spt.partials.review-script')
</x-app-layout>
