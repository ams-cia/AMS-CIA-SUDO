<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\HasProfilePhoto;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasProfilePhoto, \Illuminate\Database\Eloquent\SoftDeletes, Notifiable, \Spatie\Permission\Traits\HasRoles;

    protected $guarded = [];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'certification_expiry_date' => 'date',
            'last_login' => 'datetime',
            'is_auditor' => 'boolean',
            'mfa_enabled' => 'boolean',
            'preferences' => 'array',
            'riksus_access' => 'boolean',
        ];
    }

    /** Pilihan tema pada Pengaturan System & Tampilan. */
    public const THEMES = ['light', 'dark', 'system'];

    /** Nilai bawaan preferensi akun (dipakai bila user belum pernah menyimpan pengaturan). */
    public const DEFAULT_PREFERENCES = [
        'theme' => 'light',
        'email_notifications' => true,
        'notification_sound' => true,
    ];

    /**
     * Preferensi akun lengkap: nilai tersimpan menimpa nilai bawaan.
     *
     * @return array{theme: string, email_notifications: bool, notification_sound: bool}
     */
    public function preferenceSettings(): array
    {
        $saved = array_intersect_key($this->preferences ?? [], self::DEFAULT_PREFERENCES);

        return [
            'theme' => in_array($saved['theme'] ?? null, self::THEMES, true) ? $saved['theme'] : self::DEFAULT_PREFERENCES['theme'],
            'email_notifications' => (bool) ($saved['email_notifications'] ?? self::DEFAULT_PREFERENCES['email_notifications']),
            'notification_sound' => (bool) ($saved['notification_sound'] ?? self::DEFAULT_PREFERENCES['notification_sound']),
        ];
    }

    /**
     * Super Admin: satu-satunya akun pemegang backend (manajemen user, divisi, role) sekaligus seluruh kontrol front end.
     * Administrator (role Admin): kontrol penuh front end (tambah, ubah, hapus data seluruh modul audit).
     */
    public const SUPER_ADMIN_ROLE = 'Super Admin';

    public const ADMIN_ROLE = 'Admin';

    /** Role dengan kontrol penuh front end (Gate manage-data); tidak masuk pilihan tim audit. */
    public const ADMIN_ROLES = [self::SUPER_ADMIN_ROLE, self::ADMIN_ROLE];

    /**
     * Daftar Penanggungjawab: user yang boleh membuat Annual Audit dan dipilih sebagai Penanggungjawab-nya
     * (diatur Super Admin & Administrator). Selain itu user tidak terikat role: Penyelia, Ketua Tim,
     * dan Anggota Tim ditetapkan per audit (Annual Audit → SPT).
     */
    public const PENANGGUNGJAWAB_ROLE = 'Penanggungjawab';

    /** Label akun tanpa role (peran ditetapkan per audit). */
    public const USER_LABEL = 'User';

    /** Jabatan yang dikunci pada akun Super Admin. */
    public const SUPER_ADMIN_JOB_TITLE = 'Super Administrator';

    /** Status akun pada Manajemen User; akun Nonaktif tidak dapat login. */
    public const STATUSES = ['ACTIVE' => 'Aktif', 'INACTIVE' => 'Nonaktif'];

    /** Akun Microsoft khusus Super Admin & Administrator (dibuat oleh IT di Entra ID). */
    public const SUPER_ADMIN_MICROSOFT_ACCOUNT = 'admin.da@citilink.co.id';

    public const ADMIN_MICROSOFT_ACCOUNT = 'admin.ams@citilink.co.id';

    /** Domain akun Microsoft dummy; ganti per user dengan akun Microsoft aslinya di Manajemen User. */
    public const DUMMY_MICROSOFT_DOMAIN = 'ams-dummy.onmicrosoft.com';

    protected static function booted(): void
    {
        // Proteksi backend: akun Super Admin tidak dapat dihapus lewat jalur mana pun,
        // termasuk request langsung ke URL/API atau menu manajemen user.
        static::deleting(function (User $user) {
            if ($user->isSuperAdmin()) {
                throw new AuthorizationException('Akun Super Admin tidak dapat dihapus.');
            }
        });
    }

    /** Akun Super Admin = akun dengan role Super Admin (bukan dari teks jabatan, yang bisa diketik user). */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::SUPER_ADMIN_ROLE);
    }

    /** Kontrol penuh front end: Administrator dan Super Admin. */
    public function isAdministrator(): bool
    {
        return $this->hasAnyRole(self::ADMIN_ROLES);
    }

    /** Termasuk daftar Penanggungjawab (boleh membuat Annual Audit & dipilih sebagai Penanggungjawab-nya). */
    public function isPenanggungjawab(): bool
    {
        return $this->hasRole(self::PENANGGUNGJAWAB_ROLE);
    }

    /** Daftar Penanggungjawab yang dapat dipilih pada Annual Audit. */
    public function scopePenanggungjawabAccounts(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', self::PENANGGUNGJAWAB_ROLE))
            ->where('status', 'ACTIVE')->orderBy('first_name')->orderBy('last_name');
    }

    /** User yang dapat ditugaskan pada audit (Penyelia, Ketua Tim, Anggota Tim): selain Super Admin & Administrator. */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('name', self::ADMIN_ROLES));
    }

    public function isActive(): bool
    {
        return ($this->status ?? 'ACTIVE') === 'ACTIVE';
    }

    /**
     * User untuk akun Microsoft yang baru login: dicocokkan lewat object ID Entra yang sudah terikat,
     * atau lewat userPrincipalName / mail yang terdaftar sebagai Akun Microsoft.
     */
    public static function findForMicrosoft(string $microsoftId, array $addresses): ?self
    {
        $addresses = array_values(array_filter(array_map(fn ($address) => Str::lower(trim((string) $address)), $addresses)));

        return static::where('microsoft_id', $microsoftId)->first()
            ?? ($addresses ? static::whereIn('microsoft_email', $addresses)->first() : null);
    }

    /** Akun Microsoft disimpan huruf kecil agar pencocokan saat login tidak bergantung huruf besar/kecil. */
    public function setMicrosoftEmailAttribute(?string $value): void
    {
        $this->attributes['microsoft_email'] = filled($value) ? Str::lower(trim($value)) : null;
    }

    /** Nama role untuk tampilan: role Admin tampil sebagai "Administrator", tanpa role sebagai "User". */
    public static function roleLabel(?string $role): string
    {
        return match ($role) {
            self::ADMIN_ROLE => 'Administrator',
            null, '' => self::USER_LABEL,
            default => $role,
        };
    }

    public function getNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /** Nama untuk dokumen SPT, mis. "Agata Rangga Pamungkas (301878)". */
    public function getFormattedNameAttribute(): string
    {
        return $this->employee_code ? "{$this->name} ({$this->employee_code})" : $this->name;
    }

    /**
     * Role Spatie utama user (dipakai untuk badge di header).
     */
    public function getPrimaryRoleAttribute(): ?string
    {
        return $this->getRoleNames()->first();
    }

    /**
     * Data akun yang dipakai header, sidebar, dan form pengaturan akun (Alpine store).
     *
     * @return array<string, mixed>
     */
    public function accountPayload(): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->job_title,
            'employee_code' => $this->employee_code,
            'role' => $this->primary_role,
            'initials' => $this->initials,
            'photo_url' => $this->profile_photo_url,
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /** Annual Audit tempat user ini menjadi Penanggungjawab. */
    public function auditPlansAsPenanggungjawab()
    {
        return $this->hasMany(AuditPlan::class, 'penanggungjawab_id');
    }
}
