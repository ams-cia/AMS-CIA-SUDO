{{-- Backend · Dashboard Sistem (Super Admin) --}}
<x-app-layout>
    <x-feature-banner
        badge="BACKEND · SUPER ADMIN"
        icon="fa-solid fa-shield-halved"
        title="Dashboard Sistem"
        description="Kontrol keseluruhan sistem: akun user, Group Divisi, serta role & hak akses. Administrator memegang kontrol front end; Super Admin memegang backend dan front end."
    >
        <x-slot name="actions">
            @include('backend.partials.export-button', ['dataset' => 'all', 'label' => 'Export Semua Data'])
            <a href="{{ route('backend.users.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> Tambah User
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="space-y-6">
        {{-- Export Excel per menu backend (satu file per menu, atau semuanya dalam satu file multi-sheet) --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5" data-backend-export-panel>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <div>
                    <h3 class="text-sm font-black text-gray-900"><i class="fa-solid fa-file-excel mr-1.5 text-emerald-600"></i> Export Data</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Unduh data Backend Panel dalam format Excel (.xlsx) — lengkap dengan status, termasuk data nonaktif.</p>
                </div>
                <a href="{{ route('backend.export', 'all') }}" class="px-3.5 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Semua Data (1 file, per sheet)
                </a>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-2.5">
                @foreach (\App\Support\Backend\BackendExports::DATASETS as $key => [$exportLabel, $exportIcon])
                    <a href="{{ route('backend.export', $key) }}" class="group flex flex-col items-center gap-2 px-3 py-3 rounded-xl border border-gray-200 bg-gray-50 hover:bg-emerald-50 hover:border-emerald-300 text-center transition">
                        <span class="w-9 h-9 rounded-lg bg-white border border-gray-200 group-hover:border-emerald-300 flex items-center justify-center text-citilinkDarkGreen"><i class="fa-solid {{ $exportIcon }}"></i></span>
                        <span class="text-[11px] font-bold text-gray-700 leading-tight">{{ $exportLabel }}</span>
                        <span class="text-[10px] font-semibold text-emerald-700"><i class="fa-solid fa-download mr-0.5"></i> .xlsx</span>
                    </a>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            @foreach ([
                ['Total User', $stats['users'], 'fa-users', 'text-slate-800 border-t-slate-800', route('backend.users.index')],
                ['User Aktif', $stats['active'], 'fa-user-check', 'text-emerald-600 border-t-emerald-500', route('backend.users.index')],
                ['Nonaktif', $stats['inactive'], 'fa-user-lock', 'text-orange-600 border-t-orange-500', route('backend.users.index')],
                ['Sedang Online', $stats['online'] ?? '—', 'fa-signal', 'text-blue-600 border-t-blue-500', null],
                ['Group Divisi', $stats['departments'], 'fa-building', 'text-violet-600 border-t-violet-500', route('backend.departments.index')],
                ['Role', $stats['roles'], 'fa-user-shield', 'text-amber-600 border-t-amber-500', route('backend.roles.index')],
            ] as [$label, $value, $icon, $tone, $url])
                <a @if ($url) href="{{ $url }}" @endif class="block bg-white rounded-xl border border-gray-200 border-t-4 {{ $tone }} shadow-sm px-5 py-4 {{ $url ? 'hover:shadow-md transition' : '' }}">
                    <div class="flex items-center justify-between">
                        <p class="text-3xl font-black tabular-nums">{{ $value }}</p>
                        <i class="fa-solid {{ $icon }} text-lg opacity-70"></i>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </a>
            @endforeach
        </div>
        @if ($stats['deleted'])
            <p class="text-xs text-gray-500"><i class="fa-solid fa-trash-can-arrow-up mr-1"></i>{{ $stats['deleted'] }} akun terhapus dapat dipulihkan dari <a href="{{ route('backend.users.index') }}" class="font-semibold text-citilinkDarkGreen hover:underline">Manajemen User</a>.</p>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            {{-- User per role --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="text-sm font-black text-gray-900">User per Role</h3>
                    <a href="{{ route('backend.roles.index') }}" class="text-xs font-semibold text-citilinkDarkGreen hover:underline">Detail →</a>
                </div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($roles as $role)
                        <li class="px-5 py-2.5 flex items-center justify-between">
                            <span class="text-gray-700 {{ $role->name === \App\Models\User::SUPER_ADMIN_ROLE ? 'font-bold' : '' }}">{{ \App\Models\User::roleLabel($role->name) }}</span>
                            <span class="tabular-nums font-bold {{ $role->users_count ? 'text-gray-900' : 'text-gray-300' }}">{{ $role->users_count }}</span>
                        </li>
                    @endforeach
                    <li class="px-5 py-2.5 flex items-center justify-between">
                        <span class="text-gray-700">{{ \App\Models\User::USER_LABEL }} <span class="text-[11px] text-gray-400">(peran per audit)</span></span>
                        <span class="tabular-nums font-bold {{ $plainUsers ? 'text-gray-900' : 'text-gray-300' }}">{{ $plainUsers }}</span>
                    </li>
                </ul>
            </div>

            {{-- Login terakhir --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-sm font-black text-gray-900">Login Terakhir</h3>
                </div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse ($recentLogins as $user)
                        <li class="px-5 py-2.5 flex items-center gap-3">
                            <x-user-avatar :user="$user" class="w-8 h-8 rounded-full text-[11px] shrink-0" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-gray-900 truncate">{{ $user->name }}</p>
                                <p class="text-[11px] text-gray-400">{{ \App\Models\User::roleLabel($user->primary_role) }}</p>
                            </div>
                            <span class="text-[11px] text-gray-500 whitespace-nowrap" title="{{ $user->last_login->locale('id')->translatedFormat('d F Y H:i') }}">{{ $user->last_login->locale('id')->diffForHumans() }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-8 text-center text-gray-400 text-xs">Belum ada data login.</li>
                    @endforelse
                </ul>
            </div>

            {{-- User terbaru --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="text-sm font-black text-gray-900">User Terbaru</h3>
                    <a href="{{ route('backend.users.index') }}" class="text-xs font-semibold text-citilinkDarkGreen hover:underline">Semua user →</a>
                </div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($newestUsers as $user)
                        <li class="px-5 py-2.5 flex items-center gap-3">
                            <x-user-avatar :user="$user" class="w-8 h-8 rounded-full text-[11px] shrink-0" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-gray-900 truncate">{{ $user->name }}</p>
                                <p class="text-[11px] text-gray-400 truncate">{{ $user->email }}</p>
                            </div>
                            <a href="{{ route('backend.users.edit', $user) }}" class="text-xs font-semibold text-gray-500 hover:text-citilinkDarkGreen">Edit</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
