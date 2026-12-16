<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Backend · Manajemen User (Super Admin): tambah, ubah, nonaktifkan, hapus, dan pulihkan akun.
 * Akun Super Admin hanya satu: role Super Admin tidak dapat diberikan ke user lain,
 * dan akun Super Admin tidak dapat dihapus, dinonaktifkan, atau diganti role-nya.
 */
class UserController extends Controller
{
    public function index(): View
    {
        $users = User::withTrashed()->with(['roles', 'department'])->orderBy('first_name')->get();

        return view('backend.users.index', [
            'users' => $users,
            'roles' => collect([User::SUPER_ADMIN_ROLE, ...self::assignableRoles()])
                ->map(fn ($name) => ['value' => $name, 'label' => User::roleLabel($name)])
                ->push(['value' => '__user', 'label' => User::USER_LABEL]),
            'rows' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'initials' => $user->initials,
                'photo_url' => $user->profile_photo_url,
                'email' => $user->email,
                'microsoft_email' => $user->microsoft_email,
                'microsoft_linked' => filled($user->microsoft_id),
                'employee_code' => $user->employee_code,
                'job_title' => $user->job_title,
                'department' => $user->department?->name,
                'role' => $user->primary_role,
                'role_label' => User::roleLabel($user->primary_role),
                'status' => $user->trashed() ? 'DELETED' : ($user->isActive() ? 'ACTIVE' : 'INACTIVE'),
                'last_login' => $user->last_login?->locale('id')->translatedFormat('d M Y H:i'),
                'is_super_admin' => $user->isSuperAdmin(),
                'is_self' => $user->is(auth()->user()),
                'edit_url' => $user->trashed() ? null : route('backend.users.edit', $user),
                'delete_url' => $user->trashed() ? null : route('backend.users.destroy', $user),
                'restore_url' => $user->trashed() ? route('backend.users.restore', $user->id) : null,
            ])->values(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new User(['status' => 'ACTIVE']));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateUser($request);

        $user = new User;
        $user->forceFill($this->attributes($validated) + ['email_verified_at' => now()]);
        // Login utama lewat akun Microsoft; tanpa password diisi, password acak (login darurat tidak dapat dipakai)
        $user->password = $validated['password'] ?? Str::random(40);
        $user->save();
        $user->syncRoles(array_filter([$validated['role'] ?? null]));

        return redirect()->route('backend.users.index')->with('success', "User {$user->name} berhasil ditambahkan.");
    }

    public function edit(User $user): View
    {
        return $this->form($user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $this->validateUser($request, $user);

        $attributes = $this->attributes($validated);
        if ($user->isSuperAdmin()) {
            // Akun Super Admin: role, status, dan jabatan dikunci
            $attributes['status'] = 'ACTIVE';
            $attributes['job_title'] = User::SUPER_ADMIN_JOB_TITLE;
        }

        $user->forceFill($attributes);
        // Akun Microsoft diganti: ikatan ke akun Entra lama dilepas, diikat ulang saat login berikutnya
        if ($user->isDirty('microsoft_email')) {
            $user->microsoft_id = null;
        }
        if (filled($validated['password'] ?? null)) {
            $user->password = $validated['password'];
        }
        $user->save();

        if (! $user->isSuperAdmin()) {
            $user->syncRoles(array_filter([$validated['role'] ?? null]));
        }

        // Akun yang dinonaktifkan langsung keluar dari seluruh sesi login
        if (! $user->isActive()) {
            $this->endSessions($user);
        }

        return redirect()->route('backend.users.index')->with('success', "User {$user->name} diperbarui.");
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->isSuperAdmin()) {
            return redirect()->route('backend.users.index')->with('error', 'Akun Super Admin tidak dapat dihapus.');
        }

        $user->delete();
        $this->endSessions($user);

        return redirect()->route('backend.users.index')->with('success', "User {$user->name} dihapus. Data audit yang pernah disusunnya tetap tersimpan, dan akun dapat dipulihkan.");
    }

    public function restore(int $user): RedirectResponse
    {
        $user = User::onlyTrashed()->findOrFail($user);
        $user->restore();

        return redirect()->route('backend.users.index')->with('success', "User {$user->name} dipulihkan.");
    }

    private function form(User $user): View
    {
        return view('backend.users.form', [
            'user' => $user,
            'roles' => ['' => User::USER_LABEL.' (peran ditetapkan per audit)']
                + collect(self::assignableRoles())->mapWithKeys(fn ($name) => [$name => User::roleLabel($name)])->all(),
            'departments' => Department::options($user->department_id, ['id', 'name', 'code', 'status']),
            'internalAuditId' => Department::internalAuditId(),
        ]);
    }

    /**
     * Jenis akun yang dapat diberikan lewat Manajemen User: Penanggungjawab (daftar Penanggungjawab) dan Administrator.
     * Tanpa role = User biasa (Penyelia, Ketua Tim, Anggota Tim ditetapkan per audit). Super Admin hanya satu akun.
     */
    public static function assignableRoles(): array
    {
        foreach ([User::PENANGGUNGJAWAB_ROLE, User::ADMIN_ROLE] as $role) {
            Role::findOrCreate($role);
        }

        return [User::PENANGGUNGJAWAB_ROLE, User::ADMIN_ROLE];
    }

    private function validateUser(Request $request, ?User $user = null): array
    {
        $lockedRole = $user?->isSuperAdmin();

        // Administrator hanya dari Internal Audit Group
        $department = ['nullable', Department::selectableRule($user?->department_id)];
        if (! $lockedRole && $request->input('role') === User::ADMIN_ROLE) {
            $department = ['required', Rule::in([Department::internalAuditId()])];
        }

        return $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'microsoft_email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'microsoft_email')->ignore($user?->id)],
            'employee_code' => ['nullable', 'string', 'max:50', Rule::unique('users', 'employee_code')->ignore($user?->id)->whereNull('deleted_at')],
            'phone' => ['nullable', 'string', 'max:20'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'department_id' => $department,
            'role' => ['nullable', Rule::in(self::assignableRoles())],
            'status' => ['required', Rule::in(array_keys(User::STATUSES))],
            'riksus_access' => ['nullable', 'boolean'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ], [
            'first_name.required' => 'Nama depan wajib diisi.',
            'department_id.required' => 'Administrator wajib berada di Group Divisi Internal Audit Group.',
            'department_id.in' => 'Administrator hanya dapat berada di Group Divisi Internal Audit Group.',
            'email.unique' => 'Email sudah dipakai user lain.',
            'microsoft_email.required' => 'Akun Microsoft wajib diisi.',
            'microsoft_email.unique' => 'Akun Microsoft sudah dipakai user lain.',
            'employee_code.unique' => 'Nomor pegawai sudah dipakai user lain.',
            'role.in' => 'Jenis akun tidak valid. Super Admin hanya untuk satu akun.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);
    }

    private function attributes(array $validated): array
    {
        return [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? '',
            'email' => $validated['email'],
            'microsoft_email' => $validated['microsoft_email'],
            'employee_code' => $validated['employee_code'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'job_title' => $validated['job_title'] ?? null,
            'department_id' => $validated['department_id'] ?? null,
            'status' => $validated['status'],
        ] + (Portal::ready() ? [
            // Akses portal Audit Khusus (Riksus); kolom tersedia setelah migration Riksus dijalankan
            'riksus_access' => (bool) ($validated['riksus_access'] ?? false),
        ] : []);
    }

    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
