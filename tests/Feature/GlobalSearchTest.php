<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private function seedAuditData(User $user): void
    {
        $department = Department::create(['name' => 'Divisi Keuangan Kilat', 'code' => 'KLT']);

        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/ST-KILAT/2026',
            'perihal' => 'Audit Kilat Operasional',
            'tanggal_surat' => now(),
            'lokasi' => 'Jakarta',
            'department_id' => $department->id,
            'penanggungjawab_id' => $user->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ]);

        AuditPlan::create(['nomor_pkpt' => 'AP-KILAT-001', 'title' => 'Rencana Kilat', 'scope_description' => 'Lingkup', 'division_id' => $department->id]);
        $engagement = AuditEngagement::create(['title' => 'Engagement Kilat', 'department_id' => $department->id, 'lead_auditor_id' => $user->id, 'start_date' => '2026-01-05', 'end_date' => '2026-05-15', 'current_stage' => 'Audit Program']);
        AuditProcedure::create(['audit_engagement_id' => $engagement->id, 'area' => 'Prosedur Kilat', 'objective' => 'Tujuan', 'method' => 'Substantive Testing', 'sample_type' => 'Population', 'auditor_id' => $user->id, 'procedure_code' => 'APR-2026-001', 'working_paper_code' => 'KKP-2026-001']);
        Finding::create(['title' => 'Temuan Kilat', 'nomor_dts' => 'DTS/KILAT/001', 'department_id' => $department->id, 'spt_id' => $spt->id, 'severity' => 'HIGH']);
        Lhp::create(['nomor_lhp' => 'LHP/KILAT/001', 'tanggal_lhp' => now(), 'spt_id' => $spt->id, 'judul_lhp' => 'LHP Kilat']);
    }

    public function test_search_returns_results_from_every_module(): void
    {
        Role::create(['name' => 'Admin']);
        $user = User::factory()->create();
        $user->assignRole('Admin');
        $this->seedAuditData($user);

        $response = $this->actingAs($user)->getJson(route('search', ['q' => 'kilat']));

        $response->assertOk();
        $keys = collect($response->json('groups'))->pluck('key')->all();

        foreach (['spt', 'plan', 'pka', 'finding', 'lhp', 'department'] as $key) {
            $this->assertContains($key, $keys, "Grup {$key} tidak muncul di hasil pencarian");
        }
    }

    public function test_search_matches_related_person_name_and_multiple_words(): void
    {
        $user = User::factory()->create(['first_name' => 'Nikiyatul', 'last_name' => 'Adawiyah']);
        $this->seedAuditData($user);

        $this->actingAs($user)
            ->getJson(route('search', ['q' => 'nikiyatu']))
            ->assertOk()
            ->assertJsonFragment(['key' => 'spt'])
            ->assertJsonFragment(['key' => 'engagement'])
            ->assertJsonFragment(['key' => 'pka']);

        $this->actingAs($user)
            ->getJson(route('search', ['q' => 'kilat operasional']))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Audit Kilat Operasional']);
    }

    public function test_department_results_are_admin_only(): void
    {
        $user = User::factory()->create();
        $this->seedAuditData($user);

        $keys = collect($this->actingAs($user)->getJson(route('search', ['q' => 'kilat']))->json('groups'))->pluck('key');

        $this->assertNotContains('department', $keys);
    }

    public function test_empty_query_and_guest_are_handled(): void
    {
        $this->getJson(route('search', ['q' => 'x']))->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->getJson(route('search', ['q' => '']))
            ->assertOk()
            ->assertJsonPath('groups', []);
    }
}
