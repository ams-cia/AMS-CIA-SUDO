<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkCalendar;
use App\Services\CalendarNotAvailableException;
use App\Services\WorkDayCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function calculator(): WorkDayCalculator
    {
        return app(WorkDayCalculator::class);
    }

    private function setStatus(string $date, string $status, string $description = 'Libur'): void
    {
        WorkCalendar::whereDate('date', $date)->update(['status' => $status, 'description' => $description]);
    }

    /* ---------------- Generate kalender ---------------- */

    public function test_generate_year_creates_every_date_with_default_status(): void
    {
        $this->assertSame(['created' => 366, 'updated' => 0, 'skipped' => 0], WorkCalendar::generateYear(2028));

        $this->assertSame(366, WorkCalendar::where('year', 2028)->count());
        $this->assertSame('WEEKEND', WorkCalendar::whereDate('date', '2028-01-01')->value('status')); // Sabtu
        $this->assertSame('Senin', WorkCalendar::whereDate('date', '2028-01-03')->value('day_name'));
        $this->assertSame('WORKING', WorkCalendar::whereDate('date', '2028-01-03')->value('status'));
    }

    public function test_regenerating_keeps_holidays_unless_reset(): void
    {
        WorkCalendar::generateYear(2027);
        $this->setStatus('2027-08-17', WorkCalendar::HOLIDAY, 'Hari Kemerdekaan');

        $this->assertSame(365, WorkCalendar::generateYear(2027)['skipped']);
        $this->assertSame('HOLIDAY', WorkCalendar::whereDate('date', '2027-08-17')->value('status'));

        WorkCalendar::generateYear(2027, reset: true);
        $this->assertSame('WORKING', WorkCalendar::whereDate('date', '2027-08-17')->value('status'));
    }

    public function test_artisan_command_generates_calendar(): void
    {
        $this->artisan('calendar:generate', ['year' => ['2029']])->assertSuccessful();
        $this->assertSame(365, WorkCalendar::where('year', 2029)->count());

        $this->artisan('calendar:generate', ['year' => ['abc']])->assertFailed();
    }

    /* ---------------- Perhitungan hari kerja ---------------- */

    public function test_start_date_is_day_one_and_weekends_are_skipped(): void
    {
        WorkCalendar::generateYear(2026);

        $result = $this->calculator()->calculate('2026-10-01', 3);

        $this->assertSame('2026-10-05', $result['end_date']->toDateString());
        $this->assertSame([1, 2, null, null, 3], array_column($result['details'], 'counter'));
        $this->assertSame(['WORKING', 'WORKING', 'WEEKEND', 'WEEKEND', 'WORKING'], array_column($result['details'], 'status'));
    }

    public function test_holidays_are_skipped_and_manual_working_days_are_counted(): void
    {
        WorkCalendar::generateYear(2026);
        $this->setStatus('2026-10-02', WorkCalendar::HOLIDAY, 'Libur Nasional');
        $this->setStatus('2026-10-05', WorkCalendar::COMPANY_HOLIDAY, 'Libur Perusahaan');
        $this->setStatus('2026-10-03', WorkCalendar::WORKING, 'Hari kerja pengganti');

        $result = $this->calculator()->calculate('2026-10-01', 3);

        // 1 Okt (1), 2 Okt libur, 3 Okt Sabtu kerja pengganti (2), 4 Okt weekend, 5 Okt libur perusahaan, 6 Okt (3)
        $this->assertSame('2026-10-06', $result['end_date']->toDateString());
        $this->assertSame(1, $result['summary']['HOLIDAY']);
        $this->assertSame(1, $result['summary']['COMPANY_HOLIDAY']);
        $this->assertCount(3, $result['skipped']);
    }

    public function test_calculation_crosses_into_next_year(): void
    {
        WorkCalendar::generateYear(2026);
        WorkCalendar::generateYear(2027);

        $result = $this->calculator()->calculate('2026-10-01', 90);

        $this->assertSame('2027-02-03', $result['end_date']->toDateString());
        $this->assertSame(90, $result['summary']['WORKING']);
        $this->assertSame(90, end($result['details'])['counter']);
    }

    public function test_start_on_weekend_begins_counting_on_next_working_day(): void
    {
        WorkCalendar::generateYear(2026);

        $this->assertSame('2026-10-05', $this->calculator()->endDate('2026-10-03', 1)->toDateString());
    }

    public function test_missing_calendar_year_is_reported(): void
    {
        WorkCalendar::generateYear(2026);

        try {
            $this->calculator()->calculate('2026-12-01', 90);
            $this->fail('Seharusnya melempar CalendarNotAvailableException');
        } catch (CalendarNotAvailableException $e) {
            $this->assertSame(2027, $e->year);
            $this->assertStringContainsString('Kalender kerja untuk tahun 2027 belum tersedia', $e->getMessage());
        }
    }

    /* ---------------- Halaman & endpoint ---------------- */

    public function test_workday_pages_and_json_endpoint(): void
    {
        WorkCalendar::generateYear(2026);
        WorkCalendar::generateYear(2027);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('workdays.index'))->assertOk()->assertSee('HITUNG');

        $this->actingAs($user)->post(route('workdays.calculate'), ['start' => '2026-10-01', 'days' => 90])
            ->assertOk()
            ->assertSee('HASIL PERHITUNGAN')
            ->assertSee('03-02-2027');

        $this->actingAs($user)->getJson(route('workdays.end-date', ['start' => '2026-10-01', 'days' => 90]))
            ->assertOk()
            ->assertJsonPath('end_date', '2027-02-03')
            ->assertJsonPath('weekend_count', 36);

        $this->actingAs($user)->getJson(route('workdays.end-date', ['start' => '2027-11-01', 'days' => 90]))
            ->assertStatus(422)
            ->assertJsonPath('missing_year', 2028);

        $this->actingAs($user)->post(route('workdays.calculate'), ['start' => '', 'days' => 0])
            ->assertSessionHasErrors(['start', 'days']);
    }

    public function test_only_admin_can_manage_calendar(): void
    {
        WorkCalendar::generateYear(2026);
        $day = WorkCalendar::whereDate('date', '2026-08-17')->first();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('calendar.index', ['year' => 2026]))->assertOk()->assertSee('Kalender Kerja 2026');
        $this->actingAs($user)->put(route('calendar.update', $day), ['status' => 'HOLIDAY'])->assertForbidden();
        $this->actingAs($user)->post(route('calendar.generate'), ['year' => 2030])->assertForbidden();

        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('calendar.holidays.store'), ['date' => '2026-08-17', 'status' => 'HOLIDAY', 'description' => 'Hari Kemerdekaan'])
            ->assertRedirect(route('calendar.index', ['year' => 2026]));
        $this->assertSame('HOLIDAY', $day->fresh()->status);

        $this->actingAs($admin)->get(route('calendar.index', ['year' => 2026]))->assertSee('Hari Kemerdekaan');

        $this->actingAs($admin)->patch(route('calendar.reset', $day));
        $this->assertSame('WORKING', $day->fresh()->status);

        $this->actingAs($admin)
            ->post(route('calendar.holidays.store'), ['date' => '2031-01-01', 'status' => 'HOLIDAY', 'description' => 'Tahun Baru'])
            ->assertSessionHasErrors('date');

        $this->actingAs($admin)->post(route('calendar.generate'), ['year' => 2031]);
        $this->assertSame(365, WorkCalendar::where('year', 2031)->count());
    }

    /* ---------------- Integrasi SPT ---------------- */

    public function test_spt_end_date_defaults_to_90_work_days_from_start(): void
    {
        WorkCalendar::generateYear(2026);
        WorkCalendar::generateYear(2027);
        $this->setStatus('2026-12-25', WorkCalendar::HOLIDAY, 'Hari Raya Natal');

        $creator = $this->admin(); // SPT dibuat oleh Administrator
        $approver = User::factory()->create();
        $department = Department::create(['name' => 'Divisi A', 'code' => 'A']);

        foreach (['DA-001SPT', 'DA-002SPT', 'DA-003SPT'] as $i => $type) {
            $this->actingAs($creator)->post(route('spt.store'), [
                'audit_plan_id' => $this->annualAudit($creator)->id,
                'tipe_spt' => $type,
                'nomor_surat' => "SPT/TEST/{$i}",
                'perihal' => 'Audit Uji',
                'tanggal_surat' => '2026-10-01',
                'tanggal_mulai' => '2026-10-01',
                'tanggal_selesai' => '', // kosong → dihitung otomatis 90 hari kerja
                'lokasi' => 'Tangerang',
                'department_id' => $department->id,
                'penanggungjawab_id' => $approver->id,
                'penyelia_id' => $creator->id,
                'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
            ])->assertRedirect(route('spt.index'));

            // 90 hari kerja + libur Natal 25 Des -> mundur satu hari kerja dari 3 Feb 2027
            $this->assertSame('2027-02-04', Spt::where('tipe_spt', $type)->first()->tanggal_selesai->toDateString(), $type);
        }
    }

    public function test_spt_end_date_can_be_edited_and_work_days_counted(): void
    {
        WorkCalendar::generateYear(2026);
        WorkCalendar::generateYear(2027);
        $creator = $this->admin();

        $this->actingAs($creator)->post(route('spt.store'), [
            'audit_plan_id' => $this->annualAudit($creator, 'Special Audit')->id,
            'tipe_spt' => 'DA-003SPT', 'nomor_surat' => 'SPT/TEST/MANUAL', 'perihal' => 'Audit Khusus', 'tanggal_surat' => '2026-10-01',
            'tanggal_mulai' => '2026-10-01', 'tanggal_selesai' => '2027-04-30', 'lokasi' => 'Tangerang',
            'department_id' => Department::create(['name' => 'Divisi M', 'code' => 'M'])->id,
            'penanggungjawab_id' => User::factory()->create()->id, 'penyelia_id' => $creator->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ])->assertRedirect(route('spt.index'));
        $this->assertSame('2027-04-30', Spt::first()->tanggal_selesai->toDateString());

        // Jumlah hari kerja periode manual: 1–9 Okt 2026 = 7 hari kerja (weekend 3–4 Okt)
        $this->actingAs($creator)->getJson(route('workdays.count', ['start' => '2026-10-01', 'end' => '2026-10-09']))
            ->assertOk()->assertJsonPath('work_days', 7)->assertJsonPath('weekend_count', 2)->assertJsonPath('calendar_days', 9);
        $this->actingAs($creator)->getJson(route('workdays.count', ['start' => '2026-10-09', 'end' => '2026-10-01']))
            ->assertStatus(422);
    }

    public function test_spt_store_fails_when_calendar_missing(): void
    {
        $creator = $this->admin();

        $this->actingAs($creator)->post(route('spt.store'), [
            'nomor_surat' => 'SPT/TEST/X',
            'department_id' => Department::create(['name' => 'Divisi X', 'code' => 'X'])->id,
            'perihal' => 'Audit Uji',
            'tanggal_surat' => '2026-10-01',
            'tanggal_mulai' => '2026-10-01',
            'lokasi' => 'Tangerang',
            'penanggungjawab_id' => $creator->id,
            'penyelia_id' => $creator->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ])->assertSessionHasErrors('tanggal_mulai');

        $this->assertSame(0, Spt::count());
    }

    public function test_spt_create_form_shows_calculated_end_date(): void
    {
        $this->travelTo('2026-10-01 09:00:00');
        WorkCalendar::generateYear(2026);
        WorkCalendar::generateYear(2027);
        $user = $this->admin();

        foreach (['PKPT', 'Desk Audit', 'Special Audit'] as $type) {
            $this->actingAs($user)->get(route('spt.create', ['audit_plan' => $this->annualAudit($user, $type)->id]))
                ->assertOk()
                ->assertSee('2027-02-03')
                ->assertSee('mulai tanggal 01 Oktober 2026 sampai dengan tanggal 03 Februari 2027');
        }
    }
}
