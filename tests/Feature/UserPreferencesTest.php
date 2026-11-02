<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AuditActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_apply_until_user_saves_settings(): void
    {
        $user = User::factory()->create();

        $this->assertSame(['theme' => 'light', 'email_notifications' => true, 'notification_sound' => true], $user->preferenceSettings());

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-theme="light"', false)
            ->assertSee('Pengaturan System & Tampilan', false)
            ->assertSee('id="settingsEmailNotifications"', false)
            ->assertSee('id="settingsNotificationSound"', false)
            ->assertSee('data-theme-option="system"', false)
            ->assertSee(json_encode(route('profile.preferences')), false) // alamat simpan tertanam di skrip pengaturan
            // Tombol Simpan tidak lagi hanya memunculkan pesan
            ->assertDontSee("alert('Pengaturan tampilan dan notifikasi berhasil disimpan!')", false);
    }

    public function test_settings_are_saved_per_account_and_applied_on_next_page(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->patchJson(route('profile.preferences'), [
            'theme' => 'dark', 'email_notifications' => false, 'notification_sound' => false,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Pengaturan berhasil disimpan.')
            ->assertJsonPath('preferences', ['theme' => 'dark', 'email_notifications' => false, 'notification_sound' => false]);

        $this->assertSame(['theme' => 'dark', 'email_notifications' => false, 'notification_sound' => false], $user->fresh()->preferenceSettings());

        // Halaman berikutnya langsung memakai tema tersimpan, dan jendela pengaturan memuat nilai tersimpan
        $this->actingAs($user)->get(route('dashboard'))
            ->assertSee('data-theme="dark"', false)
            ->assertSee('"theme":"dark","email_notifications":false,"notification_sound":false', false);

        // Tidak memengaruhi akun lain
        $this->assertSame('light', $other->fresh()->preferenceSettings()['theme']);
        $this->actingAs($other)->get(route('dashboard'))->assertSee('data-theme="light"', false);

        $this->actingAs($user)->patchJson(route('profile.preferences'), [
            'theme' => 'system', 'email_notifications' => true, 'notification_sound' => true,
        ])->assertOk();
        $this->assertSame('system', $user->fresh()->preferenceSettings()['theme']);
    }

    public function test_settings_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patchJson(route('profile.preferences'), ['theme' => 'ungu', 'email_notifications' => 'mungkin'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['theme', 'email_notifications', 'notification_sound']);

        $this->assertNull($user->fresh()->preferences);
        $this->patchJson(route('profile.preferences'), [])->assertStatus(422);
    }

    public function test_email_follows_the_notification_email_setting(): void
    {
        Notification::fake();

        $actor = User::factory()->create();
        $wantsEmail = User::factory()->create();
        $noEmail = User::factory()->create(['preferences' => ['email_notifications' => false]]);
        $this->actingAs($actor);

        $viaMail = fn (AuditActivity $notification, array $channels) => $channels === ['mail'];
        $viaDatabase = fn (AuditActivity $notification, array $channels) => $channels === ['database'];

        // Notifikasi SPT: semua mendapat notifikasi di aplikasi, email hanya untuk yang mengaktifkannya
        (new AuditActivity('spt', 'SPT menunggu persetujuan', 'Draft SPT siap direview.', route('spt.index')))->sendTo($wantsEmail, $noEmail, $actor);

        Notification::assertSentTo($wantsEmail, AuditActivity::class, $viaDatabase);
        Notification::assertSentTo($noEmail, AuditActivity::class, $viaDatabase);
        Notification::assertSentTo($wantsEmail, AuditActivity::class, $viaMail);
        Notification::assertNotSentTo($noEmail, AuditActivity::class, $viaMail);
        Notification::assertNotSentTo($actor, AuditActivity::class); // pelaku aksi tidak dikirimi

        // Notifikasi biasa (bukan SPT, tidak penting) tidak dikirim lewat email
        Notification::fake();
        (new AuditActivity('wp', 'Kertas kerja diperbarui', 'KKP diubah.', route('working-papers.index')))->sendTo($wantsEmail);
        Notification::assertSentTo($wantsEmail, AuditActivity::class, $viaDatabase);
        Notification::assertNotSentTo($wantsEmail, AuditActivity::class, $viaMail);

        // Notifikasi penting (mis. temuan kritis) dikirim lewat email
        Notification::fake();
        (new AuditActivity('finding', 'Temuan Critical baru', 'Temuan kritis dicatat.', route('findings.index'), important: true))->sendTo($wantsEmail);
        Notification::assertSentTo($wantsEmail, AuditActivity::class, $viaMail);
    }

    public function test_email_content_links_back_to_the_application(): void
    {
        $user = User::factory()->create(['first_name' => 'Dian', 'last_name' => 'Permatasari']);

        $mail = (new AuditActivity('spt', 'SPT menunggu persetujuan', 'Draft SPT siap direview.', route('spt.index')))->toMail($user);

        $this->assertSame('[AMS] SPT: SPT menunggu persetujuan', $mail->subject);
        $this->assertSame('Yth. Dian Permatasari,', $mail->greeting);
        $this->assertContains('Draft SPT siap direview.', $mail->introLines);
        $this->assertSame(route('spt.index'), $mail->actionUrl);
    }
}
