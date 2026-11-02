<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RiskLevel;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pengaturan modul Risk Assessment: master Risk Level dan audit trail.
 */
class RiskSettingController extends Controller
{
    /** Label aktivitas pada audit trail. */
    public const ACTIONS = [
        'risk.created' => 'Tambah data',
        'risk.updated' => 'Ubah data',
        'risk.deleted' => 'Hapus data',
        'risk.imported' => 'Import berhasil',
        'risk.import_failed' => 'Import gagal',
        'risk.import_cancelled' => 'Import dibatalkan',
        'risk.exported' => 'Export data',
        'risk.levels_updated' => 'Ubah Risk Level',
    ];

    public function auditTrail(Request $request): View
    {
        Gate::authorize('risk.audit_trail');

        $action = is_string($request->query('action')) && array_key_exists($request->query('action'), self::ACTIONS)
            ? $request->query('action')
            : null;

        return view('risk-assessments.audit-trail', [
            'logs' => AuditLog::query()->with('user')
                ->where('action', 'like', 'risk.%')
                ->when($action, fn ($query) => $query->where('action', $action))
                ->orderByDesc('timestamp')->orderByDesc('id')
                ->paginate((int) config('risk.per_page', 10))->withQueryString(),
            'action' => $action,
            'actions' => self::ACTIONS,
        ]);
    }

    public function levels(): View
    {
        Gate::authorize('risk.settings');

        return view('risk-assessments.levels', ['levels' => RiskLevel::ordered()]);
    }

    public function updateLevels(Request $request): RedirectResponse
    {
        Gate::authorize('risk.settings');

        $levels = RiskLevel::ordered();
        $max = RiskLevel::MAX_SCORE;

        $input = $request->validate([
            'levels' => ['required', 'array', 'size:'.$levels->count()],
            'levels.*.name' => ['required', 'string', 'max:30', 'distinct:ignore_case'],
            'levels.*.min_score' => ['required', 'integer', "between:1,{$max}"],
            'levels.*.max_score' => ['required', 'integer', "between:1,{$max}"],
        ], [
            'levels.*.name.required' => 'Nama level wajib diisi.',
            'levels.*.name.distinct' => 'Nama level tidak boleh sama.',
            'levels.*.min_score.required' => 'Skor minimum wajib diisi.',
            'levels.*.max_score.required' => 'Skor maksimum wajib diisi.',
            'levels.*.min_score.between' => "Skor harus berada antara 1–{$max}.",
            'levels.*.max_score.between' => "Skor harus berada antara 1–{$max}.",
        ])['levels'];

        abort_unless(array_diff($levels->modelKeys(), array_map('intval', array_keys($input))) === [], 422);

        // Rentang harus menutup skor 1–25 tanpa celah dan tanpa tumpang tindih
        $ranges = collect($input)->map(fn ($row) => [(int) $row['min_score'], (int) $row['max_score']])->sortBy(0)->values();
        $expected = 1;
        foreach ($ranges as [$min, $maxScore]) {
            if ($min !== $expected || $maxScore < $min) {
                throw ValidationException::withMessages([
                    'levels' => "Rentang skor harus berurutan dari 1 sampai {$max} tanpa celah dan tanpa tumpang tindih.",
                ]);
            }
            $expected = $maxScore + 1;
        }
        if ($expected !== $max + 1) {
            throw ValidationException::withMessages(['levels' => "Rentang skor harus mencakup seluruh skor 1 sampai {$max}."]);
        }

        $before = RiskLevel::map();

        DB::transaction(function () use ($levels, $input) {
            // Nama sementara lebih dulu agar pertukaran nama tidak melanggar aturan unik
            foreach ($levels as $level) {
                $level->update(['name' => 'tmp-'.$level->id]);
            }
            foreach ($levels as $level) {
                $level->update([
                    'name' => trim($input[$level->id]['name']),
                    'min_score' => (int) $input[$level->id]['min_score'],
                    'max_score' => (int) $input[$level->id]['max_score'],
                ]);
            }

            // Seluruh risiko (termasuk yang sudah dihapus) mengikuti matriks baru
            foreach ($levels as $level) {
                DB::table('risk_assessments')
                    ->whereBetween('risk_score', [$level->min_score, $level->max_score])
                    ->update(['risk_level' => $level->name]);
            }
        });

        AuditTrail::record('risk.levels_updated', null, ['before' => $before, 'after' => RiskLevel::map()]);

        return redirect()->route('risk-assessments.levels')
            ->with('status', 'Risk Level berhasil diperbarui. Level seluruh risiko sudah dihitung ulang.');
    }
}
