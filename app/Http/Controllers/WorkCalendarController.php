<?php

namespace App\Http\Controllers;

use App\Models\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Modul Kalender Kerja: melihat kalender per tahun, generate tahun baru,
 * serta mengatur hari libur / status hari (khusus Admin).
 */
class WorkCalendarController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->query('year', now()->year);
        abort_unless($year >= 1901 && $year <= 2155, 404);

        $days = WorkCalendar::where('year', $year)->orderBy('date')->get();

        $months = [];
        foreach ($days->groupBy(fn (WorkCalendar $day) => $day->date->month) as $month => $monthDays) {
            $first = CarbonImmutable::create($year, $month, 1);
            $months[] = [
                'name' => $first->locale('id')->translatedFormat('F'),
                'offset' => $first->dayOfWeekIso - 1, // kolom pertama = Senin
                'days' => $monthDays,
            ];
        }

        $summary = array_fill_keys(array_keys(WorkCalendar::STATUSES), 0);
        foreach ($days as $day) {
            $summary[$day->status]++;
        }

        // Tanggal yang statusnya berbeda dari bawaan (hari libur, cuti bersama, hari kerja pengganti, dll.)
        $adjusted = $days->filter(
            fn (WorkCalendar $day) => $day->status !== WorkCalendar::defaultStatusFor(CarbonImmutable::parse($day->date))
        )->values();

        return view('calendar.index', [
            'year' => $year,
            'months' => $months,
            'summary' => $summary,
            'adjusted' => $adjusted,
            'hasCalendar' => $days->isNotEmpty(),
            'availableYears' => WorkCalendar::query()->distinct()->orderBy('year')->pluck('year'),
            'isAdmin' => $request->user()->isAdministrator(),
            'nationalHolidays' => WorkCalendar::nationalHolidaysFor($year),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:1901,2155'],
        ], [
            'year.required' => 'Tahun wajib diisi.',
            'year.between' => 'Tahun harus antara :min dan :max.',
        ]);

        $year = (int) $validated['year'];
        $result = WorkCalendar::generateYear($year);

        $message = $result['created'] > 0
            ? "Kalender kerja {$year} berhasil dibuat ({$result['created']} tanggal)."
            : "Kalender kerja {$year} sudah tersedia. Tidak ada tanggal yang diubah.";

        return redirect()->route('calendar.index', ['year' => $year])->with('status', $message);
    }

    /** Terapkan libur nasional & cuti bersama resmi (SKB 3 Menteri) ke kalender tahun tersebut. */
    public function syncHolidays(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:1901,2155']])['year'];

        $result = WorkCalendar::syncNationalHolidays($year);

        if (! $result) {
            return redirect()->route('calendar.index', ['year' => $year])->withErrors([
                'year' => "Data libur nasional {$year} belum tersedia di sistem. Tambahkan hari libur secara manual atau perbarui database/data/national_holidays.php sesuai SKB 3 Menteri.",
            ]);
        }

        return redirect()->route('calendar.index', ['year' => $year])->with('status',
            "Libur nasional & cuti bersama {$year} disinkronkan: {$result['total']} tanggal ({$result['on_workdays']} jatuh pada hari kerja). Sumber: {$result['source']}.");
    }

    /** Ubah status & keterangan satu tanggal. */
    public function update(Request $request, WorkCalendar $workCalendar): RedirectResponse
    {
        $validated = $this->validateDay($request);

        $workCalendar->update([
            'status' => $validated['status'],
            'description' => $validated['description'] ?: WorkCalendar::STATUSES[$validated['status']]['description'],
        ]);

        return $this->backToYear($workCalendar, "Status {$this->label($workCalendar)} diperbarui menjadi ".WorkCalendar::STATUSES[$validated['status']]['label'].'.');
    }

    /** Tambah hari libur berdasarkan tanggal. */
    public function storeHoliday(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'status' => ['required', Rule::in([WorkCalendar::HOLIDAY, WorkCalendar::COMPANY_HOLIDAY])],
            'description' => ['required', 'string', 'max:255'],
        ], [
            'date.required' => 'Tanggal wajib diisi.',
            'description.required' => 'Keterangan hari libur wajib diisi (mis. Hari Kemerdekaan).',
        ]);

        $day = WorkCalendar::whereDate('date', $validated['date'])->first();

        if (! $day) {
            $year = CarbonImmutable::parse($validated['date'])->year;

            return back()->withInput()->withErrors([
                'date' => "Kalender kerja untuk tahun {$year} belum tersedia. Silakan generate kalender terlebih dahulu.",
            ]);
        }

        $day->update(['status' => $validated['status'], 'description' => $validated['description']]);

        return $this->backToYear($day, "{$this->label($day)} ditetapkan sebagai {$validated['description']}.");
    }

    /** Kembalikan tanggal ke status bawaan (menghapus hari libur). */
    public function reset(WorkCalendar $workCalendar): RedirectResponse
    {
        $status = WorkCalendar::defaultStatusFor(CarbonImmutable::parse($workCalendar->date));

        $workCalendar->update([
            'status' => $status,
            'description' => WorkCalendar::STATUSES[$status]['description'],
        ]);

        return $this->backToYear($workCalendar, "{$this->label($workCalendar)} dikembalikan menjadi ".WorkCalendar::STATUSES[$status]['label'].'.');
    }

    private function validateDay(Request $request): array
    {
        return $request->validate([
            'status' => ['required', Rule::in(array_keys(WorkCalendar::STATUSES))],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function label(WorkCalendar $day): string
    {
        return $day->date->locale('id')->translatedFormat('l, d F Y');
    }

    private function backToYear(WorkCalendar $day, string $message): RedirectResponse
    {
        return redirect()->route('calendar.index', ['year' => $day->year])->with('status', $message);
    }
}
