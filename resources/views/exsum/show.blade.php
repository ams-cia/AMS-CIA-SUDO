@use('App\Models\Exsum')
<x-app-layout>
    @php
        $fmt = fn ($date) => $date?->locale('id')->translatedFormat('d F Y H:i');
        $spt = $exsum->spt;
        $meta = $exsum->statusMeta();
        $counts = $exsum->ratingCounts();
        $lessons = $exsum->lessonLines();

        // Ruang kerja review: satu bagian per poin temuan, lalu Lesson Learned (tidak dicetak)
        $parts = $exsum->items->values()->map(fn ($item, $i) => [
            'key' => 'poin-'.$item->id, 'mark' => (string) ($i + 1),
            'title' => $item->finding?->title ?: 'Poin '.($i + 1),
            'target' => '[data-exsum-item="'.$item->id.'"]',
            'badge' => $item->rating ?: 'Belum dirating',
            'meta' => trim(($item->finding?->nomor_dts ? $item->finding->nomor_dts.' · ' : '').'UIC: '.($item->uic ?: '-')),
            'tone' => in_array($item->rating, Exsum::RATINGS, true) ? 'done' : 'wait',
            'blocks' => [
                ['label' => 'Poin Hasil Pemeriksaan', 'text' => $item->poin, 'target' => '[data-exsum-item="'.$item->id.'"]'],
                ['label' => 'Rekomendasi', 'text' => $item->rekomendasi ? ($item->uic ?: 'Divisi terkait').' agar '.Exsum::withoutAgar($item->rekomendasi) : '', 'target' => '[data-exsum-recommendations]'],
            ],
        ]);
        $parts->push([
            'key' => 'lesson', 'mark' => 'L', 'title' => 'Lesson Learned Penugasan', 'target' => '[data-exsum-page="letter"]',
            'badge' => 'Tidak dicetak', 'meta' => 'Bahan laporan Internal Audit Danantara',
            'tone' => $lessons ? 'done' : 'wait',
            'blocks' => [['label' => 'Lesson Learned', 'text' => $exsum->lesson_learned, 'target' => '']],
        ]);
        $active = $parts->first()['key'];
        $fields = collect([
            ['label' => 'Nomor', 'value' => $exsum->nomor, 'target' => '[data-exsum-field="nomor"]'],
            ['label' => 'Tanggal', 'value' => $exsum->tanggal?->locale('id')->translatedFormat('d F Y'), 'target' => '[data-exsum-meta] tr:nth-child(5)'],
            ['label' => 'Kepada', 'value' => $exsum->kepada, 'target' => '[data-exsum-meta] tr:nth-child(1)'],
            ['label' => 'Tembusan', 'value' => $exsum->tembusan, 'target' => '[data-exsum-meta] tr:nth-child(2)'],
            ['label' => 'Dari', 'value' => $exsum->dari, 'target' => '[data-exsum-meta] tr:nth-child(3)'],
            ['label' => 'Perihal', 'value' => $exsum->perihal, 'target' => '[data-exsum-meta] tr:nth-child(4)'],
            ['label' => 'Laporan Audit', 'value' => $exsum->lhp?->nomor_lhp, 'target' => ''],
            ['label' => 'Surat Tugas', 'value' => $spt?->nomor_surat, 'target' => '[data-exsum-field="pembuka"]'],
        ]);
        $isImage = in_array(strtolower(pathinfo((string) $exsum->signed_file_path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true);
        $tabs = ['doc' => ['label' => 'Executive Summary', 'sub' => $exsum->nomor]]
            + ($exsum->isCompleted() ? ['signed' => ['label' => 'EXSUM Bertanda Tangan', 'sub' => 'Completed']] : []);
    @endphp

    <div class="rvw-host">
        <x-review.workspace :back="route('lhps.index')" :code="$exsum->nomor" :title="$exsum->perihal" :items="$parts" :active="$active" :tabs="$tabs"
            item-name="Poin" right-title="Status EXSUM" :print="route('exsums.print', $exsum)">
            <x-slot:actions>
                @if ($canEdit)
                    <a href="{{ route('exsums.edit', $exsum) }}" class="rvw-btn"><i class="fa-solid fa-pen"></i> Edit</a>
                @endif
                <a href="{{ route('exsums.print', $exsum) }}" target="_blank" class="rvw-btn is-primary"><i class="fa-solid fa-print"></i> Cetak / Save EXSUM PDF</a>
            </x-slot:actions>

            <x-slot:alerts>
                @include('components.review.flash')
            </x-slot:alerts>

            <x-slot:left>
                @foreach ($parts as $part)
                    <x-review.item :item="$part" :active="$part['key'] === $active" :status="$part['tone'] === 'done' ? 'Lengkap' : 'Belum lengkap'"
                        :badge="$part['badge']" :meta="$part['meta']" :blocks="$part['blocks']" :verdict="'Status EXSUM: '.$meta['label']" />
                @endforeach
            </x-slot:left>

            <x-slot:doc>
                @include('exsum.document')
            </x-slot:doc>

            <x-slot:fields>
                <x-review.fields :rows="$fields" :active="$active" />
            </x-slot:fields>

            <x-slot:panes>
                @if ($exsum->isCompleted())
                    <div class="rvw-pane is-frame" data-rvw-pane="signed" hidden>
                        @if ($isImage)
                            <img data-src="{{ route('exsums.signed', $exsum) }}" alt="EXSUM bertanda tangan">
                        @else
                            <iframe data-src="{{ route('exsums.signed', $exsum) }}" title="EXSUM bertanda tangan"></iframe>
                        @endif
                    </div>
                @endif
            </x-slot:panes>

            <x-slot:right>
                <div class="rvw-result" data-exsum-status>
                    <h3 class="rvw-result-code">{{ $exsum->nomor }}</h3>
                    <p class="rvw-result-title">{{ $exsum->perihal }}</p>
                    <p class="mt-3">
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border text-[11px] font-bold {{ $meta['class'] }}"><i class="fa-solid {{ $meta['icon'] }}"></i> {{ $meta['label'] }}</span>
                    </p>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach (Exsum::RATINGS as $rating)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[11px] font-bold {{ Exsum::RATING_STYLES[$rating]['class'] }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ Exsum::RATING_STYLES[$rating]['dot'] }}"></span>{{ $counts[$rating] }} {{ $rating }}
                            </span>
                        @endforeach
                    </div>
                    <p class="rvw-empty" style="margin-top: .8rem;">
                        Disusun {{ $exsum->creator->name ?? 'Penanggungjawab' }}.
                        @if ($exsum->isFinal())
                            Difinalkan {{ $exsum->finalizer->name ?? 'Penanggungjawab' }} · {{ $fmt($exsum->finalized_at) }}.
                        @endif
                    </p>

                    @if ($canFinalize)
                        <div class="mt-3 space-y-2" data-exsum-finalize>
                            @if ($problems)
                                <div class="rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-[11px] text-amber-800">
                                    <p class="font-bold"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Belum dapat difinalkan</p>
                                    <ul class="list-disc pl-4 mt-1 space-y-0.5">
                                        @foreach ($problems as $problem)
                                            <li>{{ $problem }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            <form method="POST" action="{{ route('exsums.finalize', $exsum) }}"
                                data-confirm="Finalkan EXSUM {{ $exsum->nomor }}? Setelah Final, isi EXSUM tidak dapat diubah lagi." data-confirm-title="Finalkan EXSUM" data-confirm-ok="Finalkan" data-confirm-tone="primary">
                                @csrf
                                @method('PATCH')
                                <button type="submit" @disabled($problems) class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-black rounded-lg shadow-sm transition">
                                    <i class="fa-solid fa-circle-check"></i> Finalkan EXSUM
                                </button>
                            </form>
                        </div>
                    @endif
                </div>

                {{-- EXSUM bertanda tangan basah: setelah Final → Completed --}}
                @if ($exsum->isFinal())
                    <details class="rvw-sec" open data-exsum-signed>
                        <summary>EXSUM Bertanda Tangan <small>{{ $exsum->isCompleted() ? 'Completed' : 'Menunggu' }}</small></summary>
                        <div class="rvw-sec-body text-xs space-y-2">
                            @if ($exsum->isCompleted())
                                <p class="text-green-700 font-bold"><i class="fa-solid fa-flag-checkered mr-1"></i>
                                    Completed — diunggah oleh {{ $exsum->signedUploader->name ?? 'Penanggungjawab' }} pada {{ $fmt($exsum->signed_uploaded_at) }}.
                                    <a href="{{ route('exsums.signed', $exsum) }}" target="_blank" class="ml-1 text-citilinkDarkGreen underline"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                                </p>
                            @else
                                <p class="text-amber-700 font-bold"><i class="fa-solid fa-hourglass-half mr-1"></i>
                                    Menunggu Penanggungjawab {{ $spt?->penanggungjawab?->name ?? '-' }} mengunggah EXSUM yang sudah ditandatangani basah.
                                </p>
                            @endif
                            @if ($canUploadSigned)
                                <form method="POST" action="{{ route('exsums.signed.store', $exsum) }}" enctype="multipart/form-data">
                                    @csrf
                                    <label class="inline-flex items-center gap-1.5 px-3 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer transition">
                                        <i class="fa-solid fa-upload"></i> {{ $exsum->isCompleted() ? 'Ganti EXSUM Bertanda Tangan' : 'Upload EXSUM yang sudah Tertanda Tangani' }}
                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
                                    </label>
                                    <span class="block mt-1 text-[10px] text-gray-400">PDF / PNG / JPG, maks. 10 MB</span>
                                </form>
                            @endif
                        </div>
                    </details>
                @endif

                <details class="rvw-sec" open data-exsum-lesson>
                    <summary>Lesson Learned <small>tidak dicetak</small></summary>
                    <div class="rvw-sec-body text-xs">
                        @if ($lessons)
                            <ol class="list-decimal pl-4 space-y-1 text-gray-700">
                                @foreach ($lessons as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ol>
                            <p class="mt-2 text-[10px] text-gray-400">Direkap di menu Reports → "EXSUM — Rating Temuan &amp; Lesson Learned" untuk laporan Internal Audit Danantara.</p>
                        @else
                            <p class="text-gray-400 italic">Belum diisi. Wajib diisi sebelum EXSUM difinalkan.</p>
                        @endif
                    </div>
                </details>

                <details class="rvw-sec" open>
                    <summary>Laporan Rujukan</summary>
                    <div class="rvw-sec-body text-xs space-y-1">
                        <p class="font-mono font-bold text-citilinkDarkGreen">{{ $exsum->lhp?->nomor_lhp }}</p>
                        <p class="text-gray-600">{{ $exsum->lhp?->judul_lhp }}</p>
                        @if ($exsum->lhp)
                            <a href="{{ route('lhps.show', $exsum->lhp) }}" class="inline-flex items-center gap-1 text-citilinkDarkGreen font-bold hover:underline"><i class="fa-solid fa-file-contract"></i> Buka Laporan Audit</a>
                        @endif
                    </div>
                </details>
            </x-slot:right>
        </x-review.workspace>
    </div>
</x-app-layout>
