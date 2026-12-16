<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkCalendar;
use App\Services\WorkDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NationalHolidayTest extends TestCase
{
    use RefreshDatabase;

    public function test_holiday_data_matches_skb_counts_and_is_consistent(): void
    {
        $data = WorkCalendar::nationalHolidayData();

        // SKB 3 Menteri: 2026 = 17 libur nasional + 8 cuti bersama, 2027 = 18 + 8
        $this->assertCount(17, $data[2026]['holidays']);
        $this->assertCount(8, $data[2026]['joint_leave']);
        $this->assertCount(18, $data[2027]['holidays']);
        $this->assertCount(8, $data[2027]['joint_leave']);

        foreach ($data as $year => $entry) {
            $dates = array_column(array_merge($entry['holidays'], $entry['joint_leave']), 0);
            $this->assertSame(count($dates), count(array_unique($dates)), "Tanggal ganda di {$year}");

            foreach ($dates as $date) {
                $this->assertSame($year, CarbonImmutable::parse($date)->year, "{$date} bukan tahun {$year}");
            }
        }
    }

    public function test_sync_applies_official_holidays_without_touching_other_dates(): void
    {
        WorkCalendar::generateYear(2026);
        WorkCalendar::whereDate('date', '2026-10-15')->update(['status' => 'COMPANY_HOLIDAY', 'description' => 'HUT Citilink']);

        $result = WorkCalendar::syncNationalHolidays(2026);

        $this->assertSame(25, $result['total']);
        $this->assertSame(25, WorkCalendar::where('year', 2026)->where('status', 'HOLIDAY')->count());
        $this->assertSame('Cuti Bersama Kelahiran Yesus Kristus (Natal)', WorkCalendar::whereDate('date', '2026-12-24')->value('description'));
        $this->assertSame('COMPANY_HOLIDAY', WorkCalendar::whereDate('date', '2026-10-15')->value('status'));

        // Tahun tanpa data SKB
        $this->assertNull(WorkCalendar::syncNationalHolidays(2035));
    }

    public function test_sync_creates_calendar_when_missing_and_command_works(): void
    {
        $this->artisan('calendar:sync-holidays', ['year' => ['2027']])->assertSuccessful();

        $this->assertSame(365, WorkCalendar::where('year', 2027)->count());
        $this->assertSame(26, WorkCalendar::where('year', 2027)->where('status', 'HOLIDAY')->count());
    }

    /**
     * Contoh dari pengguna: 23 Sep 2026 + 90 hari kerja. Pola Senin–Jumat saja = 26 Jan 2027,
     * tetapi ada 4 libur di hari kerja (24 & 25 Des 2026, 1 & 5 Jan 2027) sehingga = 1 Feb 2027.
     */
    public function test_ninety_work_days_from_23_september_2026_ends_on_1_february_2027(): void
    {
        WorkCalendar::syncNationalHolidays(2026);
        WorkCalendar::syncNationalHolidays(2027);

        $result = app(WorkDayCalculator::class)->calculate('2026-09-23', 90);

        $this->assertSame('2027-02-01', $result['end_date']->toDateString());

        $holidays = array_values(array_filter($result['skipped'], fn ($d) => $d['status'] === 'HOLIDAY'));
        $this->assertSame(
            ['2026-12-24', '2026-12-25', '2027-01-01', '2027-01-05'],
            array_map(fn ($d) => $d['date']->toDateString(), $holidays)
        );

        $countedBy26Jan = collect($result['details'])
            ->filter(fn ($d) => $d['date']->lte(CarbonImmutable::parse('2027-01-26')))
            ->whereNotNull('counter')
            ->count();
        $this->assertSame(86, $countedBy26Jan);
    }

    public function test_only_admin_can_sync_from_calendar_page(): void
    {
        WorkCalendar::generateYear(2026);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('calendar.sync-holidays'), ['year' => 2026])->assertForbidden();
        $this->actingAs($user)->get(route('calendar.index', ['year' => 2026]))->assertDontSee('Sinkronkan Libur Nasional');

        Role::findOrCreate('Admin');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $this->actingAs($admin)->get(route('calendar.index', ['year' => 2026]))
            ->assertSee('Sinkronkan Libur Nasional')
            ->assertSee('SKB Menteri Agama No. 1497/2025');

        $this->actingAs($admin)->post(route('calendar.sync-holidays'), ['year' => 2026])
            ->assertRedirect(route('calendar.index', ['year' => 2026]))
            ->assertSessionHas('status');
        $this->assertSame('HOLIDAY', WorkCalendar::whereDate('date', '2026-12-25')->value('status'));

        // Admin tetap bisa mengubah hasil sinkronisasi, mis. menjadikan cuti bersama sebagai hari kerja
        $day = WorkCalendar::whereDate('date', '2026-12-24')->first();
        $this->actingAs($admin)->put(route('calendar.update', $day), ['status' => 'WORKING', 'description' => 'Masuk kerja (kebijakan perusahaan)']);
        $this->assertSame('WORKING', $day->fresh()->status);

        $this->actingAs($admin)->post(route('calendar.sync-holidays'), ['year' => 2035])->assertSessionHasErrors('year');
    }

    public function test_calendar_menu_sits_before_notifications_in_alat_kerja(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('calendar.index'))->assertOk()->getContent();

        $this->assertGreaterThan(strpos($html, '>Alat Kerja<'), strpos($html, '<span class="sb-label">Kalender Kerja'));
        $this->assertGreaterThan(strpos($html, '<span class="sb-label">Kalender Kerja'), strpos($html, '<span class="sb-label">Notifications'));
    }
}
