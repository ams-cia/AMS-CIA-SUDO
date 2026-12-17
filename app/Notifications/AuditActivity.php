<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\AuditAccess;
use App\Support\Portal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/**
 * Notifikasi aktivitas audit (SPT, PKA, temuan, tindak lanjut, LHP) yang
 * disimpan di tabel notifications dan ditampilkan di lonceng header.
 */
class AuditActivity extends Notification
{
    use Queueable;

    /**
     * Tampilan per kategori: label chip, ikon Font Awesome, dan warna.
     */
    public const CATEGORIES = [
        'spt' => ['label' => 'SPT', 'icon' => 'fa-file-signature', 'tone' => 'emerald'],
        'pka' => ['label' => 'Audit Program', 'icon' => 'fa-list-check', 'tone' => 'blue'],
        'finding' => ['label' => 'Temuan', 'icon' => 'fa-magnifying-glass-chart', 'tone' => 'amber'],
        'followup' => ['label' => 'Tindak Lanjut', 'icon' => 'fa-rotate-right', 'tone' => 'purple'],
        'lhp' => ['label' => 'LHP', 'icon' => 'fa-chart-pie', 'tone' => 'rose'],
        'engagement' => ['label' => 'Engagement', 'icon' => 'fa-handshake', 'tone' => 'blue'],
        'wp' => ['label' => 'Kertas Kerja Pemeriksaan', 'icon' => 'fa-folder-open', 'tone' => 'purple'],
        'system' => ['label' => 'Sistem', 'icon' => 'fa-bell', 'tone' => 'gray'],
    ];

    public ?string $url;

    public function __construct(
        public string $category,
        public string $title,
        public string $message,
        ?string $url = null,
        public bool $important = false,
    ) {
        // Simpan sebagai path relatif agar link tetap valid di host/port mana pun
        $this->url = $url ? static::relativeUrl($url) : null;
    }

    /**
     * Ubah URL absolut menjadi path relatif terhadap root aplikasi
     * (aman untuk instalasi di subfolder, mis. localhost/ams/public).
     */
    public static function relativeUrl(string $url): string
    {
        $root = rtrim(url('/'), '/');

        if (str_starts_with($url, $root)) {
            return '/'.ltrim(substr($url, strlen($root)), '/');
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);

        return '/'.ltrim($path, '/').($query ? "?{$query}" : '');
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'important' => $this->important,
            'actor' => auth()->user()?->name,
            // Portal asal (Audit Reguler / Audit Khusus-Riksus): notifikasi hanya tampil di portalnya
            'portal' => Portal::forNew(),
        ];
    }

    /**
     * Kirim ke penerima (user / koleksi user / null), tanpa duplikat dan
     * tanpa mengirim ke user yang melakukan aksi.
     */
    public function sendTo(mixed ...$recipients): void
    {
        $users = collect($recipients)
            ->flatten()
            ->filter(fn ($user) => $user instanceof User)
            ->unique('id')
            ->reject(fn (User $user) => $user->id === auth()->id())
            ->values();
        // Judul & isi dokumen audit tidak dikirim kepada yang namanya tidak ada di SPT
        $users = AuditAccess::recipients($users, $this->url);

        if ($users->isEmpty()) {
            return;
        }

        NotificationFacade::send($users, $this);

        // Email hanya untuk notifikasi SPT dan notifikasi penting, kepada user yang mengaktifkan
        // "Notifikasi Email". Gagal kirim email tidak boleh menggagalkan aksi user.
        $mailRecipients = $this->qualifiesForEmail()
            ? $users->filter(fn (User $user) => filled($user->email) && $user->preferenceSettings()['email_notifications'])
            : collect();

        if ($mailRecipients->isNotEmpty()) {
            try {
                NotificationFacade::sendNow($mailRecipients, $this, ['mail']);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    /** Notifikasi yang dikirim juga lewat email: seluruh notifikasi SPT dan notifikasi bertanda penting. */
    public function qualifiesForEmail(): bool
    {
        return $this->category === 'spt' || $this->important;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $category = self::CATEGORIES[$this->category]['label'] ?? self::CATEGORIES['system']['label'];

        $mail = (new MailMessage)
            ->subject("[AMS] {$category}: {$this->title}")
            ->greeting('Yth. '.($notifiable->name ?? 'Bapak/Ibu').',')
            ->line($this->title)
            ->line($this->message);

        if ($this->url) {
            $mail->action('Buka di AMS', url($this->url));
        }

        return $mail->line('Email ini dikirim otomatis oleh Audit Management System. Notifikasi email dapat dimatikan di menu Pengaturan System & Tampilan.');
    }

    /**
     * Daftar notifikasi siap tampil; notifikasi dokumen audit yang SPT-nya (kini) tidak mencantumkan user disamarkan.
     *
     * @param  iterable<DatabaseNotification>  $notifications
     * @return Collection<int, array<string, mixed>>
     */
    public static function presentAll(iterable $notifications, User $user): Collection
    {
        $notifications = collect($notifications);
        $hidden = AuditAccess::hiddenUrls($notifications->map(fn ($notification) => $notification->data['url'] ?? null), $user);

        return $notifications->map(fn (DatabaseNotification $notification) => in_array($notification->data['url'] ?? null, $hidden, true)
            ? ['title' => 'Dokumen audit terbatas', 'message' => 'Nama Anda tidak ada di SPT dokumen ini.', 'actor' => null] + static::present($notification)
            : static::present($notification))->values();
    }

    /**
     * Bentuk data yang dipakai dropdown header, feed JSON, dan halaman notifikasi.
     *
     * @return array<string, mixed>
     */
    public static function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;
        $category = self::CATEGORIES[$data['category'] ?? 'system'] ?? self::CATEGORIES['system'];

        return [
            'id' => $notification->id,
            'category' => $data['category'] ?? 'system',
            'label' => $category['label'],
            'icon' => $category['icon'],
            'tone' => $category['tone'],
            'title' => $data['title'] ?? 'Notifikasi',
            'message' => $data['message'] ?? '',
            'actor' => $data['actor'] ?? null,
            'important' => (bool) ($data['important'] ?? false),
            'read' => $notification->read_at !== null,
            'time' => $notification->created_at?->locale('id')->diffForHumans(),
            'created_at' => $notification->created_at?->toIso8601String(),
            'open_url' => route('notifications.open', $notification->id),
            'read_url' => route('notifications.read', $notification->id),
        ];
    }
}
