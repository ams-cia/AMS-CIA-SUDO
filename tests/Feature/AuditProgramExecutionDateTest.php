<?php

namespace Tests\Feature;

use App\Models\AuditProcedure;
use App\Models\Spt;
use App\Models\WorkCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tanggal Pelaksanaan Audit Program: PKPT 90 / Desk Audit 30 hari kerja dari mulai SPT, sesuai Kalender Kerja. */
class AuditProgramExecutionDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_execution_counts_work_days_per_spt_type_and_skips_holidays(): void
    {
        WorkCalendar::generateYear(2026);
        WorkCalendar::syncNationalHolidays(2026);

        // Desk Audit: 30 hari kerja dari Senin 2 Feb 2026 (melewati Imlek 16–17 Feb)
        $desk = new Spt(['tipe_spt' => 'DA-002SPT', 'tanggal_mulai' => '2026-02-02']);
        $execution = AuditProcedure::defaultExecution($desk);
        $this->assertSame([30, '2026-02-02'], [$execution['work_days'], $execution['start']->toDateString()]);
        $this->assertSame(30, WorkCalendar::query()->whereBetween('date', ['2026-02-02', $execution['end']->toDateString()])->where('status', WorkCalendar::WORKING)->count());
        $this->assertTrue($execution['end']->isWeekday());

        // PKPT: 90 hari kerja
        $pkpt = AuditProcedure::defaultExecution(new Spt(['tipe_spt' => 'DA-001SPT', 'tanggal_mulai' => '2026-02-02']));
        $this->assertSame(90, WorkCalendar::query()->whereBetween('date', ['2026-02-02', $pkpt['end']->toDateString()])->where('status', WorkCalendar::WORKING)->count());
        $this->assertTrue($pkpt['end']->greaterThan($execution['end']));

        // Tahun tanpa Kalender Kerja: tanggal selesai kosong dengan peringatan
        $old = AuditProcedure::defaultExecution(new Spt(['tipe_spt' => 'DA-002SPT', 'tanggal_mulai' => '2010-03-01']));
        $this->assertNull($old['end']);
        $this->assertNotNull($old['warning']);
    }
}
