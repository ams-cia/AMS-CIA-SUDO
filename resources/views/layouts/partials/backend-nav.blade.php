{{-- Sidebar backend (Super Admin, rute backend.*): menggantikan menu front end di layouts.app. --}}
@php
    $backendLink = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300';
@endphp

<p class="text-[10px] uppercase text-amber-300/90 font-bold px-3 pb-2 tracking-wider flex items-center gap-1.5">
    <i class="fa-solid fa-shield-halved"></i> Backend Panel
</p>
<a href="{{ route('backend.dashboard') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.dashboard') }} text-sm transition">
    <i class="fa-solid fa-gauge-high w-5 text-center text-amber-300"></i> Dashboard Sistem
</a>

<div class="mt-5 pt-4 border-t border-white/10 space-y-0.5">
    <p class="text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Manajemen</p>
    <a href="{{ route('backend.users.index') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.users.*') }} text-sm transition">
        <i class="fa-solid fa-users-gear w-5 text-center"></i> Manajemen User
    </a>
    <a href="{{ route('backend.departments.index') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.departments.*') }} text-sm transition">
        <i class="fa-solid fa-building w-5 text-center"></i> Manajemen Group Divisi
    </a>
    <a href="{{ route('backend.directorates.index') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.directorates.*') }} text-sm transition">
        <i class="fa-solid fa-sitemap w-5 text-center"></i> Manajemen Direktorat
    </a>
    <a href="{{ route('backend.structure-changes.index') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.structure-changes.*') }} text-sm transition">
        <i class="fa-solid fa-code-branch w-5 text-center"></i> Perubahan Struktur
    </a>
    <a href="{{ route('backend.roles.index') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.roles.*') }} text-sm transition">
        <i class="fa-solid fa-user-shield w-5 text-center"></i> Role & Hak Akses
    </a>
</div>

<div class="mt-5 pt-4 border-t border-white/10 space-y-0.5">
    <p class="text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Sistem</p>
    <a href="{{ route('calendar.index') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg hover:bg-white/5 text-gray-300 text-sm transition">
        <i class="fa-solid fa-calendar-days w-5 text-center"></i> Kalender Kerja
    </a>
    <a href="{{ route('risk-assessments.levels') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg hover:bg-white/5 text-gray-300 text-sm transition">
        <i class="fa-solid fa-sliders w-5 text-center"></i> Master Level Risiko
    </a>
</div>

<div class="mt-6 pt-4 border-t border-white/10">
    <a href="{{ route('dashboard') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg bg-citilinkGreen/15 hover:bg-citilinkGreen/25 text-emerald-200 text-sm font-semibold transition">
        <i class="fa-solid fa-arrow-right-to-bracket w-5 text-center"></i> Buka Front End
    </a>
</div>
