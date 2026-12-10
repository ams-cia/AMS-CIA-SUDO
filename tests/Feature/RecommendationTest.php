<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    use RefreshDatabase;

    private User $auditor;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-25 09:00:00');

        $this->auditor = User::factory()->create(['first_name' => 'Nikiyatul', 'last_name' => 'Adawiyah']);
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function finding(array $overrides = []): Finding
    {
        return Finding::create($overrides + [
            'nomor_dts' => 'DTS/2026/001',
            'title' => 'Duplikasi Pembayaran Vendor',
            'kondisi' => 'Terdapat pembayaran ganda.',
            'kriteria' => 'SOP Pembayaran.',
            'sebab' => 'Tidak ada kontrol duplikasi.',
            'akibat' => 'Kerugian keuangan.',
            'rekomendasi' => 'Implementasikan kontrol deteksi pembayaran ganda pada ERP.',
            'severity' => 'HIGH',
            'department_id' => $this->department->id,
            'status' => 'DTS_ISSUED',
            'target_selesai' => '2026-12-31',
            'created_by' => $this->auditor->id,
        ]);
    }

    private function recommendation(Finding $finding, array $overrides = []): Recommendation
    {
        return Recommendation::create($overrides + [
            'finding_id' => $finding->id,
            'recommendation' => 'Implementasikan kontrol deteksi pembayaran ganda.',
            'priority' => 'High',
            'pic' => 'Controller - Finance',
            'target_date' => '2026-12-31',
        ]);
    }

    public function test_codes_risk_and_overdue_status_are_derived(): void
    {
        $finding = $this->finding(['severity' => 'HIGH']);
        $first = $this->recommendation($finding);
        $late = $this->recommendation($finding, ['target_date' => '2026-09-01', 'status' => 'In Progress']);
        $closedLate = $this->recommendation($finding, ['target_date' => '2026-09-01', 'status' => 'Closed']);

        // Satu audit (temuan) = satu nomor REC-YYYY-NNN; rekomendasinya -01, -02, ...
        $this->assertSame('REC-2026-001-01', $first->rec_code);
        $this->assertSame('REC-2026-001-02', $late->rec_code);
        $this->assertSame('REC-2026-001-03', $closedLate->rec_code);
        $other = $this->recommendation($this->finding(['nomor_dts' => 'DTS/2026/002', 'title' => 'Temuan lain']));
        $this->assertSame('REC-2026-002-01', $other->rec_code);
        $this->assertSame('REC-2026-001', Recommendation::groupCode($late->rec_code));
        $this->assertSame('High', $first->risk_level);
        $this->assertSame('Open', $first->display_status);
        $this->assertSame('Overdue', $late->display_status);
        $this->assertSame('Closed', $closedLate->display_status);
    }

    public function test_index_shows_kpis_and_synced_rows(): void
    {
        $finding = $this->finding();
        $this->recommendation($finding, ['status' => 'Closed']);
        $this->recommendation($finding, ['target_date' => '2026-09-01']);

        $response = $this->actingAs($this->auditor)->get(route('recommendations.index'));

        $response->assertOk()
            ->assertSee('Implementation Rate')
            ->assertSee('50% closed')
            ->assertSee('Cari rekomendasi, finding, Group Divisi...')
            ->assertSee('Duplikasi Pembayaran Vendor')
            ->assertSee('Controller - Finance')
            ->assertSee('Overdue');

        $rows = $response->viewData('rows');
        $this->assertSame(['Closed', 'Overdue'], $rows->pluck('status')->all());
        $this->assertSame('DTS/2026/001', $rows[0]['finding_code']);
        $this->assertSame('Finance', $rows[0]['department']);
        $this->assertSame('High', $rows[0]['risk']);

        // Tampilan: kartu ringkasan, filter Group Divisi, kode divisi & sisa hari target
        $response->assertSee('data-rec-stats', false)->assertSee('Semua Group Divisi')->assertSee('Follow Up (MTL)');
        $this->assertSame(['Finance'], $response->viewData('divisions')->pluck('name')->all());
        $this->assertNull($rows[0]['days_left']); // Closed: tidak menghitung sisa hari
        $this->assertLessThan(0, $rows[1]['days_left']); // Overdue: lewat target
    }

    public function test_audit_page_lists_every_sub_recommendation(): void
    {
        $finding = $this->finding();
        $first = $this->recommendation($finding, ['recommendation' => '1. Perbaiki kontrol pembayaran.']);
        $this->recommendation($finding, ['recommendation' => '1. (usulan tambahan) Lakukan rekonsiliasi harian.']);
        $other = $this->recommendation($this->finding(['nomor_dts' => 'DTS/2026/002', 'title' => 'Temuan audit lain']));

        // Halaman utama: tombol "Lihat Rekomendasi" menuju detail seluruh rekomendasi audit
        $groups = $this->actingAs($this->auditor)->get(route('recommendations.index'))->assertOk()->viewData('groups');
        $this->assertSame(['REC-2026-001', 'REC-2026-002'], $groups->pluck('code')->sort()->values()->all());
        $this->assertContains(route('recommendations.audit', 'REC-2026-001'), $groups->pluck('url')->all());

        $this->actingAs($this->auditor)->get(route('recommendations.audit', 'REC-2026-001'))->assertOk()
            ->assertSeeInOrder(['REKOMENDASI AUDIT · REC-2026-001', 'REC-2026-001-01', 'Perbaiki kontrol pembayaran.', 'REC-2026-001-02', 'Lakukan rekonsiliasi harian.', 'Usulan tambahan'])
            ->assertSee(route('recommendations.show', $first))
            ->assertDontSee('Temuan audit lain');
        $this->actingAs($this->auditor)->get(route('recommendations.audit', 'REC-2026-009'))->assertNotFound();

        // Detail satu sub rekomendasi tetap hanya rekomendasi itu, dengan tautan ke seluruh rekomendasi auditnya
        $this->actingAs($this->auditor)->get(route('recommendations.show', $other))->assertOk()
            ->assertSee(route('recommendations.audit', 'REC-2026-002'))->assertDontSee('Perbaiki kontrol pembayaran.');
    }

    public function test_store_validates_and_creates_recommendation(): void
    {
        $finding = $this->finding();
        $admin = $this->admin();

        $this->actingAs($this->auditor)->get(route('recommendations.create', ['finding' => $finding->id]))->assertForbidden();
        $this->actingAs($admin)->get(route('recommendations.create', ['finding' => $finding->id]))
            ->assertOk()->assertSee('New Recommendation')->assertSee('REC-2026-001');

        $this->actingAs($admin)->post(route('recommendations.store'), [
            'finding_id' => $finding->id, 'recommendation' => 'X', 'priority' => 'Urgent', 'pic' => '', 'target_date' => '2026-10-10', 'status' => 'Open',
        ])->assertSessionHasErrors(['priority', 'pic']);

        $response = $this->actingAs($admin)->post(route('recommendations.store'), [
            'finding_id' => $finding->id,
            'recommendation' => 'Lakukan rekonsiliasi harian.',
            'priority' => 'High',
            'pic' => 'Head of Accounting',
            'target_date' => '2026-10-10',
            'status' => 'In Progress',
        ]);

        $recommendation = Recommendation::sole();
        $response->assertRedirect(route('recommendations.show', $recommendation));
        $this->assertSame('In Progress', $recommendation->status);
        $this->assertNotNull($recommendation->started_at);

        $this->actingAs($this->auditor)->get(route('recommendations.show', $recommendation))
            ->assertOk()->assertSee('Head of Accounting')->assertSee('DTS/2026/001')
            ->assertDontSee(route('recommendations.edit', $recommendation));
    }

    public function test_only_admin_edits_and_deletes_recommendation(): void
    {
        $finding = $this->finding();
        $first = $this->recommendation($finding);
        $second = $this->recommendation($finding);
        $admin = $this->admin();

        $this->actingAs($this->auditor)->get(route('recommendations.edit', $first))->assertForbidden();
        $this->actingAs($this->auditor)->delete(route('recommendations.destroy', $first))->assertForbidden();

        $this->actingAs($admin)->get(route('recommendations.show', $first))->assertSee(route('recommendations.edit', $first));
        $this->actingAs($admin)->get(route('recommendations.edit', $first))->assertOk();

        // Rekomendasi yang tersisa sudah Closed → temuan ikut Closed setelah yang lain dihapus
        $second->update(['status' => 'Closed']);
        $this->actingAs($admin)->delete(route('recommendations.destroy', $first))->assertRedirect(route('recommendations.index'));
        $this->assertModelMissing($first);
        $this->assertSame('CLOSED', $finding->fresh()->status);
    }

    public function test_closing_all_recommendations_closes_finding_and_reopen_reverts(): void
    {
        $finding = $this->finding();
        $first = $this->recommendation($finding);
        $second = $this->recommendation($finding);

        $this->actingAs($this->auditor)->patch(route('recommendations.status', $first), ['status' => 'Closed'])
            ->assertSessionHasErrors('note');

        $this->actingAs($this->auditor)->patch(route('recommendations.status', $first), ['status' => 'Closed', 'note' => 'Kontrol ERP sudah aktif.']);
        $this->assertSame('Closed', $first->fresh()->status);
        $this->assertSame($this->auditor->id, $first->fresh()->closed_by);
        $this->assertSame('DTS_ISSUED', $finding->fresh()->status);

        $this->actingAs($this->auditor)->patch(route('recommendations.status', $second), ['status' => 'In Progress']);
        $this->actingAs($this->auditor)->patch(route('recommendations.status', $second), ['status' => 'Closed', 'note' => 'Selesai.']);
        $this->assertSame('CLOSED', $finding->fresh()->status);

        $this->actingAs($this->auditor)->patch(route('recommendations.status', $second), ['status' => 'In Progress', 'note' => 'Bukti belum lengkap.']);
        $this->assertSame('In Progress', $second->fresh()->status);
        $this->assertSame('LHP_FINAL', $finding->fresh()->status);

        $this->actingAs($this->auditor)->patch(route('recommendations.status', $second), ['status' => 'Open'])
            ->assertSessionHasErrors('status');
    }

    public function test_follow_up_closing_finding_closes_recommendations(): void
    {
        $finding = $this->finding();
        $recommendation = $this->recommendation($finding);

        $this->actingAs($this->auditor)->patch(route('tindak-lanjut.update', $finding), ['status' => 'CLOSED']);

        $this->assertSame('Closed', $recommendation->fresh()->status);
    }
}
