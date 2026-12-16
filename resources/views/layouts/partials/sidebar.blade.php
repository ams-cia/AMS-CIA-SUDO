{{-- Sidebar layouts.app: menu front end, atau backend-nav untuk rute backend.* (Super Admin). --}}
{{-- Dapat disusutkan menjadi strip ikon (html.sidebar-collapsed; resources/js/sidebar-toggle.js), gaya 3D di app.css --}}
<aside data-sidebar class="ams-sidebar {{ $isBackend ? 'ams-sidebar-backend bg-slate-900' : 'bg-citilinkDarkGreen' }} w-64 text-gray-200 flex flex-col flex-shrink-0 shadow-xl z-20 relative">
    {{-- Tombol bulat di tepi sidebar: buka / tutup (Ctrl+B) --}}
    <button type="button" data-sidebar-toggle class="ams-sidebar-edge" title="Tutup / buka sidebar (Ctrl+B)" aria-label="Tutup / buka sidebar">
        <i class="fa-solid fa-angles-left"></i>
    </button>
    <!-- Sidebar Header: Precisely Centered Citilink Logo -->
    <div class="ams-sidebar-logo h-20 px-4 flex flex-col items-center justify-center border-b border-white/10 flex-shrink-0">
        <img src="{{ asset('images/logo.png') }}" alt="Citilink Logo" class="h-11 w-auto object-contain"
            style="filter: drop-shadow(0 0 3px rgba(255, 255, 255, 0.9)) drop-shadow(0 0 7px rgba(255, 255, 255, 0.6));">
    </div>

    <nav class="ams-sidebar-nav flex-1 overflow-y-auto overflow-x-hidden py-4 px-3 space-y-0.5 scrollbar-thin">
        @php
            // Badge jumlah dokumen yang menunggu persetujuan / tinjauan user (App\Support\PendingApprovals)
            $pendingApprovals ??= [];
            $pendingBadge = function (string $key) use ($pendingApprovals) {
                $count = (int) ($pendingApprovals[$key] ?? 0);
                if ($count < 1) {
                    return '';
                }
                $label = \App\Support\PendingApprovals::MENUS[$key] ?? 'dokumen';

                return '<span class="ml-auto bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full leading-none min-w-[1.25rem] text-center" data-pending-badge="'.$key.'"'
                    .' title="'.e($count.' '.$label.' menunggu persetujuan Anda').'">'.($count > 99 ? '99+' : $count).'</span>';
            };
        @endphp
        @if ($isBackend)
            @include('layouts.partials.backend-nav')
        @elseif ($isRiksus)
            {{-- Portal Audit Khusus (Riksus): menu ringkas --}}
            @include('layouts.partials.riksus-nav')
        @else
        <a href="{{ route('dashboard') }}"
            title="Dashboard" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('dashboard') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-house w-5 text-center text-citilinkGreen"></i> <span class="sb-label">Dashboard</span>
        </a>
        @canany(['risk.dashboard', 'risk.view'])
            <a href="{{ auth()->user()->can('risk.dashboard') ? route('risk-assessments.dashboard') : route('risk-assessments.index') }}"
                title="Risk Assessment" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('risk-assessments.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-shield-halved w-5 text-center"></i> <span class="sb-label">Risk Assessment</span>
            </a>
            @if (request()->routeIs('risk-assessments.*'))
                {{-- Submenu Risk Assessment (hanya tampil saat modul dibuka) --}}
                @php
                    $riskSubmenu = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'text-white font-bold' : 'text-gray-300 hover:text-white';
                @endphp
                <div class="sb-sub ml-6 pl-3 border-l border-white/15 space-y-0.5 py-1 text-[13px]">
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
            title="Annual Audit" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-plans.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-calendar-check w-5 text-center"></i> <span class="sb-label">Annual Audit</span>
        </a>
        <a href="{{ route('spt.index') }}"
            title="Surat Perintah Tugas" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('spt.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition font-medium">
            <i class="fa-solid fa-file-signature w-5 text-center"></i> <span class="sb-label">Surat Perintah Tugas</span> {!! $pendingBadge('spt') !!}
        </a>
        <a href="{{ route('audit-programs.index') }}"
            title="Audit Program" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-programs.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-list-check w-5 text-center"></i> <span class="sb-label">Audit Program</span> {!! $pendingBadge('audit_program') !!}
        </a>
        <a href="{{ route('working-papers.index') }}"
            title="Kertas Kerja Pemeriksaan" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('working-papers.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-regular fa-folder-open w-5 text-center"></i> <span class="sb-label">Kertas Kerja Pemeriksaan</span> {!! $pendingBadge('kkp') !!}
        </a>
        <a href="{{ route('findings.index') }}"
            title="Daftar Temuan Sementara" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('findings.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-magnifying-glass-chart w-5 text-center"></i> <span class="sb-label">Daftar Temuan Sementara</span> {!! $pendingBadge('dts') !!}
        </a>
        <a href="{{ route('lhps.index') }}"
            title="Laporan Audit" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('lhps.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-file-contract w-5 text-center"></i> <span class="sb-label">Laporan Audit</span> {!! $pendingBadge('lhp') !!}
        </a>
        <a href="{{ route('recommendations.index') }}"
            title="Recommendations" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('recommendations.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-regular fa-lightbulb w-5 text-center"></i> <span class="sb-label">Recommendations</span>
        </a>
        <a href="{{ route('tindak-lanjut.index') }}"
            title="Follow Up (MTL)" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('tindak-lanjut.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-rotate-right w-5 text-center"></i> <span class="sb-label">Follow Up (MTL)</span>
        </a>
        <a href="{{ route('batls.index') }}"
            title="BATL" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('batls.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
            <i class="fa-solid fa-file-signature w-5 text-center"></i> <span class="sb-label">BATL</span> {!! $pendingBadge('batl') !!}
        </a>
        {{-- Bagian: Arsip & Engagement --}}
        <div class="mt-4 pt-3 border-t border-white/10 space-y-0.5">
            <p class="sb-label text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Arsip &amp; Engagement</p>
            <a href="{{ route('audit-bank.index') }}"
                title="Audit Bank" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-bank.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-building-columns w-5 text-center"></i> <span class="sb-label">Audit Bank</span>
            </a>
            <a href="{{ route('audit-engagements.index') }}"
                title="Audit Engagement" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('audit-engagements.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-handshake w-5 text-center"></i> <span class="sb-label">Audit Engagement</span>
            </a>
        </div>
        {{-- Bagian: Alat Kerja --}}
        <div class="mt-4 pt-3 border-t border-white/10 space-y-0.5">
            <p class="sb-label text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Alat Kerja</p>
            <a href="{{ route('documents.index') }}"
                title="Documents" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('documents.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-regular fa-file-lines w-5 text-center"></i> <span class="sb-label">Documents</span>
            </a>
            <a href="{{ route('reports.index') }}"
                title="Reports" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('reports.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-chart-pie w-5 text-center"></i> <span class="sb-label">Reports</span>
            </a>
            <a href="{{ route('calendar.index') }}"
                title="Kalender Kerja" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('calendar.*', 'workdays.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-calendar-days w-5 text-center"></i> <span class="sb-label">Kalender Kerja</span>
            </a>
            <a href="{{ route('notifications.index') }}"
                title="Notifications" data-sb-link class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg {{ request()->routeIs('notifications.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition justify-between">
                <div class="flex items-center gap-3"><i class="fa-regular fa-bell w-5 text-center"></i> <span class="sb-label">Notifications</span>
                </div>
                <span id="sidebarNotifBadge" @if (empty($headerNotifications['unread_count'])) style="display: none" @endif
                    class="bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full">{{ ($headerNotifications['unread_count'] ?? 0) > 99 ? '99+' : ($headerNotifications['unread_count'] ?? 0) }}</span>
            </a>
        </div>

        @if (Auth::user()?->isAdministrator())
        <div class="mt-6 pt-4 border-t border-white/10">
            <p class="sb-label text-[10px] uppercase text-gray-400 font-semibold px-3 mb-2 tracking-wider">Administration</p>
            <a href="{{ route('departments.index') }}"
                title="Group Divisi" data-sb-link class="flex items-center gap-3 px-3.5 py-2 rounded-lg {{ request()->routeIs('departments.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-building w-5 text-center"></i> <span class="sb-label">Group Divisi</span>
            </a>
            <a href="{{ route('directorates.index') }}"
                title="Direktorat" data-sb-link class="flex items-center gap-3 px-3.5 py-2 rounded-lg {{ request()->routeIs('directorates.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-sitemap w-5 text-center"></i> <span class="sb-label">Direktorat</span>
            </a>
            <a href="{{ route('penanggungjawab.index') }}"
                title="Penanggungjawab" data-sb-link class="flex items-center gap-3 px-3.5 py-2 rounded-lg {{ request()->routeIs('penanggungjawab.*') ? 'bg-white/15 text-white font-bold' : 'hover:bg-white/5 text-gray-300' }} text-sm transition">
                <i class="fa-solid fa-user-tie w-5 text-center"></i> <span class="sb-label">Penanggungjawab</span>
            </a>
            @can('manage-system')
                <a href="{{ route('backend.dashboard') }}"
                    title="Backend Panel" data-sb-link class="mt-1 flex items-center gap-3 px-3.5 py-2 rounded-lg bg-amber-400/10 hover:bg-amber-400/20 text-amber-200 text-sm font-semibold transition">
                    <i class="fa-solid fa-shield-halved w-5 text-center"></i> <span class="sb-label">Backend Panel</span>
                </a>
            @endcan
        </div>
        @endif

        @endif
    </nav>

    <div class="ams-sidebar-user p-4 border-t border-white/10 bg-black/10 flex-shrink-0">
        <div class="flex items-center gap-3">
            <x-user-avatar :user="Auth::user()" class="w-8 h-8 rounded-full text-[11px]" />
            <div class="sb-label flex-1 min-w-0">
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
