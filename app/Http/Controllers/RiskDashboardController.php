<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Support\Risk\RiskAccess;
use App\Support\Risk\RiskFilters;
use App\Support\Risk\RiskStatistics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RiskDashboardController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('risk.dashboard');

        $filters = RiskFilters::from($request);
        $rankBy = is_string($request->query('rank_by')) && array_key_exists($request->query('rank_by'), RiskStatistics::RANK_BY)
            ? $request->query('rank_by')
            : 'total_score';

        $risks = RiskAssessment::query()->with('department')->visibleTo($request->user())->filter($filters)->get();
        $ranking = RiskStatistics::ranking($risks, $rankBy);

        return view('risk-assessments.dashboard', [
            'filters' => $filters,
            'options' => RiskFilters::options($request->user()),
            'rankBy' => $rankBy,
            'rankOptions' => RiskStatistics::RANK_BY,
            'total' => $risks->count(),
            'levelCounts' => RiskStatistics::levelCounts($risks),
            'heatmap' => RiskStatistics::heatmap($risks),
            'ranking' => $ranking,
            'rankMax' => max(array_column($ranking, $rankBy) ?: [0]),
        ]);
    }

    /** Drill down: daftar risiko satu divisi, mengikuti filter dashboard yang sedang aktif. */
    public function division(Request $request, string $division): View
    {
        Gate::authorize('risk.dashboard');

        $department = null;
        if ($division !== RiskStatistics::NO_DIVISION) {
            abort_unless(ctype_digit($division), 404);
            $department = Department::withTrashed()->findOrFail((int) $division);

            $scope = RiskAccess::scopedDepartmentId($request->user());
            abort_unless($scope === null || $scope === $department->id, 403);
        }

        $filters = ['department' => $department?->id ?? RiskStatistics::NO_DIVISION] + RiskFilters::from($request);

        $risks = RiskAssessment::query()->with('department')->visibleTo($request->user())->filter($filters)
            ->orderByDesc('risk_score')->orderBy('risk_code')->get();

        return view('risk-assessments.division', [
            'department' => $department,
            'divisionName' => $department?->name ?? 'Belum ditetapkan',
            'risks' => $risks,
            'filters' => $filters,
            'total' => $risks->count(),
            'totalScore' => (int) $risks->sum('risk_score'),
            'average' => round((float) $risks->avg('risk_score'), 2),
            'levelCounts' => RiskStatistics::levelCounts($risks),
        ]);
    }
}
