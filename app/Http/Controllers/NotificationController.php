<?php

namespace App\Http\Controllers;

use App\Notifications\AuditActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /** Jumlah notifikasi terbaru yang ditampilkan di dropdown header. */
    public const FEED_LIMIT = 10;

    /**
     * Pusat notifikasi (halaman penuh dengan filter & pagination).
     */
    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['unread', 'read', 'important'], true)
            ? $request->query('filter')
            : 'all';

        $user = $request->user();

        $notifications = $this->filtered($user, $filter)
            ->paginate(15)
            ->withQueryString();

        return view('notifications.index', [
            'filter' => $filter,
            'notifications' => $notifications,
            'items' => $notifications->getCollection()->map(fn ($n) => AuditActivity::present($n)),
            'unreadCount' => $user->unreadNotifications()->count(),
            'counts' => collect(['all', 'unread', 'read', 'important'])
                ->mapWithKeys(fn ($key) => [$key => $this->filtered($user, $key)->count()]),
        ]);
    }

    private function filtered($user, string $filter)
    {
        return $user->notifications()
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($filter === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when($filter === 'important', fn ($q) => $q->where('data->important', true));
    }

    /**
     * Data dropdown lonceng di header (dipanggil saat dropdown dibuka & polling).
     */
    public function feed(Request $request): JsonResponse
    {
        return response()->json(static::feedPayload($request->user()));
    }

    /**
     * Tandai dibaca lalu arahkan ke halaman terkait notifikasi.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        // Hanya path internal (hindari open redirect ke domain lain)
        return $url && preg_match('#^/(?![/\\\\])#', $url)
            ? redirect()->to($url)
            : redirect()->route('notifications.index');
    }

    public function markAsRead(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return $request->expectsJson()
            ? response()->json(['unread_count' => $request->user()->unreadNotifications()->count()])
            : back();
    }

    public function markAllAsRead(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['unread_count' => 0])
            : back()->with('status', 'Semua notifikasi telah ditandai sebagai dibaca.');
    }

    /**
     * @return array{unread_count: int, items: Collection<int, array<string, mixed>>}
     */
    public static function feedPayload($user): array
    {
        return [
            'unread_count' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()
                ->take(static::FEED_LIMIT)
                ->get()
                ->map(fn ($n) => AuditActivity::present($n)),
        ];
    }
}
