<?php

namespace Tests\Feature;

use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SptDraftFromAuditPlanTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();

        WorkCalendar::syncNationalHolidays(2026);
        WorkCalendar::syncNationalHolidays(2027);
        $this->department = Department::create(['name' => 'Flight Operations', 'code' => 'FLT-OPS']);
        $this->lead = User::factory()->create(['first_name' => 'Agata Rangga', 'last_name' => 'Pamungkas']);
    }

    private function plan(string $type, array $overrides = []): AuditPlan
    {
        return AuditPlan::create($overrides + [
            'nomor_pkpt' => 'AP-2026-'.str_pad((string) (AuditPlan::count() + 1), 3, '0', STR_PAD_LEFT),
            'title' => 'Flight Operations Safety & Compliance Audit',
            'type' => $type,
            'division_id' => $this->department->id,
            'risk_level' => 'HIGH',
            'auditor_id' => $this->lead->id,
            'start_date' => '2026-09-23',
            'end_date' => '2027-02-01',
            'status' => 'Planned',
            'fiscal_year' => 2026,
        ]);
    }

    public function test_plan_type_maps_to_spt_form(): void
    {
        $this->assertSame('DA-001SPT', $this->plan('PKPT')->sptType());
        $this->assertSame('DA-002SPT', $this->plan('Desk Audit')->sptType());
        $this->assertSame('DA-003SPT', $this->plan('Special Audit')->sptType());
        // Tipe lama dari data sebelumnya dianggap rencana tahunan (PKPT)
        $this->assertSame('DA-001SPT', $this->plan('Operational')->sptType());
    }

    public function test_draft_form_is_prefilled_from_audit_plan_for_each_type(): void
    {
        $user = $this->admin(); // SPT dibuat oleh Administrator

        foreach (['PKPT' => ['DA-001SPT', 'JKTDZQG/ST-'], 'Desk Audit' => ['DA-002SPT', 'JKTDAQG/ATT-'], 'Special Audit' => ['DA-003SPT', 'JKTDZQG/ST-']] as $type => [$sptType, $nomor]) {
            $plan = $this->plan($type, ['penyelia_id' => $user->id]); // SPT dibuat oleh Penyelia Annual Audit

            $response = $this->actingAs($user)->get(route('spt.create', ['audit_plan' => $plan->id]));

            $response->assertOk()
                ->assertSee("Draft dari Annual Audit {$plan->nomor_pkpt}")
                ->assertSee('name="audit_plan_id" value="'.$plan->id.'"', false)
                ->assertSee('value="'.$sptType.'"', false)
                ->assertSee($nomor)
                ->assertSee('value="Flight Operations Safety &amp; Compliance Audit"', false)
                ->assertSee('<option value="'.$this->department->id.'" selected>', false)
                ->assertSee('2026-09-23')
                ->assertSee('2027-02-01')
                ->assertSee('Flight Operations Safety &amp; Compliance Audit pada Flight Operations', false);

            $this->assertSame($this->lead->id, $response->viewData('draft')['ketua_tim_id']);
        }
    }

    public function test_spt_created_from_draft_records_audit_plan(): void
    {
        $user = $this->admin();
        $plan = $this->plan('Desk Audit', ['penyelia_id' => $user->id]); // SPT dibuat oleh Penyelia Annual Audit

        $this->actingAs($user)->post(route('spt.store'), [
            'tipe_spt' => 'DA-002SPT',
            'audit_plan_id' => $plan->id,
            'nomor_surat' => 'CITILINK/JKTDAQG/ATT-001/2026',
            'perihal' => $plan->title,
            'tanggal_surat' => '2026-09-23',
            'tanggal_mulai' => '2026-09-23',
            'lokasi' => 'Tangerang',
            'department_id' => $this->department->id,
            'penanggungjawab_id' => $user->id,
            'penyelia_id' => $user->id,
            'ketua_tim_id' => $this->lead->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ])->assertRedirect(route('spt.index'));

        $spt = Spt::first();
        $this->assertSame($plan->id, $spt->audit_plan_id);
        $this->assertSame(1, $plan->spts()->count());
        $this->assertSame('2027-02-01', $spt->tanggal_selesai->toDateString());
    }

    public function test_unit_kerja_is_required_and_index_never_shows_location(): void
    {
        $user = $this->admin(); // SPT dibuat oleh Administrator

        $this->actingAs($user)->post(route('spt.store'), [
            'nomor_surat' => 'SPT/NO-DEPT', 'perihal' => 'x', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang',
            'penanggungjawab_id' => $user->id, 'penyelia_id' => $user->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ])->assertSessionHasErrors('department_id');

        // Data lama tanpa unit kerja tampil "Belum ditentukan", bukan lokasi
        Spt::create([
            'nomor_surat' => 'SPT/OLD', 'perihal' => 'Lama', 'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang',
            'penanggungjawab_id' => $user->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $this->plan('PKPT');

        $this->actingAs($user)->get(route('spt.index'))
            ->assertOk()
            ->assertSee('Belum ditentukan')
            ->assertDontSee('<td class="py-4 px-6">Tangerang</td>', false)
            ->assertSee('Add Draft Annual Audit')
            ->assertSee('Flight Operations Safety');
    }

    public function test_audit_plan_page_links_to_draft_and_old_generate_route_redirects(): void
    {
        $plan = $this->plan('Special Audit');
        $user = $this->admin(); // SPT dibuat oleh Administrator

        // Side panel detail tidak lagi memuat tautan Buat Draft SPT (draft dibuat dari halaman SPT)
        $this->actingAs($user)->getJson(route('audit-plans.show', $plan->id))
            ->assertOk()
            ->assertJsonMissingPath('plan.urls.spt_draft')
            ->assertJsonPath('plan.type_label', 'Special Audit');
        $this->actingAs($user)->get(route('audit-plans.index'))->assertDontSee('Buat Draft SPT');

        $this->actingAs($user)->post(route('audit-plans.generate-spt', $plan->id))
            ->assertRedirect(route('spt.create', ['audit_plan' => $plan->id]));
        $this->assertSame(0, Spt::count());
    }

    public function test_only_assigned_penyelia_creates_spt_from_annual_audit_once(): void
    {
        $penyelia = User::factory()->create(['first_name' => 'Agata Rangga', 'last_name' => 'Pamungkas']);
        $other = User::factory()->create();
        $admin = $this->admin();
        $plan = $this->plan('PKPT', ['penyelia_id' => $penyelia->id]);
        $unassigned = $this->plan('PKPT', ['title' => 'Rencana tanpa Penyelia']);
        $payload = [
            'tipe_spt' => 'DA-001SPT', 'nomor_surat' => 'CITILINK/JKTDZQG/ST-050/2026', 'perihal' => $plan->title,
            'tanggal_surat' => '2026-09-23', 'lokasi' => 'Tangerang', 'department_id' => $this->department->id,
            'penanggungjawab_id' => $this->lead->id, 'penyelia_id' => $penyelia->id, 'ketua_tim_id' => $this->lead->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ];

        // Tombol "Add Draft Annual Audit" tampil untuk semua role; tombol "Buat SPT Baru" sudah tidak ada
        foreach ([$other, $admin] as $user) {
            $this->actingAs($user)->get(route('spt.index'))->assertOk()
                ->assertSee('Add Draft Annual Audit')->assertSee('Flight Operations Safety')->assertDontSee('Buat SPT Baru');
        }

        // Bukan Penyelia Annual Audit (termasuk Administrator): tidak dapat membuat SPT dari Annual Audit itu
        foreach ([$other, $admin] as $user) {
            $this->actingAs($user)->get(route('spt.create', ['audit_plan' => $plan->id]))->assertForbidden();
            $this->actingAs($user)->post(route('spt.store'), ['audit_plan_id' => $plan->id] + $payload)->assertForbidden();
        }
        // Annual Audit yang Penyelianya belum ditetapkan: belum dapat dibuatkan SPT oleh siapa pun
        $this->actingAs($penyelia)->get(route('spt.create', ['audit_plan' => $unassigned->id]))->assertForbidden();
        $this->assertSame(0, Spt::count());

        // Penyelia yang ditetapkan: form terbuka (Penyelia SPT terisi dirinya) dan SPT tersimpan
        $form = $this->actingAs($penyelia)->get(route('spt.create', ['audit_plan' => $plan->id]))->assertOk()
            ->assertSee('name="audit_plan_id" value="'.$plan->id.'"', false);
        $this->assertSame($penyelia->id, $form->viewData('draft')['penyelia_id']);
        $this->actingAs($penyelia)->post(route('spt.store'), ['audit_plan_id' => $plan->id] + $payload)->assertRedirect(route('spt.index'));
        $spt = Spt::sole();
        $this->assertSame([$plan->id, $penyelia->id, 'REVIEW'], [$spt->audit_plan_id, $spt->created_by, $spt->status]);

        // Tidak ada SPT tanpa Annual Audit (siapa pun, termasuk Administrator); hapus tetap Administrator
        foreach ([$penyelia, $admin] as $user) {
            $this->actingAs($user)->get(route('spt.create', ['type' => 'DA-001SPT']))->assertRedirect(route('spt.index'))->assertSessionHas('error');
            $this->actingAs($user)->post(route('spt.store'), ['nomor_surat' => 'CITILINK/JKTDZQG/ST-051/2026'] + $payload)->assertSessionHasErrors('audit_plan_id');
        }
        // Penyelia Annual Audit dapat mengubah SPT-nya selama masih REVIEW; pihak lain tidak
        $this->actingAs($penyelia)->get(route('spt.edit', $spt))->assertOk();
        $this->actingAs($other)->get(route('spt.edit', $spt))->assertForbidden();
        $this->actingAs($penyelia)->delete(route('spt.destroy', $spt))->assertForbidden();

        // Sudah memiliki SPT: terkunci, Penyelia pun tidak dapat membuat SPT kedua
        $plan->update(['status' => 'In Progress']);
        $this->actingAs($penyelia)->get(route('spt.index'))->assertOk()->assertSee('SPT sudah dibuat');
        $this->actingAs($penyelia)->get(route('spt.create', ['audit_plan' => $plan->id]))
            ->assertRedirect(route('spt.index'))->assertSessionHas('error');
        $this->actingAs($penyelia)->post(route('spt.store'), ['audit_plan_id' => $plan->id, 'nomor_surat' => 'CITILINK/JKTDZQG/ST-052/2026'] + $payload)
            ->assertRedirect(route('spt.index'))->assertSessionHas('error');
        $this->assertSame(1, Spt::count());

        // Hanya Planned & In Progress yang masuk daftar pilihan
        foreach (['Draft', 'Proposed', 'Approved', 'Completed', 'Cancelled'] as $status) {
            $this->plan('PKPT', ['title' => "Rencana {$status}", 'status' => $status]);
        }
        $listed = $this->actingAs($other)->get(route('spt.index'))->viewData('auditPlans');
        $this->assertEqualsCanonicalizing([$plan->id, $unassigned->id], $listed->pluck('id')->all());
    }
}
