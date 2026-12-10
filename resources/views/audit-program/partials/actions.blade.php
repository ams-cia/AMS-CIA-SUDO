{{-- Aksi alur Audit Program sesuai status & peran (panel kanan ruang kerja review). Parameter: $procedure, $spt, $user, $fmt, $review. --}}
@php
    $canPenyeliaReview = $procedure->canPenyeliaReview($user);
    $canFinalReview = $procedure->canFinalReview($user);
    $canReturn = $procedure->canReturn($user);
    // Penanggungjawab sebelum Penyelia memeriksa: tanpa tombol submit, tetapi tetap dapat mereview lewat komentar
    $pjWaiting = $procedure->isPenanggungjawab($user) && in_array($procedure->status, ['Not Started', 'In Progress', 'Completed'], true);
    $primary = 'bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg inline-flex items-center gap-2';
    $secondary = 'bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 font-bold rounded-lg inline-flex items-center gap-2';
@endphp

@if ($pjWaiting)
    <p class="mb-3 text-xs text-sky-800 bg-sky-50 border border-sky-200 rounded-lg px-3 py-2" data-pj-waiting>
        <i class="fa-solid fa-circle-info mr-1"></i> Persetujuan Penanggungjawab tersedia setelah Penyelia {{ $spt?->penyelia?->name ?? '-' }} memeriksa (submit) Audit Program ini.
        @if ($review['canComment']) Sementara itu Anda tetap dapat mereview: blok teks pada dokumen lalu tambahkan komentar. @endif
    </p>
@endif

@switch($procedure->status)
    @case('Not Started')
        {{-- Mulai pengerjaan hanya oleh Ketua Tim SPT (atau Administrator) --}}
        @unless ($procedure->canStart($user))
            <p class="rvw-empty"><i class="fa-regular fa-hourglass-half"></i> Audit Program belum dimulai oleh tim pemeriksa. Pengerjaan dimulai oleh Ketua Tim {{ $spt?->ketuaTim?->name ?? 'SPT' }}.</p>
            @break
        @endunless
        <form method="POST" action="{{ route('audit-programs.status', $procedure) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="status" value="In Progress">
            <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                <i class="fa-solid fa-play"></i> Mulai Pengujian
            </button>
        </form>
        @break

    @case('In Progress')
        @unless ($procedure->canProgress($user))
            <p class="rvw-empty"><i class="fa-regular fa-hourglass-half"></i> Audit Program sedang disusun oleh tim pemeriksa, lalu diajukan oleh Ketua Tim {{ $spt?->ketuaTim?->name ?? '-' }} untuk diperiksa Penyelia {{ $spt?->penyelia?->name ?? '-' }}.</p>
            @break
        @endunless
        <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="rvw-form">
            @csrf @method('PATCH')
            <input type="hidden" name="status" value="Completed">
            <label for="result">Hasil / Penyelesaian Pemeriksaan <span class="text-red-500">*</span></label>
            <textarea id="result" name="result" rows="7" required maxlength="20000"
                placeholder="Ringkasan hasil pengujian atas sampel, pengecualian yang ditemukan, dan kesimpulan. Rincian bukti disimpan pada kertas kerja {{ $procedure->working_paper_code }}.">{{ old('result', $procedure->result) }}</textarea>
            <div class="rvw-form-buttons">
                <button class="bg-green-600 hover:bg-green-700 text-white font-bold rounded-lg inline-flex items-center gap-2">
                    <i class="fa-solid fa-flag-checkered"></i> Selesaikan & Ajukan untuk Ditinjau
                </button>
            </div>
        </form>
        @break

    @case('Completed')
        {{-- Tahap 1: diperiksa Penyelia --}}
        @if ($canPenyeliaReview)
            <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="rvw-form">
                @csrf @method('PATCH')
                <label for="review_note">Catatan Tinjauan</label>
                <textarea id="review_note" name="review_note" rows="3" maxlength="2000"
                    placeholder="Opsional untuk persetujuan; wajib dijelaskan bila dikembalikan untuk perbaikan.">{{ old('review_note') }}</textarea>
                <div class="rvw-form-buttons">
                    <button name="status" value="Penyelia Reviewed" class="{{ $primary }}"><i class="fa-solid fa-check"></i> Setujui — Approved Penyelia</button>
                    <button name="status" value="In Progress" class="{{ $secondary }}"><i class="fa-solid fa-rotate-left"></i> Kembalikan untuk Perbaikan</button>
                </div>
                <p class="rvw-empty">Setelah Penyelia menyetujui, Audit Program diteruskan ke Penanggungjawab ({{ $spt?->penanggungjawab?->name ?? '-' }}) untuk persetujuan akhir.</p>
            </form>
        @else
            <p class="rvw-empty"><i class="fa-regular fa-hourglass-half"></i> Menunggu diperiksa (direview) oleh Penyelia {{ $spt?->penyelia?->name ?? '-' }}. Penanggungjawab baru dapat menyetujui setelah Penyelia memeriksa.</p>
        @endif
        @break

    @case('Penyelia Reviewed')
        {{-- Tahap 2: disetujui Penanggungjawab --}}
        <p class="text-xs text-green-700 font-semibold"><i class="fa-solid fa-circle-check"></i> Approved Penyelia {{ $procedure->penyeliaReviewer->name ?? '-' }} pada {{ $fmt($procedure->penyelia_reviewed_at) }}.</p>
        @if ($canFinalReview || $canReturn)
            <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="rvw-form">
                @csrf @method('PATCH')
                <label for="review_note">Catatan Tinjauan</label>
                <textarea id="review_note" name="review_note" rows="3" maxlength="2000"
                    placeholder="Opsional untuk persetujuan; wajib dijelaskan bila dikembalikan untuk perbaikan.">{{ old('review_note') }}</textarea>
                <div class="rvw-form-buttons">
                    @if ($canFinalReview)
                        <button name="status" value="Reviewed" class="{{ $primary }}"><i class="fa-solid fa-check-double"></i> Setujui — Approved Penanggung Jawab</button>
                    @endif
                    <button name="status" value="In Progress" class="{{ $secondary }}"><i class="fa-solid fa-rotate-left"></i> Kembalikan untuk Perbaikan</button>
                </div>
            </form>
        @endif
        @unless ($canFinalReview)
            <p class="rvw-empty mt-2"><i class="fa-regular fa-hourglass-half"></i> Menunggu persetujuan Penanggungjawab {{ $spt?->penanggungjawab?->name ?? '-' }}.</p>
        @endunless
        @break

    @case('Reviewed')
        <div class="text-xs text-green-700 font-semibold space-y-1">
            <p><i class="fa-solid fa-circle-check"></i> Approved Penyelia {{ $procedure->penyeliaReviewer->name ?? '-' }}@if ($procedure->penyelia_reviewed_at) pada {{ $fmt($procedure->penyelia_reviewed_at) }}@endif.</p>
            <p><i class="fa-solid fa-circle-check"></i> Approved Penanggung Jawab {{ $procedure->reviewer->name ?? '-' }} pada {{ $fmt($procedure->reviewed_at) }}.</p>
        </div>
        @if ($canReturn)
            <form method="POST" action="{{ route('audit-programs.status', $procedure) }}" class="rvw-form">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="In Progress">
                <input type="text" name="review_note" required maxlength="2000" placeholder="Alasan dibuka kembali" aria-label="Alasan dibuka kembali">
                <div class="rvw-form-buttons">
                    <button class="{{ $secondary }}"><i class="fa-solid fa-rotate-left"></i> Buka kembali</button>
                </div>
            </form>
        @endif
        @break
@endswitch
