<?php

namespace Tests\Feature;

use App\Support\Overdue;
use Carbon\Carbon;
use Tests\TestCase;

class OverdueLabelTest extends TestCase
{
    public function test_late_label_breaks_down_years_months_and_days(): void
    {
        $today = Carbon::parse('2026-12-08');

        $this->assertSame('Lewat 5 hari', Overdue::dueLabel(Carbon::parse('2026-12-03'), $today));
        $this->assertSame('Lewat 11 bulan 8 hari (342 hari)', Overdue::dueLabel(Carbon::parse('2025-12-31'), $today));
        $this->assertSame('Lewat 1 tahun (365 hari)', Overdue::dueLabel(Carbon::parse('2025-12-08'), $today));
        $this->assertSame('Lewat 2 tahun 1 bulan 3 hari (763 hari)', Overdue::dueLabel(Carbon::parse('2024-11-05'), $today));
        $this->assertSame('Jatuh tempo hari ini', Overdue::dueLabel(Carbon::parse('2026-12-08 15:00'), $today));
        $this->assertSame('Sisa 10 hari', Overdue::dueLabel(Carbon::parse('2026-12-18'), $today));
        $this->assertNull(Overdue::dueLabel(null, $today));
    }
}
