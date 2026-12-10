{{-- Sidebar backend (Super Admin, rute backend.*): menggantikan menu front end di layouts.app. --}}
@php
    $backendLink = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300';
@endphp

<p class="sb-label text-[10px] uppercase text-amber-300/90 font-bold px-3 pb-2 tracking-wider flex items-center gap-1.5">
    <i class="fa-solid fa-shield-halved"></i> Backend Panel
</p>
<a href="{{ route('backend.dashboard') }}" title="Dashboard Sistem" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.dashboard') }} text-sm transition">
    <i class="fa-solid fa-gauge-high w-5 text-center text-amber-300"></i> <span class="sb-label">Dashboard Sistem</span>
</a>

<div class="mt-5 pt-4 border-t border-white/10 space-y-0.5">
    <p class="sb-label text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Manajemen</p>
    <a href="{{ route('backend.users.index') }}" title="Manajemen User" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.users.*') }} text-sm transition">
        <i class="fa-solid fa-users-gear w-5 text-center"></i> <span class="sb-label">Manajemen User</span>
    </a>
    <a href="{{ route('backend.departments.index') }}" title="Manajemen Group Divisi" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.departments.*') }} text-sm transition">
        <i class="fa-solid fa-building w-5 text-center"></i> <span class="sb-label">Manajemen Group Divisi</span>
    </a>
    <a href="{{ route('backend.directorates.index') }}" title="Manajemen Direktorat" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.directorates.*') }} text-sm transition">
        <i class="fa-solid fa-sitemap w-5 text-center"></i> <span class="sb-label">Manajemen Direktorat</span>
    </a>
    <a href="{{ route('backend.structure-changes.index') }}" title="Perubahan Struktur" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.structure-changes.*') }} text-sm transition">
        <i class="fa-solid fa-code-branch w-5 text-center"></i> <span class="sb-label">Perubahan Struktur</span>
    </a>
    <a href="{{ route('backend.roles.index') }}" title="Role &amp; Hak Akses" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.roles.*') }} text-sm transition">
        <i class="fa-solid fa-user-shield w-5 text-center"></i> <span class="sb-label">Role & Hak Akses</span>
    </a>
    <a href="{{ route('backend.formats.index') }}" title="Perubahan Format Surat" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ $backendLink('backend.formats.*') }} text-sm transition">
        <i class="fa-solid fa-file-pen w-5 text-center"></i> <span class="sb-label">Perubahan Format Surat</span>
    </a>
    {{-- Cabang Perubahan Format Surat: satu per menu dokumen --}}
    @if (request()->routeIs('backend.formats.*'))
        @php
            $formatGroups = \App\Support\Formats\DocumentFormats::GROUPS;
            $formatType = request()->route('type');
            $formatGroup = request()->route('group') ?? collect($formatGroups)->search(fn ($item) => in_array($formatType, $item[2], true));
        @endphp
        <div class="sb-sub ml-6 pl-3 border-l border-white/15 space-y-0.5 py-1 text-[13px]">
            @foreach ($formatGroups as $key => [$label])
                <a href="{{ route('backend.formats.group', $key) }}" class="block px-3 py-1.5 rounded-md hover:bg-white/5 transition {{ $formatGroup === $key ? 'text-white font-bold' : 'text-gray-300 hover:text-white' }}">{{ $label }}</a>
            @endforeach
        </div>
    @endif
</div>

<div class="mt-5 pt-4 border-t border-white/10 space-y-0.5">
    <p class="sb-label text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Sistem</p>
    <a href="{{ route('calendar.index') }}" title="Kalender Kerja" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg hover:bg-white/5 text-gray-300 text-sm transition">
        <i class="fa-solid fa-calendar-days w-5 text-center"></i> <span class="sb-label">Kalender Kerja</span>
    </a>
    <a href="{{ route('risk-assessments.levels') }}" title="Master Level Risiko" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg hover:bg-white/5 text-gray-300 text-sm transition">
        <i class="fa-solid fa-sliders w-5 text-center"></i> <span class="sb-label">Master Level Risiko</span>
    </a>
</div>

<div class="mt-6 pt-4 border-t border-white/10">
    <a href="{{ route('dashboard') }}" title="Buka Front End" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg bg-citilinkGreen/15 hover:bg-citilinkGreen/25 text-emerald-200 text-sm font-semibold transition">
        <i class="fa-solid fa-arrow-right-to-bracket w-5 text-center"></i> <span class="sb-label">Buka Front End</span>
    </a>
</div>
