<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pencatat audit trail ke tabel audit_logs: siapa, melakukan apa, pada data mana,
 * beserta nilai sebelum/sesudah. Aktivitas tanpa user login (seeder, artisan) tidak dicatat.
 */
class AuditTrail
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public static function record(string $action, ?Model $entity = null, array $changes = []): void
    {
        $userId = Auth::id();

        if (! $userId) {
            return;
        }

        AuditLog::create([
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'changes' => $changes ?: null,
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 500) ?: null,
            'timestamp' => now(),
        ]);
    }
}
