<?php

namespace App\Support\Risk;

use App\Models\RiskAssessment;
use App\Models\User;

/**
 * Hak akses modul Risk Assessment berdasarkan role (config/risk.php).
 * User dengan beberapa role mendapat gabungan kemampuan seluruh kelompoknya.
 */
class RiskAccess
{
    public const ABILITIES = ['view', 'create', 'edit', 'delete', 'import', 'template', 'export', 'dashboard', 'audit_trail', 'settings'];

    /**
     * Kelompok akses yang cocok dengan role user.
     *
     * @return array<string, array{roles: array<int, string>, abilities: array<int, string>, own_division_only: bool}>
     */
    public static function groupsFor(User $user): array
    {
        $roles = $user->getRoleNames()->all();

        // Role '*' berlaku untuk seluruh user login
        return array_filter(
            config('risk.access', []),
            fn (array $group) => in_array('*', $group['roles'], true) || array_intersect($group['roles'], $roles) !== []
        );
    }

    public static function can(?User $user, string $ability): bool
    {
        if (! $user) {
            return false;
        }

        foreach (static::groupsFor($user) as $group) {
            if (in_array($ability, $group['abilities'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Batas divisi user: null = boleh melihat semua divisi;
     * angka = hanya divisi tersebut (0 bila user belum punya unit kerja, sehingga tidak ada data yang cocok).
     */
    public static function scopedDepartmentId(User $user): ?int
    {
        $groups = static::groupsFor($user);

        foreach ($groups as $group) {
            if (! $group['own_division_only']) {
                return null;
            }
        }

        return (int) $user->department_id;
    }

    /** Boleh melakukan $ability terhadap risiko tertentu (memperhitungkan batas divisi). */
    public static function canOn(?User $user, string $ability, RiskAssessment $risk): bool
    {
        if (! static::can($user, $ability)) {
            return false;
        }

        $scope = static::scopedDepartmentId($user);

        return $scope === null || $scope === (int) $risk->department_id;
    }
}
