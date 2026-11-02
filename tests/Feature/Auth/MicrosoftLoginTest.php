<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Manager\OAuth2\User as SocialiteUser;
use Tests\TestCase;

class MicrosoftLoginTest extends TestCase
{
    use RefreshDatabase;

    /** Akun Microsoft yang dikembalikan Entra ID setelah user login di halaman Microsoft. */
    private function fakeMicrosoftAccount(string $id, string $principal, ?string $mail = null): void
    {
        $account = (new SocialiteUser)
            ->setRaw(['id' => $id, 'userPrincipalName' => $principal, 'mail' => $mail])
            ->map(['id' => $id, 'email' => $principal, 'name' => 'Pengguna Microsoft']);

        Socialite::shouldReceive('driver->user')->andReturn($account);
    }

    public function test_login_page_offers_microsoft_and_hides_password_login_by_default(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in with Microsoft Account')
            ->assertSee(route('login.microsoft'), false)
            ->assertDontSee('name="password"', false);

        $this->post('/login', ['email' => 'a@b.c', 'password' => 'password'])->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/register')->assertNotFound();
    }

    public function test_password_login_form_appears_when_enabled(): void
    {
        config(['auth.password_login' => true]);

        $this->get('/login')->assertOk()->assertSee('Sign in with Microsoft Account')->assertSee('name="password"', false);
    }

    public function test_redirect_requires_app_registration(): void
    {
        config(['services.microsoft.client_id' => null, 'services.microsoft.client_secret' => null]);

        $this->get(route('login.microsoft'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['microsoft' => 'Login Microsoft belum dikonfigurasi. Hubungi Super Admin.']);
    }

    public function test_redirect_goes_to_microsoft_tenant(): void
    {
        config([
            'services.microsoft.client_id' => 'client-id',
            'services.microsoft.client_secret' => 'secret',
            'services.microsoft.tenant' => 'tenant-citilink',
        ]);

        $location = $this->get(route('login.microsoft'))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://login.microsoftonline.com/tenant-citilink/oauth2/v2.0/authorize', $location);
        $this->assertStringContainsString('client_id=client-id', $location);
    }

    public function test_registered_microsoft_account_logs_in_and_is_bound(): void
    {
        $user = User::factory()->create(['microsoft_email' => 'Budi.Santoso@citilink.co.id']);
        $this->assertSame('budi.santoso@citilink.co.id', $user->microsoft_email);

        $this->fakeMicrosoftAccount('entra-oid-1', 'BUDI.SANTOSO@citilink.co.id');

        $this->get(route('login.microsoft.callback'))->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('entra-oid-1', $user->fresh()->microsoft_id);
        $this->assertNotNull($user->fresh()->last_login);
    }

    public function test_account_matches_on_mail_when_principal_name_differs(): void
    {
        $user = User::factory()->create(['microsoft_email' => 'budi@citilink.co.id']);
        $this->fakeMicrosoftAccount('entra-oid-1', 'budi_citilink.co.id#EXT#@tenant.onmicrosoft.com', 'budi@citilink.co.id');

        $this->get(route('login.microsoft.callback'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_bound_account_still_logs_in_after_its_address_changes(): void
    {
        $user = User::factory()->create(['microsoft_email' => 'lama@citilink.co.id', 'microsoft_id' => 'entra-oid-1']);
        $this->fakeMicrosoftAccount('entra-oid-1', 'baru@citilink.co.id');

        $this->get(route('login.microsoft.callback'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_unregistered_account_is_rejected(): void
    {
        User::factory()->create(['microsoft_email' => 'budi@citilink.co.id']);
        $this->fakeMicrosoftAccount('entra-oid-9', 'orang.lain@citilink.co.id');

        $this->get(route('login.microsoft.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['microsoft' => 'Akun Microsoft orang.lain@citilink.co.id belum terdaftar di AMS. Hubungi Super Admin.']);

        $this->assertGuest();
    }

    public function test_account_bound_to_another_microsoft_identity_is_rejected(): void
    {
        User::factory()->create(['microsoft_email' => 'budi@citilink.co.id', 'microsoft_id' => 'entra-oid-1']);
        $this->fakeMicrosoftAccount('entra-oid-2', 'budi@citilink.co.id');

        $this->get(route('login.microsoft.callback'))->assertSessionHasErrors('microsoft');

        $this->assertGuest();
    }

    public function test_inactive_account_is_rejected(): void
    {
        $user = User::factory()->create(['microsoft_email' => 'budi@citilink.co.id', 'status' => 'INACTIVE']);
        $this->fakeMicrosoftAccount('entra-oid-1', 'budi@citilink.co.id');

        $this->get(route('login.microsoft.callback'))
            ->assertSessionHasErrors(['microsoft' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.']);

        $this->assertGuest();
        $this->assertNull($user->fresh()->microsoft_id);
    }

    public function test_cancelled_microsoft_login_returns_to_login_page(): void
    {
        $this->get(route('login.microsoft.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['microsoft' => 'Login Microsoft dibatalkan.']);
    }

    public function test_super_admin_sets_microsoft_account_and_changing_it_unbinds_the_old_one(): void
    {
        $superAdmin = $this->superAdmin();

        // User baru tanpa password: hanya login dengan akun Microsoft
        $this->actingAs($superAdmin)->post(route('backend.users.store'), [
            'first_name' => 'Budi', 'email' => 'budi@citilink.co.id', 'microsoft_email' => 'Budi@Citilink.co.id', 'status' => 'ACTIVE',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'budi@citilink.co.id')->firstOrFail();
        $this->assertSame('budi@citilink.co.id', $user->microsoft_email);

        $this->actingAs($superAdmin)->post(route('backend.users.store'), [
            'first_name' => 'Ganda', 'email' => 'ganda@citilink.co.id', 'microsoft_email' => 'budi@citilink.co.id', 'status' => 'ACTIVE',
        ])->assertSessionHasErrors(['microsoft_email' => 'Akun Microsoft sudah dipakai user lain.']);

        $user->forceFill(['microsoft_id' => 'entra-oid-1'])->save();

        $this->actingAs($superAdmin)->put(route('backend.users.update', $user), [
            'first_name' => 'Budi', 'email' => 'budi@citilink.co.id', 'microsoft_email' => 'budi.santoso@citilink.co.id', 'status' => 'ACTIVE',
        ])->assertSessionHasNoErrors();

        $this->assertSame('budi.santoso@citilink.co.id', $user->fresh()->microsoft_email);
        $this->assertNull($user->fresh()->microsoft_id);
    }
}
