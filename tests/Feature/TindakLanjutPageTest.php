<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Finding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Halaman Monitoring Tindak Lanjut (MTL): ringkasan per status, filter, dan status pemantauan yang benar. */
class TindakLanjutPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_page_summarises_statuses_and_does_not_mark_missing_target_as_overdue(): void
    {
        $department = Department::create(['name' => 'Information Technology Group', 'code' => 'JKTIX']);
        $make = fn (string $title, array $extra = []) => Finding::create($extra + [
            'department_id' => $department->id, 'title' => $title, 'kondisi' => 'k', 'rekomendasi' => 'Agar '.$title.' diperbaiki.',
            'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan',
        ]);
        $make('Tanpa Target');
        $make('Lewat Target', ['target_selesai' => today()->subDays(5)]);
        $make('Masih Berjalan', ['target_selesai' => today()->addDays(10)]);
        $make('Sudah Selesai', ['target_selesai' => today()->subDays(3), 'status' => 'CLOSED']);

        $response = $this->actingAs(User::factory()->create())->get(route('tindak-lanjut.index'))->assertOk()
            ->assertSee('data-mtl-stats', false)->assertSee('Tingkat Penyelesaian')->assertSee('Semua Group Divisi')
            ->assertSee('Belum ditetapkan')->assertSee('Lewat 5 hari')->assertSee('Sisa 10 hari');

        $this->assertSame(['Open' => 2, 'In Progress' => 0, 'Overdue' => 1, 'Closed' => 1], $response->viewData('counts')->all());
        $this->assertSame(['Information Technology Group'], $response->viewData('divisions')->pluck('name')->all());
        $response->assertSee('data-status="Open"', false)->assertSee('data-status="Overdue"', false)->assertSee('25%');
    }
}
