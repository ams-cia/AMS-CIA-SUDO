<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\OrganizationStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationStructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_shows_job_title_without_role_badge(): void
    {
        Role::findOrCreate('Ketua Tim');
        $user = User::factory()->create([
            'first_name' => 'Agata Rangga', 'last_name' => 'Pamungkas', 'email' => 'agata.rangga@citilink.co.id', 'job_title' => 'Lead Auditor',
        ]);
        $user->assignRole('Ketua Tim');

        $this->seed(OrganizationStructureSeeder::class);

        $this->actingAs($user->fresh())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Division Head — Planning and Special Audit Division (DAP)')
            ->assertDontSee('Ketua Tim</span>', false);

        // Role (hak akses) tetap tidak berubah
        $this->assertTrue($user->fresh()->hasRole('Ketua Tim'));
    }

    public function test_seeder_only_updates_job_title(): void
    {
        $user = User::factory()->create(['email' => 'rudi.djusin@citilink.co.id', 'job_title' => 'VP Internal Audit', 'employee_code' => '300674']);

        $this->seed(OrganizationStructureSeeder::class);

        $user->refresh();
        $this->assertSame('Head / Group Head Internal Audit', $user->job_title);
        $this->assertSame('300674', $user->employee_code);
    }
}
