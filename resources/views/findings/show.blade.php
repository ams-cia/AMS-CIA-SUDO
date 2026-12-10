@use('App\Models\Finding')
<x-app-layout>
    @php
        $engagement = $finding->engagement;
        $stages = Finding::STEP_STAGES;
        $currentIndex = $finding->stageIndex();
        $stageInfo = Finding::STAGES[$finding->dts_stage];
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : null;
        $levelClasses = ['Extreme' => 'bg-red-100 text-red-700', 'High' => 'bg-orange-50 text-orange-700', 'Medium' => 'bg-amber-100 text-amber-800', 'Low' => 'bg-green-50 text-green-700'];
        $holderNames = [
            'Anggota Tim' => $finding->assignedTo?->name ?? $finding->createdBy?->name,
            'Ketua Tim' => $holders['Ketua Tim']?->name,
            'Penyelia' => $holders['Penyelia']?->name,
            'Penanggungjawab' => $holders['Penanggungjawab']?->name,
        ];
        $has = fn ($role) => in_array($role, $roles, true);
        $dtsScope = $dtsScope ?? false;
        if ($dtsScope) {
            // Mode DTS: Anggota Tim = seluruh Anggota Tim SPT
            $holderNames['Anggota Tim'] = $engagement?->spt?->anggotaTim->pluck('name')->implode(', ') ?: $holderNames['Anggota Tim'];
        }
        // Status per peran = progres seluruh temuan dalam DTS ini:
        // Anggota Tim = Judul KKP yang sudah diajukan; Ketua Tim = sudah ditinjau (review = review awal sekaligus validasi);
        // Penyelia = DTS disetujui Penyelia (DTS final); Penanggungjawab hanya melihat
        $sectionStatus = fn ($item) => $item->section?->review_status ?? 'approved';
        $progress = [
            'Anggota Tim' => [$documentFindings->filter(fn ($item) => in_array($sectionStatus($item), ['submitted', 'approved'], true))->count(), 'Temuan sudah diajukan', 'Belum ada temuan diajukan'],
            'Ketua Tim' => [$documentFindings->whereNotNull('ketua_validated_at')->count(), 'Temuan telah Disetujui', 'Belum ada temuan disetujui'],
            'Penyelia' => [$documentFindings->whereNotNull('penyelia_approved_at')->count(), 'Temuan telah Disetujui', 'Belum ada temuan disetujui'],
            'Penanggungjawab' => [0, '', 'Hanya melihat DTS'],
        ];
        // Temuan yang ditolak per peran (Ketua Tim: diteruskan ke Penyelia; Penyelia: keputusan akhir)
        $rejected = [
            'Ketua Tim' => $documentFindings->filter(fn ($item) => $item->ketua_rejected_at !== null)->count(),
            'Penyelia' => $documentFindings->filter(fn ($item) => $item->isRejected())->count(),
        ];
        $totalFindings = $documentFindings->count();
        $documentNumber = $engagement ? Finding::documentNumber($engagement) : $finding->nomor_dts;
        // Judul KKP sumber temuan & status approval Ketua Tim
        $section = $finding->section;
        $kkpApproved = $finding->isKkpApproved();
        $btn = 'px-4 py-2 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2';

        // Ruang kerja review: satu item per temuan. "View" (satu temuan): item lain membuka halaman temuannya
        $tone = function ($item) {
            [, $done, $bad] = $item->approvalStatus() + [2 => false];

            return match (true) { $done => 'done', $bad => 'bad', ! $item->isKkpApproved() => 'idle', default => 'wait' };
        };
        $items = $documentFindings->values()->map(fn ($item, $index) => [
            'key' => (string) $item->id, 'mark' => (string) ($index + 1), 'title' => $item->title, 'tone' => $tone($item),
            'target' => '[data-dts-finding="'.($index + 1).'"]',
        ] + ($dtsScope || $item->is($finding) ? [] : ['url' => route('findings.show', $item)]));
        $active = (string) ($dtsScope ? $documentFindings->first()?->id : $finding->id);
        // Panel & data hanya untuk temuan yang dibuka (View) / seluruh temuan (Lihat DTS)
        $shown = $dtsScope ? $documentFindings->values() : $documentFindings->filter(fn ($item) => $item->is($finding))->values();
        $narrative = [
            'kondisi' => 'Kondisi', 'kriteria' => 'Kriteria', 'sebab' => 'Sebab', 'akibat' => 'Akibat', 'rekomendasi' => 'Rekomendasi',
            'tanggapan_auditee' => 'Tanggapan Auditee', 'rencana_tindak_lanjut' => 'Rencana Tindak Lanjut',
            'kesimpulan_temuan' => 'Kesimpulan — Temuan', 'kesimpulan_rekomendasi' => 'Kesimpulan — Rekomendasi',
        ];
        $fields = collect();
        foreach ($shown as $item) {
            $row = $items->firstWhere('key', (string) $item->id);
            $add = fn ($label, $value, $field) => $fields->push(['label' => $label, 'value' => $value, 'target' => $row['target'].' [data-dts-field="'.$field.'"]',
                'item' => $row['key'], 'mark' => $row['mark'], 'tone' => $row['tone']]);
            $add('Judul Temuan', $item->title, 'title');
            $add('Klasifikasi Temuan', $item->classification, 'classification');
            $add('Risk Rating', $item->risk_level, 'risk');
            $add('Potensi Exposure', $item->exposure_label, 'exposure');
            $add('Unit / PIC', $item->pic, 'pic');
            foreach ($narrative as $field => $label) {
                $add($label, $item->{$field}, $field);
            }
        }
        $tabs = ['doc' => ['label' => 'Daftar Temuan Sementara', 'sub' => $documentNumber]]
            + ($dtsScope
                ? ['status' => ['label' => 'Status Semua Temuan', 'sub' => $totalFindings.' temuan']]
                : ['info' => ['label' => 'Data & Lampiran', 'sub' => $finding->nomor_dts]]);
        $printUrl = $dtsScope ? route('findings.print', [$finding, 'scope' => 'dts']) : route('findings.print', $finding);
    @endphp

    <div class="rvw-host">
    <x-review.workspace :back="route('findings.index')" :code="$dtsScope ? $documentNumber : $finding->nomor_dts"
        :title="$dtsScope ? ($engagement?->audit_program_title ?? $finding->title) : $finding->title" :items="$items" :active="$active" :tabs="$tabs" item-name="Temuan" :print="$printUrl">
        <x-slot:actions>
            @if ($canEdit)
                <a href="{{ route('findings.edit', $finding) }}" class="rvw-btn"><i class="fa-solid fa-pen"></i> Edit DTS</a>
            @endif
            @if (! $dtsScope)
                <a href="{{ route('findings.show', [$finding, 'scope' => 'dts']) }}" class="rvw-btn"><i class="fa-solid fa-layer-group"></i> Lihat seluruh DTS</a>
            @endif
            {{-- Lihat DTS: cetak temuan yang sudah disetujui Penyelia; View: cetak temuan ini saja --}}
            <a href="{{ $printUrl }}" target="_blank" data-print-link class="rvw-btn is-primary"
                title="{{ $dtsScope ? 'Mencetak temuan yang sudah disetujui Penyelia' : 'Mencetak temuan '.$finding->nomor_dts.' saja' }}">
                <i class="fa-solid fa-print"></i> {{ $dtsScope ? 'Cetak DTS' : 'Cetak Temuan' }}
            </a>
            @can('manage-data')
                @unless ($dtsScope)
                    <form method="POST" action="{{ route('findings.destroy', $finding) }}" data-confirm="Hapus temuan ini beserta rekomendasinya?">
                        @csrf @method('DELETE')
                        <button class="rvw-btn is-danger"><i class="fa-regular fa-trash-can"></i> Hapus</button>
                    </form>
                @endunless
            @endcan
        </x-slot:actions>

        <x-slot:alerts>
            @include('components.review.flash')
        </x-slot:alerts>

        <x-slot:left>
            @foreach ($shown as $item)
                @php
                    $row = $items->firstWhere('key', (string) $item->id);
                    [$statusLabel] = $item->approvalStatus();
                    $blocks = collect($narrative)->map(fn ($label, $field) => ['label' => $label, 'text' => $item->{$field}, 'target' => $row['target'].' [data-dts-field="'.$field.'"]'])->values()->all();
                    $lastNote = collect($item->dts_history ?? [])->last(fn ($entry) => filled($entry['note'] ?? null));
                    $alert = match (true) {
                        ! $item->isKkpApproved() => ['title' => 'Draft DTS — menunggu approval KKP', 'text' => 'Status KKP: '.($item->section?->review_status_label ?? '-'), 'tone' => 'wait'],
                        $item->isRejected() || $item->isKetuaRejected() => ['title' => $statusLabel, 'text' => $lastNote['note'] ?? null, 'tone' => 'bad'],
                        default => null,
                    };
                    $by = match (true) {
                        (bool) $item->penyelia_approved_at => ($item->penyeliaApprover->name ?? 'Penyelia').' (Penyelia) menyetujui · '.$fmt($item->penyelia_approved_at),
                        $item->isRejected() => ($item->penyeliaRejecter->name ?? 'Penyelia').' (Penyelia) menolak · '.$fmt($item->penyelia_rejected_at),
                        $item->isKetuaRejected() => ($item->ketuaRejecter->name ?? 'Ketua Tim').' (Ketua Tim) menolak · '.$fmt($item->ketua_rejected_at),
                        (bool) $item->ketua_validated_at => ($item->ketuaValidator->name ?? 'Ketua Tim').' (Ketua Tim) menyetujui · '.$fmt($item->ketua_validated_at),
                        default => null,
                    };
                @endphp
                <x-review.item :item="$row" :active="$row['key'] === $active" :status="$statusLabel" :badge="$item->risk_level.' Risk'"
                    :meta="$item->nomor_dts.' · '.($item->classification ?: 'Klasifikasi belum diisi').' · PIC: '.($item->pic ?: '-')"
                    :alert="$alert" :blocks="$blocks" :verdict="'Tahap: '.$item->dts_stage" :by="$by">
                    @if ($dtsScope)
                        <a href="{{ route('findings.show', $item) }}" class="rvw-btn" style="margin-top: .9rem;"><i class="fa-solid fa-up-right-from-square"></i> Buka temuan ini saja</a>
                    @endif
                </x-review.item>
            @endforeach
        </x-slot:left>

        <x-slot:doc>
            @include('findings.partials.dts-document', ['engagement' => $engagement, 'actions' => true])
        </x-slot:doc>

        <x-slot:fields>
            <x-review.fields :rows="$fields" :active="$active" />
        </x-slot:fields>

        <x-slot:panes>
            @if ($dtsScope)
                <div class="rvw-pane" data-rvw-pane="status" hidden>
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">@include('findings.partials.dts-scope-table')</div>
                </div>
            @else
                <div class="rvw-pane" data-rvw-pane="info" hidden>
                    @include('findings.partials.dts-info')
                </div>
            @endif
        </x-slot:panes>

        <x-slot:right>
            <div class="rvw-result">
                <h3 class="rvw-result-code">{{ $dtsScope ? $documentNumber : $finding->nomor_dts }}</h3>
                <p class="rvw-result-title">{{ $dtsScope
                    ? ($engagement->engagement_code ?? '-').' — '.($engagement->title ?? '-').' · '.$totalFindings.' temuan'
                    : $finding->title }}</p>

                @unless ($kkpApproved || $dtsScope)
                    <div class="rvw-alert is-wait" data-draft-dts-banner>
                        <i class="fa-solid fa-file-pen"></i>
                        <div>
                            <strong>DRAFT DTS — KKP atas temuan ini belum disetujui Ketua Tim</strong>
                            <span>Status KKP: {{ $section?->review_status_label }}. Temuan belum dapat dilanjutkan ke DTS maupun laporan sampai Judul KKP-nya disetujui Ketua Tim. Judul dan uraian temuan mengikuti isi KKP; kolom DTS lainnya dapat dilengkapi melalui Edit DTS.</span>
                            @if ($section?->review_status === 'returned' && $section->review_note)
                                <span class="text-red-700"><i class="fa-solid fa-rotate-left"></i> Catatan Ketua Tim: {{ $section->review_note }}</span>
                            @endif
                            @if ($section?->paper)
                                <a href="{{ route('working-papers.show', $section->paper) }}" class="rvw-btn" style="margin-top: .5rem;"><i class="fa-regular fa-folder-open"></i> Buka KKP {{ $section->paper->wp_code }}</a>
                            @endif
                        </div>
                    </div>
                @endunless

                @if ($dtsScope)
                    @include('findings.partials.dts-scope-panel')
                @else
                    <div class="rvw-status is-{{ $tone($finding) }}">
                        <span class="rvw-status-label">{{ $finding->approvalStatus()[0] }}</span>
                        <span class="px-1.5 py-0.5 rounded text-[11px] font-bold {{ $levelClasses[$finding->risk_level] }}">{{ $finding->risk_level }}</span>
                    </div>
                    <p class="rvw-item-meta">{{ $stageInfo['description'] }}</p>
            <!-- Aksi sesuai peran -->
            @if ($finding->isRejected())
                <div class="mt-4 space-y-3 rvw-form" data-dts-rejected>
                    <p class="text-xs text-red-700 font-semibold"><i class="fa-solid fa-circle-xmark"></i> Temuan ditolak oleh {{ $finding->penyeliaRejecter->name ?? 'Penyelia' }} pada {{ $fmt($finding->penyelia_rejected_at) }}.
                        Temuan ini tidak dituangkan ke Laporan maupun Matriks Tindak Lanjut.</p>
                    @if (array_intersect($roles, ['Ketua Tim', 'Penyelia']))
                        <form method="POST" action="{{ route('findings.workflow', $finding) }}" class="space-y-2 rvw-form">
                            @csrf @method('PATCH')
                            <label for="note" class="block text-xs font-semibold text-gray-700">Catatan (wajib) — alasan dibuka kembali</label>
                            <textarea id="note" name="note" rows="2" maxlength="3000" class="w-full">{{ old('note') }}</textarea>
                            <button name="action" value="return" class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-2"><i class="fa-solid fa-rotate-left"></i> Kembalikan ke Draft DTS</button>
                            @error('note') <p class="text-xs text-red-700">{{ $message }}</p> @enderror
                        </form>
                    @endif
                </div>
            @elseif ($finding->dts_stage !== 'Persetujuan' && array_intersect($roles, ['Anggota Tim', 'Ketua Tim', 'Penyelia']))
                <form method="POST" action="{{ route('findings.workflow', $finding) }}" class="mt-4 space-y-3 rvw-form">
                    @csrf @method('PATCH')
                    <label for="note" class="block text-xs font-semibold text-gray-700">Catatan Review / Arahan</label>
                    <textarea id="note" name="note" rows="2" maxlength="3000" class="w-full"
                        placeholder="Opsional saat menyetujui; wajib diisi saat menolak temuan, mengembalikan DTS, atau memberi arahan.">{{ old('note') }}</textarea>
                    @if ($finding->isKetuaRejected())
                        <p class="text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2" data-ketua-rejected>
                            <i class="fa-solid fa-circle-xmark mr-1"></i> Ditolak oleh Ketua Tim {{ $finding->ketuaRejecter->name ?? '' }} pada {{ $fmt($finding->ketua_rejected_at) }}
                            — menunggu Penyelia meninjau: <strong>Tolak</strong> (temuan tidak masuk Laporan) atau tetap <strong>Setujui</strong>.
                        </p>
                    @endif
                    <div class="rvw-form-buttons">
                        @if ($finding->dts_stage === 'Draft DTS' && $has('Ketua Tim'))
                            <button name="action" value="to_dts" class="{{ $btn }} bg-sky-600 hover:bg-sky-700 disabled:opacity-50 disabled:cursor-not-allowed" @disabled(! $kkpApproved)
                                title="{{ $kkpApproved ? '' : 'KKP atas temuan ini belum disetujui Ketua Tim.' }}"><i class="fa-solid fa-thumbs-up"></i> Setujui Temuan</button>
                            {{-- Tolak: wajib alasan; diteruskan ke Penyelia untuk ditinjau --}}
                            <button name="action" value="reject_ketua" class="{{ $btn }} bg-red-600 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed" @disabled(! $kkpApproved)
                                data-confirm-tone="danger" data-confirm-ok="Tolak Temuan" data-confirm="Tolak temuan ini? Temuan diteruskan ke Penyelia untuk ditinjau. Pastikan alasan penolakan sudah diisi pada Catatan Review."
                                title="{{ $kkpApproved ? 'Wajib mengisi alasan pada Catatan Review' : 'KKP atas temuan ini belum disetujui Ketua Tim.' }}"><i class="fa-solid fa-thumbs-down"></i> Tolak Temuan</button>
                        @endif
                        @if ($finding->dts_stage === 'DTS' && $has('Penyelia') && ! $finding->penyelia_approved_at)
                            {{-- Penyelia: review lanjutan sekaligus setujui (persetujuan akhir DTS) --}}
                            <button name="action" value="approve_penyelia" class="{{ $btn }} bg-emerald-600 hover:bg-emerald-700"><i class="fa-solid fa-thumbs-up"></i> Setujui (Penyelia)</button>
                            <button name="action" value="reject_penyelia" class="{{ $btn }} bg-red-600 hover:bg-red-700"
                                data-confirm-tone="danger" data-confirm-ok="Tolak Temuan" data-confirm="Tolak temuan ini sebagai Penyelia? Temuan tidak akan dituangkan ke Laporan & Matriks Tindak Lanjut. Pastikan alasan penolakan sudah diisi."
                                title="Wajib mengisi alasan pada Catatan Review"><i class="fa-solid fa-thumbs-down"></i> Tolak (Penyelia)</button>
                        @endif
                        @if ($finding->dts_stage === 'DTS' && array_intersect($roles, ['Ketua Tim', 'Penyelia']))
                            <button name="action" value="return" class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-2"><i class="fa-solid fa-rotate-left"></i> Kembalikan ke Draft DTS</button>
                        @endif
                        <button name="action" value="note" class="px-4 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-2"><i class="fa-regular fa-comment"></i> Simpan Catatan</button>
                    </div>
                    @error('action')
                        <p class="text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2"><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $message }}</p>
                    @enderror
                </form>
            @elseif ($finding->dts_stage === 'Persetujuan')
                <p class="mt-4 text-xs text-green-700 font-semibold"><i class="fa-solid fa-circle-check"></i> DTS disetujui oleh {{ $finding->finalApprover->name ?? '-' }} pada {{ $fmt($finding->final_approved_at) }}. Rekomendasi masuk pemantauan di menu Recommendations.</p>
            @endif
                @endif
            </div>

            @unless ($dtsScope)
                <details class="rvw-sec" open>
                    <summary>Tahapan DTS</summary>
                    <div class="rvw-sec-body">
                        @php
                            // Langkah: Draft DTS → Persetujuan oleh Ketua Tim → Persetujuan oleh Penyelia.
                            // Tahap "DTS" = sudah disetujui Ketua Tim → langkah berjalan = Persetujuan oleh Penyelia.
                            $stepIndex = $finding->dts_stage === 'DTS' ? 2 : $currentIndex;
                        @endphp
                        <ol class="rvw-steps">
                            @foreach ($stages as $index => $stage)
                                @php
                                    $state = $index < $stepIndex || ($stage === 'Persetujuan' && $index === $currentIndex && ! $finding->isRejected()) ? 'done' : ($index === $stepIndex ? 'current' : 'todo');
                                    // Langkah yang berisi penolakan: Ketua Tim (diteruskan ke Penyelia) / Penyelia (keputusan akhir)
                                    $rejectedStep = ($index === 1 && $finding->isKetuaRejected()) || ($index === 2 && $finding->isRejected());
                                    $state = $rejectedStep ? 'rejected' : $state;
                                @endphp
                                <li data-step="{{ $state }}">
                                    <span class="rvw-step-dot">@if ($state === 'rejected')<i class="fa-solid fa-xmark"></i>@elseif ($state === 'done')<i class="fa-solid fa-check"></i>@endif</span>
                                    <span><b>{{ $rejectedStep ? ($index === 1 ? 'Ditolak oleh Ketua Tim' : 'Ditolak oleh Penyelia') : (Finding::STEP_LABELS[$index] ?? $stage) }}</b></span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </details>
            @endunless

            <details class="rvw-sec" open>
                <summary>Peran &amp; Progres <small>{{ $totalFindings }} temuan</small></summary>
                <div class="rvw-sec-body rvw-roles">
                    @foreach ($dtsScope ? array_fill_keys(Finding::ROLES, null) : $stageInfo['roles'] as $role => $task)
                        @php [$count, $doneLabel, $emptyLabel] = $progress[$role] ?? [0, '', '']; $rejectedCount = $dtsScope ? 0 : ($rejected[$role] ?? 0); @endphp
                        <div class="rvw-role{{ $has($role) ? ' is-me' : '' }}">
                            <div class="rvw-role-head"><b>{{ $role }}@if ($has($role)) <em class="rvw-me not-italic">ANDA</em>@endif</b> <span>{{ $holderNames[$role] ?? '-' }}</span></div>
                            @if ($task && $task !== '-')<p>{{ $task }}</p>@endif
                            <div class="text-[11.5px] mt-1" data-role-progress="{{ $role }}">
                                @if ($rejectedCount > 0)
                                    <span class="block text-red-700 font-semibold" data-role-rejected="{{ $role }}"><i class="fa-solid fa-circle-xmark"></i> {{ $rejectedCount }} Temuan Ditolak</span>
                                @endif
                                @if ($count > 0)
                                    <span class="text-green-700 font-semibold"><i class="fa-solid fa-circle-check"></i> {{ $count }} {{ $doneLabel }}</span>
                                    <span class="text-[10px] text-gray-400">dari {{ $totalFindings }} temuan</span>
                                @elseif ($rejectedCount > 0)
                                    <span class="text-[10px] text-gray-400">dari {{ $totalFindings }} temuan</span>
                                @elseif ($task === '-')
                                    <span class="text-gray-300">—</span>
                                @else
                                    <span class="text-gray-400"><i class="fa-regular fa-clock"></i> {{ $emptyLabel }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </details>

            <details class="rvw-sec" open data-dts-history>
                @php
                    $history = $dtsScope
                        ? $documentFindings->flatMap(fn ($item) => collect($item->dts_history ?? [])->map(fn ($entry) => $entry + ['code' => $item->nomor_dts]))
                            ->sortByDesc('at')->values()->all()
                        : array_reverse($finding->dts_history ?? []);
                @endphp
                <summary>Riwayat DTS <small>{{ count($history) }}</small></summary>
                <div class="rvw-sec-body">
                    <ol class="rvw-history">
                        @forelse ($history as $entry)
                            <li>
                                @if (! empty($entry['code']))<p class="font-mono text-[10px] font-bold text-citilinkDarkGreen">{{ $entry['code'] }}</p>@endif
                                <p class="text-gray-800"><strong>{{ $entry['action'] }}</strong> · <span class="text-gray-500">{{ $entry['stage'] }}</span></p>
                                <p class="text-[11px] text-gray-400">{{ $entry['by'] ?? '-' }} · {{ \Carbon\Carbon::parse($entry['at'])->locale('id')->translatedFormat('d M Y H:i') }}</p>
                                @if (! empty($entry['note']))<p class="rvw-note">{{ $entry['note'] }}</p>@endif
                            </li>
                        @empty
                            <li class="rvw-empty">Belum ada riwayat.</li>
                        @endforelse
                    </ol>
                </div>
            </details>
        </x-slot:right>
    </x-review.workspace>
    </div>
</x-app-layout>
