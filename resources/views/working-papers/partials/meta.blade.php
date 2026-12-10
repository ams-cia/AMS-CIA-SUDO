{{-- Info KKP, engagement, prosedur, risiko, dan DTS di halaman detail KKP. $metaClass: kelas tata letak kontainer. --}}
<div class="{{ $metaClass }}">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-3">
        <div class="flex justify-between"><span class="text-xs text-gray-500">Nomor KKP</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $paper->wp_code }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Dibuat oleh</span><span class="font-semibold text-gray-800 text-right">{{ $paper->preparer->name ?? '-' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Role Pembuat</span><span class="text-gray-700 text-right">{{ $paper->creator_role ?? '—' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Ketua Tim</span><span class="font-semibold text-gray-800 text-right">{{ $paper->ketuaTim->name ?? '—' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Direview oleh</span><span class="font-semibold text-gray-800 text-right">{{ ($paper->reviewer ?? $paper->ketuaTim)->name ?? '—' }}</span></div>
        <div class="pt-3 border-t border-gray-100">
            <p class="text-xs text-gray-500 mb-1.5">Judul KKP ({{ $paper->sections->count() }} halaman)</p>
            <ol class="space-y-1.5">
                @foreach ($paper->sections as $section)
                    <li class="text-xs">
                        <span class="font-bold text-citilinkDarkGreen">KKP {{ $section->position }}.</span>
                        <span class="font-semibold text-gray-800">{{ $section->title }}</span>
                        <span class="block text-gray-500 pl-4">Disiapkan oleh {{ $section->preparer->name ?? '-' }}</span>
                        <span class="block pl-4 font-semibold {{ $section->isApproved() ? 'text-emerald-700' : 'text-amber-700' }}">{{ $section->review_status_label }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
        <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Diajukan</span><span class="text-gray-700 text-right">{{ $fmt($paper->submitted_at) }}</span></div>
        <div class="pt-3 border-t border-gray-100">
            <p class="text-xs text-gray-500 mb-1">Lampiran ({{ $paper->attachments->count() }})</p>
            {{-- Klik nama file / ikon mata = popup pratinjau (bukan unduh); unduh lewat ikon unduh atau dari popup --}}
            <ul class="space-y-1">
                @forelse ($paper->attachments as $attachment)
                    @php $file = $attachment->viewerData(); @endphp
                    <li class="flex items-center gap-1.5 text-xs">
                        <a href="{{ $file['url'] }}" data-kkp-file="{{ json_encode($file) }}" title="Klik untuk melihat {{ $attachment->file_name }}"
                            class="min-w-0 flex-1 flex items-center gap-2 font-semibold text-citilinkDarkGreen hover:underline">
                            <i class="fa-regular fa-file text-base shrink-0"></i> <span class="truncate">{{ $attachment->file_name }}</span>
                        </a>
                        <a href="{{ $file['url'] }}" data-kkp-file="{{ json_encode($file) }}" title="Lihat" aria-label="Lihat {{ $attachment->file_name }}" class="shrink-0 w-6 h-6 inline-flex items-center justify-center rounded text-gray-500 hover:bg-gray-100 hover:text-citilinkDarkGreen"><i class="fa-regular fa-eye"></i></a>
                        <a href="{{ $file['download'] }}" title="Download" aria-label="Download {{ $attachment->file_name }}" class="shrink-0 w-6 h-6 inline-flex items-center justify-center rounded text-gray-500 hover:bg-gray-100 hover:text-citilinkDarkGreen"><i class="fa-solid fa-download"></i></a>
                    </li>
                @empty
                    <li class="text-xs text-gray-400">Belum ada lampiran.</li>
                @endforelse
            </ul>
        </div>
        @if ($paper->review_note)
            <div class="pt-3 border-t border-gray-100">
                <p class="text-xs text-gray-500 mb-1">Catatan Tinjauan</p>
                <p class="text-xs text-gray-700 leading-relaxed whitespace-pre-line bg-amber-50 border border-amber-100 rounded-lg p-2.5">{{ $paper->review_note }}</p>
            </div>
        @endif
    </div>

    @if ($engagement)
        <a href="{{ route('audit-engagements.show', $engagement) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Audit Engagement</p>
            <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $engagement->engagement_code }}</p>
            <p class="text-sm font-bold text-gray-900">{{ $engagement->title }}</p>
            <p class="text-xs text-gray-500 mt-1">Group Divisi {{ $engagement->department->name ?? '-' }} · Tahap <strong>{{ $engagement->current_stage }}</strong></p>
        </a>
    @endif

    @if ($paper->procedure)
        <a href="{{ route('audit-programs.show', $paper->procedure) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Prosedur Audit Program</p>
            <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $paper->procedure->procedure_code }}</p>
            <p class="text-sm font-bold text-gray-900">{{ $paper->procedure->area }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $paper->procedure->method }} · {{ $paper->procedure->sample_label }} · {{ $paper->procedure->status }}</p>
        </a>
    @endif

    @if ($paper->risk)
        <a href="{{ route('risk-assessments.show', $paper->risk) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Risk Assessment</p>
            <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $paper->risk->risk_code }}</p>
            <p class="text-sm font-bold text-gray-900">{{ $paper->risk->title }}</p>
            <p class="text-xs text-gray-500 mt-1">Risiko {{ $paper->risk->risk_level }} · skor {{ $paper->risk->risk_score }}</p>
        </a>
    @endif

    {{-- DTS terbentuk otomatis dari KKP: 1 KKP = 1 DTS, 1 Judul KKP bertemuan = 1 temuan --}}
    @php $dtsFindings = $paper->sections->pluck('finding')->filter(); @endphp
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5" data-kkp-dts>
        <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Daftar Temuan Sementara (DTS)</p>
        @if ($dtsFindings->isNotEmpty())
            <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ \App\Models\Finding::numberFromKkp($paper->wp_code) }}</p>
            <ul class="mt-1.5 space-y-1">
                @foreach ($dtsFindings as $finding)
                    <li class="text-xs">
                        <a href="{{ route('findings.show', $finding) }}" class="hover:underline">
                            <span class="font-mono font-bold text-citilinkDarkGreen">{{ $finding->nomor_dts }}</span>
                            <span class="text-gray-800">{{ $finding->title }}</span>
                        </a>
                        <span class="block pl-4 text-[11px] text-gray-500">{{ $finding->dts_stage }}{{ $finding->isKkpApproved() ? '' : ' · menunggu approval KKP' }}</span>
                    </li>
                @endforeach
            </ul>
        @elseif ($paper->finding)
            <a href="{{ route('findings.show', $paper->finding) }}" class="block mt-1 hover:underline">
                <span class="font-mono text-xs font-bold text-citilinkDarkGreen">{{ $paper->finding->nomor_dts }}</span>
                <span class="block text-sm font-bold text-gray-900">{{ $paper->finding->title }}</span>
            </a>
        @else
            <p class="text-xs text-gray-400 mt-1">DTS terbentuk otomatis saat Judul KKP diisi Uraian KONDISI, KRITERIA, dan Usulan REKOMENDASI.</p>
        @endif
    </div>
</div>
