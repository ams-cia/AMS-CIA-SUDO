<?php

namespace App\Support\Risk;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskLevel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Filter bersama daftar, ekspor, dan dashboard Risk Assessment.
 * Nilai di luar pilihan yang sah diabaikan, bukan menghasilkan error.
 */
class RiskFilters
{
    /**
     * @return array{q: string, year: ?int, department: int|string|null, level: ?string, status: ?string, category: ?string}
     */
    public static function from(Request $request): array
    {
        $year = (string) $request->query('year');
        $department = (string) $request->query('department');
        $pick = fn (string $key, array $options) => in_array($request->query($key), $options, true) ? $request->query($key) : null;

        return [
            'q' => trim((string) $request->query('q')),
            'year' => ctype_digit($year) ? (int) $year : null,
            'department' => $department === RiskStatistics::NO_DIVISION ? $department : (ctype_digit($department) ? (int) $department : null),
            'level' => $pick('level', RiskLevel::names()),
            'status' => $pick('status', RiskAssessment::STATUSES),
            'category' => $pick('category', RiskAssessment::CATEGORIES),
        ];
    }

    /**
     * Pilihan untuk dropdown filter, sesuai data yang boleh dilihat user.
     *
     * @return array{years: array<int, int>, departments: Collection, levels: array<int, string>, statuses: array<int, string>, categories: array<int, string>}
     */
    public static function options(User $user): array
    {
        $scope = RiskAccess::scopedDepartmentId($user);

        return [
            'years' => RiskAssessment::query()->visibleTo($user)->whereNotNull('year')->distinct()->orderByDesc('year')->pluck('year')->all(),
            'departments' => Department::query()->ordered()
                ->when($scope !== null, fn ($query) => $query->whereKey($scope))
                ->get(['id', 'name', 'code']),
            'levels' => RiskLevel::names(),
            'statuses' => RiskAssessment::STATUSES,
            'categories' => RiskAssessment::CATEGORIES,
        ];
    }

    /**
     * Filter yang sedang aktif, tanpa nilai kosong (untuk membawa filter antar halaman).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function active(array $filters): array
    {
        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }
}
