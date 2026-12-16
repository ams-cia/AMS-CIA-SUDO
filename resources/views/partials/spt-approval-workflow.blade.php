{{--
    Alur persetujuan dokumen SPT (LHP & MTL, BATL): Penyelia mengajukan Draft, Penanggungjawab menyetujui / mengembalikan.
    Parameter: $doc (model ber-trait SptApprovalDocument), $name (mis. "LHP"), $action (URL workflow), $canSubmit, $canApprove,
    $showFlash (opsional, default true): tampilkan pesan hasil aksi di sini.
--}}
<div class="print:hidden max-w-4xl mx-auto mb-6 space-y-3">
    @if (($showFlash ?? true) && session('status'))
        <div class="bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if (($showFlash ?? true) && $errors->any())
        <div class="bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm"><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $errors->first() }}</div>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Status {{ $name }}</p>
                <span class="{{ $doc->status_meta['class'] }} inline-flex items-center mt-1 font-bold px-2.5 py-1 rounded-full text-xs"><i class="fa-solid {{ $doc->status_meta['icon'] }} mr-1"></i> {{ $doc->status_meta['label'] }}</span>
            </div>
            <div class="text-xs text-gray-600 space-y-0.5 text-right">
                <p>Disusun (Penyelia): <strong class="text-gray-800">{{ $doc->creator->name ?? ($doc->spt->penyelia->name ?? '-') }}</strong></p>
                <p>Persetujuan (Penanggungjawab): <strong class="text-gray-800">{{ $doc->spt->penanggungjawab->name ?? '-' }}</strong>
                    @if ($doc->approved_at) · disetujui {{ $doc->approved_at->format('d M Y H:i') }} @endif
                </p>
            </div>
        </div>

        @if ($doc->approval_note)
            <div class="mt-3 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-3 text-xs">
                <strong>Catatan Penanggungjawab:</strong> <span class="whitespace-pre-line">{{ $doc->approval_note }}</span>
            </div>
        @endif

        @if ($canSubmit)
            <form method="POST" action="{{ $action }}" class="mt-4" data-confirm="{{ "Ajukan {$name} ini untuk persetujuan Penanggungjawab? Setelah diajukan, isinya tidak dapat diubah." }}">
                @csrf @method('PATCH')
                <input type="hidden" name="action" value="submit">
                <button class="px-4 py-2 bg-citilinkDarkGreen hover:bg-[rgb(var(--ams-brand-deep2))] text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                    <i class="fa-solid fa-paper-plane"></i> Ajukan untuk Persetujuan
                </button>
            </form>
        @elseif ($canApprove)
            <form method="POST" action="{{ $action }}" class="mt-4 space-y-3">
                @csrf @method('PATCH')
                <textarea name="note" rows="2" placeholder="Catatan (wajib diisi bila dikembalikan untuk perbaikan)" class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen text-xs">{{ old('note') }}</textarea>
                <div class="flex flex-wrap gap-2">
                    <button name="action" value="approve" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                        <i class="fa-solid fa-circle-check"></i> Setujui {{ $name }}
                    </button>
                    <button name="action" value="return" class="px-4 py-2 bg-white border border-amber-300 hover:bg-amber-50 text-amber-700 text-xs font-bold rounded-lg inline-flex items-center gap-2">
                        <i class="fa-solid fa-rotate-left"></i> Kembalikan untuk Perbaikan
                    </button>
                </div>
            </form>
        @elseif ($doc->status === 'PENDING_APPROVAL')
            <p class="mt-3 text-xs text-gray-500">Menunggu persetujuan Penanggungjawab.</p>
        @elseif ($doc->status === 'DRAFT')
            <p class="mt-3 text-xs text-gray-500">Draft {{ $name }} sedang disusun Penyelia dan belum diajukan untuk persetujuan.</p>
        @endif
    </div>
</div>
