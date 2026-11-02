<?php

namespace App\Http\Controllers;

use App\Models\WorkCalendar;
use App\Services\CalendarNotAvailableException;
use App\Services\WorkDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Modul Perhitungan Hari Kerja (form, hasil + detail, dan endpoint JSON untuk form SPT).
 */
class WorkDayController extends Controller
{
    public function __construct(private WorkDayCalculator $calculator) {}

    public function index(Request $request): View
    {
        // Mendukung tautan langsung, mis. /workdays?start=2026-10-01&days=90
        if ($request->filled('start')) {
            return $this->calculate($request);
        }

        return view('workdays.index', [
            'start' => now()->toDateString(),
            'days' => 90,
        ]);
    }

    public function calculate(Request $request): View
    {
        $validated = $this->validateInput($request);

        try {
            $result = $this->calculator->calculate($validated['start'], (int) $validated['days']);
        } catch (CalendarNotAvailableException $e) {
            return view('workdays.index', [
                'start' => $validated['start'],
                'days' => (int) $validated['days'],
                'calendarError' => $e->getMessage(),
                'missingYear' => $e->year,
            ]);
        }

        return view('workdays.result', [
            'start' => $validated['start'],
            'days' => (int) $validated['days'],
            'result' => $result,
        ]);
    }

    /** Dipakai form SPT: hitung tanggal selesai saat tanggal mulai dipilih. */
    public function endDate(Request $request): JsonResponse
    {
        $validated = $this->validateInput($request);

        try {
            $result = $this->calculator->calculate($validated['start'], (int) $validated['days']);
        } catch (CalendarNotAvailableException $e) {
            return response()->json(['message' => $e->getMessage(), 'missing_year' => $e->year], 422);
        }

        $holidays = array_values(array_filter(
            $result['skipped'],
            fn ($day) => in_array($day['status'], [WorkCalendar::HOLIDAY, WorkCalendar::COMPANY_HOLIDAY], true)
        ));

        return response()->json([
            'start_date' => $result['start_date']->toDateString(),
            'end_date' => $result['end_date']->toDateString(),
            'end_date_display' => $result['end_date']->locale('id')->translatedFormat('l, d F Y'),
            'work_days' => $result['work_days'],
            'calendar_days' => $result['calendar_days'],
            'weekend_count' => $result['summary'][WorkCalendar::WEEKEND],
            'holiday_count' => count($holidays),
            'holidays' => array_map(fn ($day) => [
                'date' => $day['date']->toDateString(),
                'label' => $day['date']->locale('id')->translatedFormat('d M Y'),
                'description' => $day['description'],
            ], $holidays),
            'detail_url' => route('workdays.index', ['start' => $validated['start'], 'days' => $validated['days']]),
        ]);
    }

    /** Jumlah hari kerja antara tanggal mulai & tanggal selesai yang diubah manual. */
    public function count(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
        ], [
            'end.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        try {
            $counts = $this->calculator->countBetween($validated['start'], $validated['end']);
        } catch (CalendarNotAvailableException $e) {
            return response()->json(['message' => $e->getMessage(), 'missing_year' => $e->year], 422);
        }

        return response()->json($counts + [
            'end_date' => CarbonImmutable::parse($validated['end'])->toDateString(),
            'end_date_display' => CarbonImmutable::parse($validated['end'])->locale('id')->translatedFormat('l, d F Y'),
        ]);
    }

    private function validateInput(Request $request): array
    {
        return $request->validate([
            'start' => ['required', 'date'],
            'days' => ['required', 'integer', 'min:1', 'max:'.WorkDayCalculator::MAX_WORK_DAYS],
        ], [
            'start.required' => 'Tanggal mulai wajib diisi.',
            'start.date' => 'Tanggal mulai tidak valid.',
            'days.required' => 'Jumlah hari kerja wajib diisi.',
            'days.integer' => 'Jumlah hari kerja harus berupa angka.',
            'days.min' => 'Jumlah hari kerja minimal :min.',
            'days.max' => 'Jumlah hari kerja maksimal :max.',
        ]);
    }
}
