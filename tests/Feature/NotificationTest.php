<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Spt;
use App\Models\User;
use App\Notifications\AuditActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $user, bool $important = false, string $url = '/spt'): void
    {
        $user->notify(new AuditActivity('spt', 'Judul notifikasi', 'Isi pesan', $url, $important));
    }

    public function test_feed_returns_items_and_unread_count(): void
    {
        $user = User::factory()->create();
        $this->notify($user, important: true);
        $this->notify($user);
        $user->notifications()->first()->markAsRead();

        $this->actingAs($user)
            ->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(2, 'items')
            ->assertJsonStructure(['items' => [['id', 'label', 'icon', 'tone', 'title', 'message', 'important', 'read', 'time', 'open_url', 'read_url']]]);
    }

    public function test_single_notification_can_be_marked_as_read(): void
    {
        $user = User::factory()->create();
        $this->notify($user);
        $this->notify($user);
        $id = $user->notifications()->first()->id;

        $this->actingAs($user)
            ->postJson(route('notifications.read', $id))
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->assertNotNull($user->notifications()->find($id)->read_at);
    }

    public function test_all_notifications_can_be_marked_as_read(): void
    {
        $user = User::factory()->create();
        $this->notify($user);
        $this->notify($user);

        $this->actingAs($user)
            ->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_user_cannot_touch_another_users_notification(): void
    {
        $owner = User::factory()->create();
        $this->notify($owner);
        $id = $owner->notifications()->first()->id;

        $this->actingAs(User::factory()->create())
            ->postJson(route('notifications.read', $id))
            ->assertNotFound();

        $this->assertNull($owner->notifications()->find($id)->read_at);
    }

    public function test_open_marks_read_and_redirects_to_target(): void
    {
        $user = User::factory()->create();
        $this->notify($user, url: 'http://localhost/findings');
        $notification = $user->notifications()->first();

        $this->assertSame('/findings', $notification->data['url']);

        $this->actingAs($user)
            ->get(route('notifications.open', $notification->id))
            ->assertRedirect('/findings');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_notification_center_page_filters(): void
    {
        $user = User::factory()->create();
        $this->notify($user, important: true);
        $this->notify($user);
        $user->notifications()->latest()->first()->markAsRead();

        foreach (['all' => 2, 'unread' => 1, 'read' => 1, 'important' => 1] as $filter => $expected) {
            $response = $this->actingAs($user)->get(route('notifications.index', ['filter' => $filter]));
            $response->assertOk();
            $this->assertCount($expected, $response->viewData('items'), "Filter {$filter}");
        }
    }

    public function test_layout_renders_real_notification_data_and_center_link(): void
    {
        $user = User::factory()->create();
        $this->notify($user);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee(route('notifications.index'), false)
            ->assertSee('id="sidebarNotifBadge"', false)
            ->assertSee('Judul notifikasi');
    }

    public function test_creating_spt_notifies_penanggungjawab_but_not_the_creator(): void
    {
        $creator = $this->admin(); // SPT dibuat oleh Administrator
        $approver = User::factory()->create();
        $department = Department::create(['name' => 'Divisi A', 'code' => 'A']);

        $this->actingAs($creator)->post(route('spt.store'), [
            'audit_plan_id' => $this->annualAudit($creator)->id,
            'nomor_surat' => 'SPT/TEST/001',
            'perihal' => 'Audit Uji',
            'tanggal_surat' => now()->toDateString(),
            'lokasi' => 'Jakarta',
            'department_id' => $department->id,
            'penanggungjawab_id' => $approver->id,
            'penyelia_id' => $creator->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-',
        ])->assertRedirect(route('spt.index'));

        $this->assertSame(1, $approver->unreadNotifications()->count());
        $this->assertTrue($approver->notifications()->first()->data['important']);
        $this->assertSame(0, $creator->notifications()->count());

        // Setelah disetujui, pembuat SPT mendapat notifikasi
        $spt = Spt::first();
        $this->actingAs($approver)->post(route('spt.approve', $spt));

        $this->assertSame(1, $creator->notifications()->count());
    }
}
