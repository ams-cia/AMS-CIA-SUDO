<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\Backend\BackendExports;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_opens_backend(): void
    {
        $pages = ['backend.dashboard', 'backend.users.index', 'backend.users.create', 'backend.departments.index', 'backend.roles.index'];

        // Administrator hanya memegang front end
        foreach ([User::factory()->create(), $this->admin()] as $user) {
            foreach ($pages as $page) {
                $this->actingAs($user)->get(route($page))->assertForbidden();
            }
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Backend Panel');
        }

        $superAdmin = $this->superAdmin();
        foreach ($pages as $page) {
            $this->actingAs($superAdmin)->get(route($page))->assertOk();
        }
        $this->actingAs($superAdmin)->get(route('backend.dashboard'))->assertSee('Dashboard Sistem')->assertSee('Manajemen User')->assertSee('Buka Front End');
        $this->actingAs($superAdmin)->get(route('dashboard'))->assertOk()->assertSee('Backend Panel');
    }

    public function test_super_admin_also_holds_front_end_control(): void
    {
        $superAdmin = $this->superAdmin();

        $this->assertTrue($superAdmin->isAdministrator());
        $this->assertTrue($superAdmin->can('manage-data'));
        $this->assertTrue($superAdmin->can('manage-system'));

        $administrator = $this->admin();
        $this->assertTrue($administrator->can('manage-data'));
        $this->assertFalse($administrator->can('manage-system'));
    }

    public function test_super_admin_creates_and_updates_users(): void
    {
        $superAdmin = $this->superAdmin();
        Role::findOrCreate('Admin');
        $unit = Department::where('code', 'JKTDAQG')->firstOrFail();

        // User biasa: tanpa role akun (peran audit ditetapkan per Annual Audit & SPT)
        $this->actingAs($superAdmin)->post(route('backend.users.store'), [
            'first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi@citilink.co.id', 'microsoft_email' => 'budi@citilink.co.id', 'employee_code' => '309999',
            'job_title' => 'Auditor', 'department_id' => $unit->id, 'role' => '', 'status' => 'ACTIVE',
            'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
        ])->assertSessionHasNoErrors()->assertRedirect(route('backend.users.index'));

        $user = User::where('email', 'budi@citilink.co.id')->firstOrFail();
        $this->assertCount(0, $user->roles);
        $this->assertSame($unit->id, $user->department_id);

        // Peran audit lama tidak dapat diberikan sebagai role akun
        Role::findOrCreate('Anggota Tim');
        $this->actingAs($superAdmin)->put(route('backend.users.update', $user), [
            'first_name' => 'Budi', 'email' => 'budi@citilink.co.id', 'microsoft_email' => 'budi@citilink.co.id', 'role' => 'Anggota Tim', 'status' => 'ACTIVE',
        ])->assertSessionHasErrors('role');

        // Masuk daftar Penanggungjawab
        $this->actingAs($superAdmin)->put(route('backend.users.update', $user), [
            'first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi@citilink.co.id', 'microsoft_email' => 'budi@citilink.co.id', 'role' => 'Penanggungjawab', 'status' => 'ACTIVE',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->isPenanggungjawab());

        $this->actingAs($superAdmin)->get(route('backend.users.index'))->assertOk()->assertSee('Budi Santoso');
        $this->actingAs($superAdmin)->get(route('backend.users.create'))->assertOk()->assertDontSee('Auditor Internal Audit');

        // Ganti role menjadi Administrator, password tetap bila dikosongkan
        $password = $user->password;
        $this->actingAs($superAdmin)->put(route('backend.users.update', $user), [
            'first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi@citilink.co.id', 'microsoft_email' => 'budi@citilink.co.id', 'role' => 'Admin', 'status' => 'ACTIVE',
            'department_id' => $unit->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('backend.users.index'));
        $user->refresh();
        $this->assertTrue($user->hasRole('Admin'));
        $this->assertFalse($user->hasRole('Penanggungjawab'));
        $this->assertSame($password, $user->password);
    }

    public function test_administrator_must_belong_to_internal_audit(): void
    {
        $superAdmin = $this->superAdmin();
        Role::findOrCreate('Admin');
        $internalAudit = Department::where('code', Department::INTERNAL_AUDIT_CODE)->firstOrFail();
        $otherUnit = Department::where('code', '!=', Department::INTERNAL_AUDIT_CODE)->firstOrFail();
        $data = ['first_name' => 'Admin', 'last_name' => 'Baru', 'email' => 'admin.baru@citilink.co.id', 'microsoft_email' => 'admin.baru@citilink.co.id', 'role' => 'Admin', 'status' => 'ACTIVE',
            'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'];

        foreach ([$otherUnit->id, null] as $departmentId) {
            $this->actingAs($superAdmin)->post(route('backend.users.store'), $data + ['department_id' => $departmentId])
                ->assertSessionHasErrors('department_id');
        }
        $this->assertDatabaseMissing('users', ['email' => 'admin.baru@citilink.co.id']);

        $this->actingAs($superAdmin)->post(route('backend.users.store'), $data + ['department_id' => $internalAudit->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($internalAudit->id, User::where('email', 'admin.baru@citilink.co.id')->value('department_id'));
    }

    public function test_administrator_manages_penanggungjawab_list_in_front_end(): void
    {
        $administrator = $this->admin();
        $user = User::factory()->create(['first_name' => 'Ilham', 'last_name' => 'Badiuzzaman']);

        // User biasa tidak dapat mengatur daftar Penanggungjawab
        $this->actingAs($user)->get(route('penanggungjawab.index'))->assertForbidden();
        $this->actingAs($user)->patch(route('penanggungjawab.update', $user), ['penanggungjawab' => 1])->assertForbidden();

        $this->actingAs($administrator)->get(route('penanggungjawab.index'))->assertOk()->assertSee('Daftar Penanggungjawab')->assertSee('Ilham Badiuzzaman');
        $this->actingAs($administrator)->patch(route('penanggungjawab.update', $user), ['penanggungjawab' => 1])->assertSessionHas('success');
        $this->assertTrue($user->fresh()->isPenanggungjawab());
        $this->assertSame([$user->id], User::penanggungjawabAccounts()->pluck('id')->all());

        $this->actingAs($administrator)->patch(route('penanggungjawab.update', $user), ['penanggungjawab' => 0])->assertSessionHas('success');
        $this->assertFalse($user->fresh()->isPenanggungjawab());

        // Akun Administrator / Super Admin tidak masuk daftar
        $this->actingAs($administrator)->patch(route('penanggungjawab.update', $administrator), ['penanggungjawab' => 1])->assertStatus(422);
    }

    public function test_super_admin_role_cannot_be_given_to_another_user(): void
    {
        $superAdmin = $this->superAdmin();
        $user = User::factory()->create();

        $this->actingAs($superAdmin)->put(route('backend.users.update', $user), [
            'first_name' => $user->first_name, 'email' => $user->email, 'microsoft_email' => $user->microsoft_email, 'role' => User::SUPER_ADMIN_ROLE, 'status' => 'ACTIVE',
        ])->assertSessionHasErrors('role');

        $this->assertFalse($user->fresh()->isSuperAdmin());
        $this->assertSame(1, User::role(User::SUPER_ADMIN_ROLE)->count());
    }

    public function test_super_admin_deletes_any_user_including_administrator_but_not_itself(): void
    {
        $superAdmin = $this->superAdmin();
        $administrator = $this->admin();

        $this->actingAs($superAdmin)->delete(route('backend.users.destroy', $administrator))->assertSessionHas('success');
        $this->assertSoftDeleted($administrator);

        $this->actingAs($superAdmin)->patch(route('backend.users.restore', $administrator->id))->assertSessionHas('success');
        $this->assertNotSoftDeleted($administrator);

        // Akun Super Admin tidak dapat dihapus, dari menu maupun dari kode
        $this->actingAs($superAdmin)->delete(route('backend.users.destroy', $superAdmin))->assertSessionHas('error');
        $this->assertNotSoftDeleted($superAdmin);
        $this->expectException(AuthorizationException::class);
        $superAdmin->delete();
    }

    public function test_administrator_can_be_deleted_from_its_own_profile_but_super_admin_cannot(): void
    {
        $administrator = $this->admin();
        $this->actingAs($administrator)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertSoftDeleted($administrator);

        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin)->delete('/profile', ['password' => 'password'])->assertForbidden();
    }

    public function test_super_admin_account_role_and_status_stay_locked(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->put(route('backend.users.update', $superAdmin), [
            'first_name' => 'Super', 'last_name' => 'Admin', 'email' => $superAdmin->email, 'microsoft_email' => $superAdmin->microsoft_email, 'job_title' => 'Auditor', 'status' => 'INACTIVE',
        ])->assertRedirect(route('backend.users.index'));

        $superAdmin->refresh();
        $this->assertTrue($superAdmin->isSuperAdmin());
        $this->assertTrue($superAdmin->isActive());
        $this->assertSame(User::SUPER_ADMIN_JOB_TITLE, $superAdmin->job_title);
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        config(['auth.password_login' => true]);
        $user = User::factory()->create(['status' => 'INACTIVE']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $user->update(['status' => 'ACTIVE']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login);
    }

    public function test_roles_page_lists_holders(): void
    {
        $superAdmin = $this->superAdmin(['first_name' => 'Super', 'last_name' => 'Admin']);
        $this->admin(['first_name' => 'Administrator', 'last_name' => '']);

        $this->actingAs($superAdmin)->get(route('backend.roles.index'))->assertOk()
            ->assertSeeInOrder(['Super Admin', 'Super Admin', 'Administrator', 'Administrator']);
    }

    public function test_super_admin_exports_backend_data_to_excel(): void
    {
        $superAdmin = $this->superAdmin(['first_name' => 'Super', 'last_name' => 'Admin']);
        User::factory()->create(['first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi@citilink.co.id']);

        // Hanya Super Admin; dataset tidak dikenal → 404
        foreach ([User::factory()->create(), $this->admin()] as $user) {
            $this->actingAs($user)->get(route('backend.export', 'users'))->assertForbidden();
        }
        $this->actingAs($superAdmin)->get(route('backend.export', 'tidak-ada'))->assertNotFound();

        // Setiap menu dapat diekspor (.xlsx), juga seluruhnya dalam satu file
        foreach ([...array_keys(BackendExports::DATASETS), 'all'] as $dataset) {
            $response = $this->actingAs($superAdmin)->get(route('backend.export', $dataset))->assertOk();
            $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'), $dataset);
        }

        // Isi file Manajemen User: kop, header kolom, dan data user
        $file = $this->actingAs($superAdmin)->get(route('backend.export', 'users'))->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($file)->getActiveSheet();
        $this->assertSame('PT Citilink Indonesia — Manajemen User', $sheet->getCell('A1')->getValue());
        $this->assertSame(['No', 'Nama', 'Email'], [$sheet->getCell('A4')->getValue(), $sheet->getCell('B4')->getValue(), $sheet->getCell('C4')->getValue()]);
        $this->assertContains('budi@citilink.co.id', array_column($sheet->toArray(), 2));

        // Tombol export tampil di halaman backend
        $this->actingAs($superAdmin)->get(route('backend.users.index'))->assertSee('data-backend-export="users"', false);
        $this->actingAs($superAdmin)->get(route('backend.departments.index'))->assertSee('data-backend-export="departments"', false);
        $this->actingAs($superAdmin)->get(route('backend.dashboard'))->assertSee('data-backend-export-panel', false)->assertSee(route('backend.export', 'all'));
    }
}
