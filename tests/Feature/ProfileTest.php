<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->withSession([
                'profile_email_change_authorisation' => [
                    'user_id' => $user->id,
                    'email' => 'test@example.com',
                    'expires_at' => now()->addMinutes(10)->timestamp,
                ],
            ])
            ->patch('/profile', [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_change_is_not_saved_without_vp_otp_authorisation(): void
    {
        $user = User::factory()->create(['email' => 'lama@example.com']);

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => 'baru@example.com',
            ]);

        $response->assertSessionHasErrors('email')->assertRedirect('/profile');
        $this->assertSame('lama@example.com', $user->fresh()->email);
    }

    public function test_valid_vp_otp_authorises_only_the_requested_email_address(): void
    {
        $user = User::factory()->create(['email' => 'lama@example.com']);
        $otp = '123456';

        $this->actingAs($user)->withSession([
            'profile_email_change_otp' => [
                'user_id' => $user->id,
                'email' => 'baru@example.com',
                'hash' => Hash::make($otp),
                'expires_at' => now()->addMinutes(10)->timestamp,
                'attempts' => 0,
                'last_sent_at' => now()->timestamp,
            ],
        ])->postJson('/profile/email-change-otp/verify', ['otp' => $otp])
            ->assertOk()
            ->assertJsonPath('message', 'OTP valid. Perubahan email dapat disimpan.');

        $this->actingAs($user)
            ->patch('/profile', [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => 'email-lain@example.com',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNotNull($user->fresh()->deleted_at);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    private function superAdministrator(): User
    {
        return $this->superAdmin();
    }

    public function test_super_administrator_job_title_cannot_be_changed_or_cleared(): void
    {
        $admin = $this->superAdministrator();

        foreach (['Auditor', ''] as $submittedTitle) {
            $this->actingAs($admin)
                ->patch('/profile', [
                    'first_name' => 'Sistem',
                    'last_name' => 'Admin',
                    'email' => $admin->email,
                    'phone' => '0812-0000-0000',
                    'job_title' => $submittedTitle,
                ])
                ->assertSessionHasNoErrors();

            $admin->refresh();
            $this->assertSame(User::SUPER_ADMIN_JOB_TITLE, $admin->job_title);
        }

        // Data lain tetap dapat diperbarui.
        $this->assertSame('Sistem', $admin->first_name);
        $this->assertSame('0812-0000-0000', $admin->phone);
    }

    public function test_super_administrator_email_change_still_requires_vp_otp(): void
    {
        $admin = $this->superAdministrator();
        $originalEmail = $admin->email;

        $this->actingAs($admin)
            ->patchJson('/profile', [
                'first_name' => $admin->first_name,
                'email' => 'baru@example.com',
            ])
            ->assertStatus(422)
            ->assertJsonPath('requires_otp', true);

        $this->assertSame($originalEmail, $admin->fresh()->email);
    }

    public function test_super_administrator_profile_page_locks_job_title_and_hides_delete(): void
    {
        $admin = $this->superAdministrator();

        $this->actingAs($admin)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Jabatan Super Admin tidak dapat diubah.')
            ->assertSee('Akun Super Admin tidak dapat dihapus.')
            ->assertDontSee('confirm-user-deletion');
    }

    public function test_other_users_can_still_change_job_title(): void
    {
        $user = User::factory()->create(['job_title' => 'Auditor']);

        $this->actingAs($user)
            ->patch('/profile', [
                'first_name' => $user->first_name,
                'email' => $user->email,
                'job_title' => 'Lead Auditor',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Lead Auditor', $user->fresh()->job_title);
    }

    public function test_super_administrator_account_cannot_be_deleted_by_direct_request(): void
    {
        $admin = $this->superAdministrator();

        $this->actingAs($admin)
            ->delete('/profile', ['password' => 'password'])
            ->assertForbidden();

        $this->assertAuthenticatedAs($admin);
        $this->assertNull($admin->fresh()->deleted_at);
    }

    public function test_super_administrator_model_cannot_be_deleted_from_any_code_path(): void
    {
        $admin = $this->superAdministrator();

        foreach (['delete', 'forceDelete'] as $method) {
            try {
                $admin->{$method}();
                $this->fail("Super Administrator terhapus lewat {$method}().");
            } catch (AuthorizationException) {
                $this->assertNotNull(User::find($admin->id));
            }
        }
    }
}
