{{-- Backend · tambah & ubah user (Super Admin). Akun Super Admin: role, status, dan jabatan dikunci. --}}
@use('App\Models\User')
<x-app-layout form3d>
    @php
        $editing = $user->exists;
        $locked = $user->isSuperAdmin();
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $lockedClass = 'w-full border-gray-200 rounded-lg text-sm bg-gray-100 text-gray-500 cursor-not-allowed';
    @endphp

    <x-feature-banner
        badge="BACKEND · MANAJEMEN USER"
        icon="fa-solid fa-users-gear"
        :title="$editing ? 'Edit User '.$user->name : 'Tambah User'"
        description="Data akun, jenis akun, Group Divisi, dan status login. User biasa tidak terikat role: peran audit ditetapkan per Annual Audit dan SPT."
    >
        <x-slot name="actions">
            <a href="{{ route('backend.users.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('backend.users.update', $user) : route('backend.users.store') }}"
        class="max-w-4xl bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($locked)
            <div class="bg-slate-900 text-amber-200 rounded-lg px-4 py-3 text-xs flex items-center gap-2">
                <i class="fa-solid fa-shield-halved"></i> Akun Super Admin: role, status, dan jabatan dikunci, dan akun ini tidak dapat dihapus.
            </div>
        @endif

        <section class="space-y-4">
            <h3 class="text-xs font-black uppercase tracking-wider text-gray-500">Identitas</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="first_name" class="block text-xs font-semibold text-gray-700 mb-1">Nama Depan <span class="text-red-500">*</span></label>
                    <input id="first_name" type="text" name="first_name" value="{{ old('first_name', $user->first_name) }}" required maxlength="255" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="last_name" class="block text-xs font-semibold text-gray-700 mb-1">Nama Belakang</label>
                    <input id="last_name" type="text" name="last_name" value="{{ old('last_name', $user->last_name) }}" maxlength="255" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="email" class="block text-xs font-semibold text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="microsoft_email" class="block text-xs font-semibold text-gray-700 mb-1">Akun Microsoft <span class="text-red-500">*</span></label>
                    <input id="microsoft_email" type="email" name="microsoft_email" value="{{ old('microsoft_email', $user->microsoft_email) }}" required maxlength="255" placeholder="nama@citilink.co.id" class="{{ $inputClass }}">
                    <p class="mt-1 text-[10px] text-gray-400">
                        Akun Microsoft (Entra ID) yang dipakai untuk login.
                        @if ($user->microsoft_id)
                            <span class="text-emerald-600 font-semibold"><i class="fa-solid fa-link"></i> Sudah terhubung.</span>
                        @elseif ($editing)
                            <span class="text-amber-600 font-semibold">Belum pernah login dengan akun ini.</span>
                        @endif
                    </p>
                </div>
                <div>
                    <label for="employee_code" class="block text-xs font-semibold text-gray-700 mb-1">Nomor Pegawai</label>
                    <input id="employee_code" type="text" name="employee_code" value="{{ old('employee_code', $user->employee_code) }}" maxlength="50" placeholder="mis. 301878" class="{{ $inputClass }} font-mono">
                </div>
                <div>
                    <label for="phone" class="block text-xs font-semibold text-gray-700 mb-1">Telepon</label>
                    <input id="phone" type="text" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="job_title" class="block text-xs font-semibold text-gray-700 mb-1">Jabatan</label>
                    @if ($locked)
                        <input id="job_title" type="text" value="{{ User::SUPER_ADMIN_JOB_TITLE }}" disabled class="{{ $lockedClass }}">
                    @else
                        <input id="job_title" type="text" name="job_title" value="{{ old('job_title', $user->job_title) }}" maxlength="100" placeholder="mis. Auditor" class="{{ $inputClass }}">
                    @endif
                </div>
            </div>
        </section>

        <section class="space-y-4 pt-5 border-t border-gray-100"
            x-data="backendUserAccess(@js([
                'role' => (string) old('role', $locked ? User::SUPER_ADMIN_ROLE : $user->primary_role),
                'department' => (string) old('department_id', $user->department_id),
                'departments' => $departments,
                'internalAuditId' => $internalAuditId,
            ]))">
            <h3 class="text-xs font-black uppercase tracking-wider text-gray-500">Akses</h3>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="role" class="block text-xs font-semibold text-gray-700 mb-1">Jenis Akun</label>
                    @if ($locked)
                        <input id="role" type="text" value="{{ User::SUPER_ADMIN_ROLE }}" disabled class="{{ $lockedClass }}">
                    @else
                        <select id="role" name="role" x-model="role" class="{{ $inputClass }}">
                            @foreach ($roles as $value => $label)
                                <option value="{{ $value }}" @selected((string) old('role', $user->primary_role) === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">Penyelia, Ketua Tim, dan Anggota Tim tidak diatur di sini: ditetapkan per audit (Annual Audit → SPT).</p>
                    @endif
                </div>
                <div>
                    <label for="department_id" class="block text-xs font-semibold text-gray-700 mb-1">Group Divisi</label>
                    {{-- Role Administrator: pilihan Divisi hanya Internal Audit Group --}}
                    <select id="department_id" name="department_id" x-model="department" :required="isAdministrator" class="{{ $inputClass }}">
                        <template x-if="!isAdministrator">
                            <option value="">— Tanpa Group Divisi —</option>
                        </template>
                        <template x-for="option in options" :key="option.id">
                            <option :value="String(option.id)" :selected="String(option.id) === department" x-text="option.name"></option>
                        </template>
                    </select>
                    <p x-show="isAdministrator" x-cloak class="mt-1 text-[10px] text-gray-400">Administrator hanya dari Internal Audit Group.</p>
                </div>
                <div>
                    <label for="status" class="block text-xs font-semibold text-gray-700 mb-1">Status <span class="text-red-500">*</span></label>
                    @if ($locked)
                        <input type="hidden" name="status" value="ACTIVE">
                        <input id="status" type="text" value="Aktif" disabled class="{{ $lockedClass }}">
                    @else
                        <select id="status" name="status" required class="{{ $inputClass }}">
                            @foreach (User::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $user->status ?? 'ACTIVE') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">Nonaktif: akun tidak dapat login dan langsung keluar dari sesinya.</p>
                    @endif
                </div>
            </div>
        </section>

        {{-- Portal Audit Khusus (Riksus): hanya akun yang dicentang dapat masuk lewat /riksus/login (Super Admin selalu dapat) --}}
        <section class="space-y-3 pt-5 border-t border-gray-100">
            <h3 class="text-xs font-black uppercase tracking-wider text-gray-500">Audit Khusus (Riksus)</h3>
            @if ($locked)
                <p class="text-[11px] text-gray-500"><i class="fa-solid fa-lock text-[10px] mr-1"></i> Super Admin selalu memiliki akses portal Audit Khusus.</p>
            @else
                <label class="flex items-start gap-3 p-3 rounded-lg border border-red-100 bg-red-50/50 cursor-pointer">
                    <input type="hidden" name="riksus_access" value="0">
                    <input type="checkbox" name="riksus_access" value="1" @checked(old('riksus_access', $user->riksus_access ?? false))
                        class="mt-0.5 rounded border-gray-300 text-red-700 focus:ring-red-500 w-4 h-4">
                    <span>
                        <span class="block text-sm font-bold text-gray-800"><i class="fa-solid fa-user-secret text-red-700 mr-1"></i> Akses Audit Khusus</span>
                        <span class="block text-[11px] text-gray-500">Akun dapat masuk portal Audit Khusus (Riksus) dan dipilih sebagai tim SPT Audit Khusus. Bila dicabut, sesi Audit Khusus akun ini langsung berakhir.</span>
                    </span>
                </label>
            @endif
        </section>

        <section class="space-y-4 pt-5 border-t border-gray-100">
            <div>
                <h3 class="text-xs font-black uppercase tracking-wider text-gray-500">Password Login Darurat</h3>
                <p class="mt-1 text-[11px] text-gray-400">Opsional. Login utama memakai akun Microsoft; password hanya dipakai bila login email &amp; password diaktifkan (AUTH_PASSWORD_LOGIN).</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="password" class="block text-xs font-semibold text-gray-700 mb-1">Password</label>
                    <input id="password" type="password" name="password" autocomplete="new-password" class="{{ $inputClass }}">
                    <p class="mt-1 text-[10px] text-gray-400">{{ $editing ? 'Kosongkan bila password tidak diganti.' : 'Kosongkan bila user hanya login dengan akun Microsoft.' }}</p>
                </div>
                <div>
                    <label for="password_confirmation" class="block text-xs font-semibold text-gray-700 mb-1">Konfirmasi Password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" class="{{ $inputClass }}">
                </div>
            </div>
        </section>

        <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
            <a href="{{ route('backend.users.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
            <button class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan User' }}
            </button>
        </div>
    </form>

    <script>
        // Role Administrator: Divisi otomatis & hanya Internal Audit Group (divalidasi juga di UserController)
        window.backendUserAccess = function (config) {
            return {
                role: config.role,
                department: config.department,
                get isAdministrator() {
                    return this.role === @js(User::ADMIN_ROLE);
                },
                get options() {
                    return this.isAdministrator
                        ? config.departments.filter(option => option.id === config.internalAuditId)
                        : config.departments;
                },
                init() {
                    const lockToInternalAudit = () => {
                        if (this.isAdministrator) this.department = String(config.internalAuditId ?? '');
                    };
                    lockToInternalAudit();
                    this.$watch('role', lockToInternalAudit);
                },
            };
        };
    </script>
</x-app-layout>
