{{-- Sidebar layouts.app: menu front end, atau backend-nav untuk rute backend.* (Super Admin). --}}
<aside class="w-64 {{ $isBackend ? 'bg-slate-900' : 'bg-citilinkDarkGreen' }} text-gray-200 flex flex-col flex-shrink-0 shadow-xl z-20">
    <!-- Sidebar Header: Precisely Centered Citilink Logo -->
    <div class="h-20 px-4 flex flex-col items-center justify-center border-b border-white/10 flex-shrink-0">
        <img src="{{ asset('images/logo.png') }}" alt="Citilink Logo" class="h-11 w-auto object-contain"
            style="filter: drop-shadow(0 0 3px rgba(255, 255, 255, 0.9)) drop-shadow(0 0 7px rgba(255, 255, 255, 0.6));">
    </div>

    <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-0.5 scrollbar-thin">
        @if ($isBackend)
            @include('layouts.partials.backend-nav')
        @else
        <a href="{{ route('dashboard') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('dashboard') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-house w-5 text-center text-citilinkGreen"></i> Dashboard
        </a>
        @canany(['risk.dashboard', 'risk.view'])
            <a href="{{ auth()->user()->can('risk.dashboard') ? route('risk-assessments.dashboard') : route('risk-assessments.index') }}"
                class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('risk-assessments.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-shield-halved w-5 text-center"></i> Risk Assessment
            </a>
            @if (request()->routeIs('risk-assessments.*'))
                {{-- Submenu Risk Assessment (hanya tampil saat modul dibuka) --}}
                @php
                    $riskSubmenu = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'text-white font-bold' : 'text-gray-300 hover:text-white';
                @endphp
                <div class="ml-6 pl-3 border-l border-white/15 space-y-0.5 py-1 text-[13px]">
                    @can('risk.dashboard')
                        <a href="{{ route('risk-assessments.dashboard') }}" class="block px-3 py-1.5 rounded-md hover:bg-white/5 transition {{ $riskSubmenu('risk-assessments.dashboard', 'risk-assessments.dashboard.*') }}">Dashboard Risk</a>
                    @endcan
                    @can('risk.view')
                        <a href="{{ route('risk-assessments.index') }}" class="block px-3 py-1.5 rounded-md hover:bg-white/5 transition {{ $riskSubmenu('risk-assessments.index', 'risk-assessments.create', 'risk-assessments.show', 'risk-assessments.edit') }}">Risk Assessment List</a>
                    @endcan
                    @can('risk.import')
                        <a href="{{ route('risk-assessments.import.create') }}" class="block px-3 py-1.5 rounded-md hover:bg-white/5 transition {{ $riskSubmenu('risk-assessments.import.*') }}">Import Risk Assessment</a>
                    @endcan
                    @can('risk.template')
                        <a href="{{ route('risk-assessments.template') }}" class="block px-3 py-1.5 rounded-md hover:bg-white/5 transition text-gray-300 hover:text-white">Download Template</a>
                    @endcan
                </div>
            @endif
        @endcanany
        <a href="{{ route('audit-plans.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-plans.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-calendar-check w-5 text-center"></i> Annual Audit
        </a>
        <a href="{{ route('spt.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('spt.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition font-medium">
            <i class="fa-solid fa-file-signature w-5 text-center"></i> Surat Perintah Tugas
        </a>
        <a href="{{ route('audit-programs.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-programs.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-list-check w-5 text-center"></i> Audit Program
        </a>
        <a href="{{ route('working-papers.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('working-papers.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-regular fa-folder-open w-5 text-center"></i> Kertas Kerja Pemeriksaan
        </a>
        <a href="{{ route('findings.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('findings.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-magnifying-glass-chart w-5 text-center"></i> Daftar Temuan Sementara
        </a>
        <a href="{{ route('lhps.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('lhps.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-file-contract w-5 text-center"></i> Laporan Audit
        </a>
        <a href="{{ route('audit-bank.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-bank.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-building-columns w-5 text-center"></i> Audit Bank
        </a>
        <a href="{{ route('recommendations.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('recommendations.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-regular fa-lightbulb w-5 text-center"></i> Recommendations
        </a>
        <a href="{{ route('tindak-lanjut.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('tindak-lanjut.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-rotate-right w-5 text-center"></i> Follow Up
        </a>
        <a href="{{ route('batls.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('batls.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-file-signature w-5 text-center"></i> BATL
        </a>
        <a href="{{ route('documents.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('documents.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-regular fa-file-lines w-5 text-center"></i> Documents
        </a>
        <a href="{{ route('reports.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('reports.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-chart-pie w-5 text-center"></i> Reports
        </a>
        <a href="{{ route('notifications.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('notifications.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition justify-between">
            <div class="flex items-center gap-3"><i class="fa-regular fa-bell w-5 text-center"></i> Notifications
            </div>
            <span id="sidebarNotifBadge" @if (empty($headerNotifications['unread_count'])) style="display: none" @endif
                class="bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">{{ ($headerNotifications['unread_count'] ?? 0) > 99 ? '99+' : ($headerNotifications['unread_count'] ?? 0) }}</span>
        </a>

        <a href="{{ route('calendar.index') }}"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('calendar.*', 'workdays.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-calendar-days w-5 text-center"></i> Kalender Kerja
        </a>

        @if (Auth::user()?->isAdministrator())
        <div class="mt-6 pt-4 border-t border-white/10">
            <p class="text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Administration</p>
            <a href="{{ route('departments.index') }}"
                class="flex items-center gap-3 px-3.5 py-2 rounded-lg {{ request()->routeIs('departments.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-building w-5 text-center"></i> Group Divisi
            </a>
            <a href="{{ route('directorates.index') }}"
                class="flex items-center gap-3 px-3.5 py-2 rounded-lg {{ request()->routeIs('directorates.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-sitemap w-5 text-center"></i> Direktorat
            </a>
            <a href="{{ route('penanggungjawab.index') }}"
                class="flex items-center gap-3 px-3.5 py-2 rounded-lg {{ request()->routeIs('penanggungjawab.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-user-tie w-5 text-center"></i> Penanggungjawab
            </a>
            @can('manage-system')
                <a href="{{ route('backend.dashboard') }}"
                    class="mt-1 flex items-center gap-3 px-3.5 py-2 rounded-lg bg-amber-400/10 hover:bg-amber-400/20 text-amber-200 text-sm font-semibold transition">
                    <i class="fa-solid fa-shield-halved w-5 text-center"></i> Backend Panel
                </a>
            @endcan
        </div>
        @endif

        {{-- Audit Engagement dipisah dengan sekat sebagai menu paling bawah --}}
        <div class="mt-6 pt-4 border-t border-white/10">
            <a href="{{ route('audit-engagements.index') }}"
                class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-engagements.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-handshake w-5 text-center"></i> Audit Engagement
            </a>
        </div>
        @endif
    </nav>

    <div class="p-4 border-t border-white/10 bg-black/10 flex-shrink-0">
        <div class="flex items-center gap-3">
            <x-user-avatar :user="Auth::user()" class="w-8 h-8 rounded-full text-[11px]" />
            <div class="flex-1 min-w-0">
                <p class="text-sm font-bold text-white truncate leading-tight">
                    {{ Auth::user()->name ?? 'User' }}</p>
                <p class="text-[10px] text-gray-300 truncate">{{ Auth::user()->job_title ?? '' }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}" title="Log Out">
                @csrf
                <button type="submit" class="text-gray-400 hover:text-white transition p-1">
                    <i class="fa-solid fa-right-from-bracket"></i>
                </button>
            </form>
        </div>
    </div>
</aside>
