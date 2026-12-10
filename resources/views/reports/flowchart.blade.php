<x-app-layout>
    {{-- Reports → Flowchart Alur Audit (tombol "Flowchart"; bukan menu baru). Data: App\Support\AuditReportVisuals::flow(). --}}
    @php
        $query = $flow['query'];
        $rows = array_chunk($flow['nodes'], 4);
        $lanes = ['Perencanaan & Pelaksanaan', 'Pelaporan & Tindak Lanjut'];
        $stageCount = count($flow['stages']);
        $number = 0;
    @endphp

    <x-feature-banner
        :badge="'REPORTS · FLOWCHART · ' . $year . ' · ' . $departmentName"
        icon="fa-solid fa-diagram-project"
        title="Flowchart Alur Audit"
        description="Alur dokumen audit dari Annual Audit sampai tindak lanjut: angka besar = jumlah dokumen di tiap tahap, penanda lokasi = engagement yang sedang berada di tahap itu (sama dengan grafik Posisi Engagement per Tahap). Klik kotak tahap untuk membuka menunya."
    >
        <x-slot name="actions">
            <a href="{{ route('reports.visual', ['report' => 'summary'] + $query) }}" class="px-4 py-2 bg-white hover:bg-gray-50 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-chart-column"></i> Grafik Laporan
            </a>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i> Cetak
            </button>
            <a href="{{ route('reports.index', $query) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="rc-root space-y-5" data-report-flowchart>
        @include('reports.partials.filters', ['action' => route('reports.flowchart')])

        <section class="fc-board" aria-label="Flowchart alur audit">
            @foreach ($rows as $r => $row)
                @if ($r > 0)
                    @php $turn = $rows[$r - 1][count($rows[$r - 1]) - 1]; @endphp
                    <div class="fc-turn {{ ! empty($turn['decision']) ? 'has-decision' : '' }}" aria-hidden="true">
                        <span class="r"></span><span class="l"></span>
                        @if (! empty($turn['decision']))
                            @include('reports.partials.flow-decision', ['decision' => $turn['decision']])
                        @endif
                        <em>{{ $lanes[$r] ?? '' }}</em>
                    </div>
                @endif
                @if ($r === 0)<p class="fc-lane">{{ $lanes[0] }}</p>@endif

                <div class="fc-row">
                    @foreach ($row as $node)
                        @php
                            $number++;
                            $sum = max(1, collect($node['parts'])->sum('count'));
                            $lastInRow = $loop->last;
                        @endphp
                        <a href="{{ $node['url'] }}" class="fc-node {{ ! empty($node['terminal']) ? 'is-terminal' : '' }}" data-flow-node="{{ $node['key'] }}">
                            <div class="fc-node-head">
                                <span class="fc-step">{{ $number }}</span>
                                <span class="fc-node-title">{{ $node['title'] }}</span>
                                <i class="fa-solid {{ $node['icon'] }} fc-icon"></i>
                            </div>
                            <p class="fc-actor">{{ $node['actor'] }}</p>
                            <div class="fc-total"><b>{{ number_format($node['total'], 0, ',', '.') }}</b><span>{{ $node['unit'] }}</span></div>
                            {{-- Posisi engagement saat ini (current_stage): sama dengan grafik "Posisi Engagement per Tahap" --}}
                            @isset ($node['here'])
                                <p @class(['fc-here', 'is-zero' => $node['here'] === 0]) data-flow-here="{{ $node['here'] }}" title="Engagement yang tahap aktifnya {{ $node['title'] }}">
                                    <i class="fa-solid fa-location-dot"></i> <b>{{ $node['here'] }}</b> engagement di tahap ini
                                </p>
                            @endisset
                            @if (! empty($node['warning']))<p class="fc-warn"><i class="fa-solid fa-triangle-exclamation"></i> {{ $node['warning'] }}</p>@endif

                            @if (! empty($node['parts']))
                                <div class="fc-bar" role="img" aria-label="Komposisi status {{ $node['title'] }}">
                                    @foreach ($node['parts'] as $part)
                                        @if ($part['count'] > 0)
                                            <span style="flex: {{ $part['count'] }} 1 0; background: var(--c-{{ $part['color'] }})" title="{{ $part['label'] }}: {{ $part['count'] }}"></span>
                                        @endif
                                    @endforeach
                                </div>
                                <div class="fc-parts">
                                    @foreach ($node['parts'] as $part)
                                        <span class="fc-part"><span class="rc-dot" style="background: var(--c-{{ $part['color'] }})"></span>{{ $part['label'] }} <b>{{ $part['count'] }}</b></span>
                                    @endforeach
                                </div>
                            @endif

                            @if (! empty($node['hint']))<p class="fc-hint">{{ $node['hint'] }}</p>@endif

                            {{-- Titik keputusan di panah menuju tahap berikutnya (yang di ujung baris digambar pada konektor antar-baris) --}}
                            @if (! empty($node['decision']) && ! $lastInRow)
                                <p class="fc-gate"><span class="fc-diamond fc-diamond-sm"><i class="fa-solid fa-question"></i></span>
                                    <span>{{ $node['decision']['question'] }}</span>
                                    <b title="Tidak: kembali ke tahap sebelumnya">{{ $node['decision']['back'] }} {{ $node['decision']['backLabel'] }}</b></p>
                                @include('reports.partials.flow-decision', ['decision' => $node['decision'], 'compact' => true])
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach

            <div class="rc-legend mt-5 pt-3 border-t" style="border-color: var(--c-grid)">
                <span class="rc-legend-item"><span class="rc-dot" style="background: var(--c-closed)"></span>Selesai / disetujui</span>
                <span class="rc-legend-item"><span class="rc-dot" style="background: var(--c-progress)"></span>Sedang berjalan</span>
                <span class="rc-legend-item"><span class="rc-dot" style="background: var(--c-open)"></span>Belum mulai / draft</span>
                <span class="rc-legend-item"><span class="rc-dot" style="background: var(--c-overdue)"></span>Dikembalikan / ditolak / lewat waktu</span>
                <span class="rc-legend-item"><span class="fc-diamond fc-diamond-sm"><i class="fa-solid fa-question"></i></span>Titik persetujuan</span>
            </div>
        </section>

        {{-- Posisi tahap setiap engagement --}}
        <section x-data="amsRowTable()" class="rc-panel !p-0 overflow-hidden" data-flow-engagements>
            <header class="rc-panel-head px-5 pt-4">
                <div class="min-w-0">
                    <h3 class="rc-panel-title">Posisi Tahap Engagement</h3>
                    <p class="rc-panel-sub">Bulatan penuh = tahap sudah dilalui, bulatan bercincin = tahap saat ini.</p>
                </div>
                <input type="search" x-model="search" placeholder="Cari engagement…" class="text-xs rounded-lg border-gray-200 focus:border-citilinkGreen focus:ring-citilinkGreen w-48">
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[12px]">
                    <thead class="bg-gray-50 border-y border-gray-200 text-[10px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-2.5 px-4 w-[34%]">Engagement</th>
                            <th class="py-2.5 px-3 w-16 text-right">Progres</th>
                            <th class="py-2.5 px-4"><div class="fc-track-head">@foreach ($flow['stages'] as $stage)<span>{{ $stage }}</span>@endforeach</div></th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100">
                        @forelse ($flow['engagements'] as $engagement)
                            <tr class="hover:bg-gray-50/80">
                                <td class="py-2.5 px-4">
                                    <a href="{{ $engagement['url'] }}" class="font-mono font-bold text-citilinkDarkGreen hover:underline">{{ $engagement['code'] }}</a>
                                    <p class="text-gray-700 line-clamp-1" title="{{ $engagement['title'] }}">{{ $engagement['title'] }}</p>
                                    <p class="text-[10px] text-gray-400">{{ $engagement['division'] }}</p>
                                </td>
                                <td class="py-2.5 px-3 text-right font-bold tabular-nums text-gray-700">{{ $engagement['progress'] }}%</td>
                                <td class="py-2.5 px-4">
                                    <div class="fc-track" title="Tahap {{ $flow['stages'][$engagement['stage']] ?? '-' }}">
                                        <span class="fill" style="width: {{ $stageCount > 1 ? round($engagement['stage'] / ($stageCount - 1) * 87.5, 2) : 0 }}%"></span>
                                        @foreach ($flow['stages'] as $i => $stage)
                                            <span @class(['fc-dot', 'is-done' => $i < $engagement['stage'], 'is-current' => $i === $engagement['stage']]) title="{{ $stage }}"></span>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip><td colspan="3" class="py-10 text-center text-gray-400">Belum ada engagement untuk tahun / Group Divisi ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-table-pager items="matches" label="engagement" />
        </section>
    </div>
</x-app-layout>
