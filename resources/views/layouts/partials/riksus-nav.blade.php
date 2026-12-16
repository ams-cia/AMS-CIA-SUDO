{{-- Menu portal Audit Khusus (Riksus): alur IOC → SPT → KKP → Laporan Audit (variabel $pendingBadge dari sidebar). --}}
@php
    $riksusLink = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-200';
@endphp
<div class="sb-label px-3 pb-3 mb-2 border-b border-white/10">
    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md bg-black/25 text-[10px] font-black uppercase tracking-[0.18em] text-red-100">
        <i class="fa-solid fa-user-secret"></i> Audit Khusus
    </span>
</div>
<a href="{{ route('riksus.dashboard') }}" title="Dashboard" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $riksusLink('riksus.dashboard') }} text-sm transition">
    <i class="fa-solid fa-house w-5 text-center text-citilinkGreen"></i> <span class="sb-label">Dashboard</span>
</a>
<p class="sb-label text-[10px] uppercase text-red-100/70 font-semibold px-3 pt-4 pb-1 tracking-wider">Proses Audit Khusus</p>
<a href="{{ route('riksus.ioc.index') }}" title="IOC (Inter-Office Correspondence)" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $riksusLink('riksus.ioc.*') }} text-sm transition">
    <i class="fa-solid fa-envelope-open-text w-5 text-center"></i> <span class="sb-label">IOC</span>
</a>
<a href="{{ route('spt.index') }}" title="Surat Perintah Tugas" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $riksusLink('spt.*') }} text-sm transition">
    <i class="fa-solid fa-file-signature w-5 text-center"></i> <span class="sb-label">Surat Perintah Tugas</span> {!! $pendingBadge('spt') !!}
</a>
<a href="{{ route('working-papers.index') }}" title="Kertas Kerja Pemeriksaan" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $riksusLink('working-papers.*') }} text-sm transition">
    <i class="fa-regular fa-folder-open w-5 text-center"></i> <span class="sb-label">Kertas Kerja Pemeriksaan</span> {!! $pendingBadge('kkp') !!}
</a>
<a href="{{ route('lhps.index') }}" title="Laporan Audit" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $riksusLink('lhps.*') }} text-sm transition">
    <i class="fa-solid fa-file-contract w-5 text-center"></i> <span class="sb-label">Laporan Audit</span> {!! $pendingBadge('lhp') !!}
</a>
<div class="mt-6 pt-4 border-t border-white/10">
    <a href="{{ route('notifications.index') }}" title="Notifications" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $riksusLink('notifications.*') }} text-sm transition justify-between">
        <div class="flex items-center gap-3"><i class="fa-regular fa-bell w-5 text-center"></i> <span class="sb-label">Notifications</span></div>
        <span id="sidebarNotifBadge" @if (empty($headerNotifications['unread_count'])) style="display: none" @endif
            class="bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">{{ ($headerNotifications['unread_count'] ?? 0) > 99 ? '99+' : ($headerNotifications['unread_count'] ?? 0) }}</span>
    </a>
</div>
