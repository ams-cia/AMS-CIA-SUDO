{{-- Status & tombol persetujuan satu temuan pada bar DTS. Parameter: $item, $actions, $viewer. --}}
<span class="dtsr-side">
    {{-- Status: KKP → (menunggu) ditinjau Ketua Tim → disetujui Ketua Tim → (menunggu) ditinjau Penyelia → disetujui Penyelia.
         Bagi pemegang peran pada gilirannya, tulisan kuning "Ditinjau oleh Ketua Tim" / "Ditinjau Penyelia" sekaligus tombol
         persetujuan (layar saja): diklik → "Disetujui oleh Ketua Tim" / "Disetujui oleh Penyelia". --}}
    @php
        $viewerRoles = $actions && $viewer && $item->isKkpApproved() ? $item->rolesOf($viewer) : [];
        $act = match (true) {
            $item->dts_stage === 'Draft DTS' && in_array('Ketua Tim', $viewerRoles, true) => ['ketua', 'to_dts', 'Ditinjau oleh Ketua Tim', 'Setujui temuan ini sebagai Ketua Tim (review sekaligus validasi)?', null],
            $item->dts_stage === 'DTS' && ! $item->penyelia_approved_at && in_array('Penyelia', $viewerRoles, true) => ['penyelia', 'approve_penyelia', 'Ditinjau Penyelia', 'Setujui temuan ini sebagai Penyelia (DTS final)?', null],
            default => null,
        };
    @endphp
    @if (! $item->isKkpApproved())
        <span class="dtsr-pending" data-approval="kkp-pending">KKP belum disetujui</span>
    @elseif ($item->isRejected())
        <span class="dtsr-rejected" data-approval="penyelia-rejected">&#10007; Ditolak oleh Penyelia</span>
    @elseif ($item->penyelia_approved_at)
        <span class="dtsr-approved" data-approval="penyelia">&#10003; Disetujui oleh Penyelia</span>
    @else
        @if ($act)
            @php [$who, $action, $label, $confirm, $why] = $act; @endphp
            <form method="POST" action="{{ route('findings.workflow', $item) }}" class="dtsr-act" data-{{ $who }}-action="{{ $action ?? 'blocked' }}"
                @if ($confirm) data-confirm="{{ $confirm }}" @endif>
                @csrf @method('PATCH')
                @if ($why)<span class="why">{{ $why }}</span>@endif
                <button name="action" value="{{ $action }}" @disabled(! $action) title="{{ $why ?? 'Klik untuk menyetujui' }}">{{ $label }}</button>
            </form>
        @elseif ($item->dts_stage === 'DTS')
            <span class="dtsr-pending" data-approval="penyelia-review">{{ $item->penyelia_review_started_at ? 'Ditinjau Penyelia' : 'Menunggu Ditinjau oleh Penyelia' }}</span>
        @else
            <span class="dtsr-pending" data-approval="ketua-review">{{ $item->ketua_review_started_at ? 'Ditinjau oleh Ketua Tim' : 'Menunggu Ditinjau oleh Ketua Tim' }}</span>
        @endif
        @if ($item->isKetuaRejected())
            <span class="dtsr-rejected" data-approval="ketua-rejected">&#10007; Ditolak oleh Ketua Tim</span>
        @elseif ($item->dts_stage === 'DTS')
            <span class="dtsr-approved" data-approval="ketua">&#10003; Disetujui oleh Ketua Tim</span>
        @else
            <span class="dtsr-approved" data-approval="kkp">&#10003; KKP sudah Disetujui</span>
        @endif
    @endif
</span>
