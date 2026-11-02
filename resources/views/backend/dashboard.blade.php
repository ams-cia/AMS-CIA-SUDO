{{-- Backend · Dashboard Sistem (Super Admin) --}}
<x-app-layout>
    <x-feature-banner
        badge="BACKEND · SUPER ADMIN"
        icon="fa-solid fa-shield-halved"
        title="Dashboard Sistem"
        description="Kontrol keseluruhan sistem: akun user, Group Divisi, serta role & hak akses. Administrator memegang kontrol front end; Super Admin memegang backend dan front end."
    >
        <x-slot name="actions">
            <a href="{{ route('backend.users.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> Tambah User
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="space-y-6">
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
