{{-- Backend · Role & Hak Akses (Super Admin): baca saja; role user diubah di Manajemen User. --}}
<x-app-layout>
    <x-feature-banner
        badge="BACKEND · ROLE & HAK AKSES"
        icon="fa-solid fa-user-shield"
        title="Role & Hak Akses"
        description="Jenis akun beserta pemegangnya. Selain Super Admin, Administrator, dan daftar Penanggungjawab, user tidak terikat role: peran audit ditetapkan per audit oleh sistem."
    >
        <x-slot name="actions">
            @include('backend.partials.export-button', ['dataset' => 'roles'])
        </x-slot>
    </x-feature-banner>

    <div class="mb-6 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="text-sm font-black text-gray-900">Peran per Audit</h3>
            <p class="text-xs text-gray-500 mt-0.5">Bukan role akun: berlaku hanya pada audit tempat user ditetapkan.</p>
        </div>
        <ol class="divide-y divide-gray-100 text-sm">
            @foreach ($auditRoles as $index => [$role, $rule])
                <li class="px-5 py-2.5 flex gap-3">
                    <span class="shrink-0 w-6 h-6 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-black flex items-center justify-center">{{ $index + 1 }}</span>
                    <p><span class="font-bold text-gray-900">{{ $role }}</span> <span class="text-gray-600">— {{ $rule }}</span></p>
                </li>
            @endforeach
        </ol>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        @foreach ($roles as $role)
            @php $isSuperAdmin = $role['name'] === \App\Models\User::SUPER_ADMIN_ROLE; @endphp
            <div class="bg-white rounded-xl border {{ $isSuperAdmin ? 'border-slate-900' : 'border-gray-200' }} shadow-sm overflow-hidden flex flex-col">
                <div class="px-5 py-4 flex items-start justify-between gap-3 {{ $isSuperAdmin ? 'bg-slate-900 text-white' : '' }}">
                    <div class="min-w-0">
                        <h3 class="text-sm font-black flex items-center gap-2 {{ $isSuperAdmin ? 'text-amber-300' : 'text-gray-900' }}">
                            @if ($isSuperAdmin)<i class="fa-solid fa-shield-halved"></i>@endif
                            {{ $role['label'] }}
                        </h3>
                        <p class="mt-1 text-xs {{ $isSuperAdmin ? 'text-slate-300' : 'text-gray-500' }}">{{ $role['description'] }}</p>
                    </div>
                    <span class="shrink-0 px-2.5 py-1 rounded-lg text-xs font-black tabular-nums {{ $isSuperAdmin ? 'bg-white/10 text-white' : 'bg-gray-100 text-gray-700' }}">{{ $role['users']->count() }} user</span>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 flex flex-wrap gap-2">
                    @forelse ($role['users'] as $user)
                        <a href="{{ route('backend.users.edit', $user) }}" class="inline-flex items-center gap-2 pl-1 pr-2.5 py-1 rounded-full bg-gray-50 border border-gray-200 hover:border-citilinkGreen text-xs text-gray-700 transition">
                            <x-user-avatar :user="$user" class="w-6 h-6 rounded-full text-[9px]" />
                            {{ $user->name }}
                        </a>
                    @empty
                        <span class="text-xs text-gray-400">Belum ada user.</span>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</x-app-layout>
