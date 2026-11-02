<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Riwayat perubahan master data dari audit trail (tabel audit_logs): siapa, kapan (WIB), field yang berubah
 * (sebelum → sesudah), dan catatannya. Dipakai Group Divisi dan Direktorat.
 *
 * Model pemakai mendefinisikan historyFields() (field => label) dan historyActions() (aksi audit trail => label);
 * nilai tampilan per field dapat disesuaikan lewat historyValue().
 */
trait HasChangeHistory
{
    /** Zona waktu tampilan riwayat (data tersimpan dalam UTC). */
    public const HISTORY_TIMEZONE = 'Asia/Jakarta';

    /** @return array<string, string> field => label tampilan */
    abstract public static function historyFields(): array;

    /** @return array<string, string> aksi audit trail => label riwayat */
    abstract public static function historyActions(): array;

    /** Nilai field untuk riwayat (dapat diubah ke teks yang mudah dibaca). */
    protected function historyValue(string $field): mixed
    {
        return $this->{$field};
    }

    /** Audit trail data ini, terbaru di atas. */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'entity_id')
            ->where('entity_type', class_basename(static::class))
            ->whereIn('action', array_keys(static::historyActions()))
            ->orderByDesc('timestamp')->orderByDesc('id');
    }

    /** @return array<string, mixed> nilai seluruh field riwayat saat ini */
    public function historySnapshot(): array
    {
        return collect(array_keys(static::historyFields()))
            ->mapWithKeys(fn (string $field) => [$field => $this->historyValue($field)])
            ->all();
    }

    /**
     * Field yang berbeda antara dua snapshot: [field => [before, after]].
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{before: mixed, after: mixed}>
     */
    public static function historyDiff(array $before, array $after): array
    {
        return collect($after)
            ->filter(fn ($value, string $field) => (string) $value !== (string) ($before[$field] ?? ''))
            ->map(fn ($value, string $field) => ['before' => $before[$field] ?? null, 'after' => $value])
            ->all();
    }

    /**
     * Riwayat untuk tampilan: aksi, oleh siapa, kapan (WIB), field yang berubah, catatan, dan referensi
     * (No. SK / tanggal efektif pada perubahan struktur).
     *
     * @return array<int, array{action: string, user: string, at: string, changes: array<int, array{field: string, before: mixed, after: mixed}>, note: ?string, meta: ?string}>
     */
    public function historyEntries(): array
    {
        $this->loadMissing('auditLogs.user');
        $fields = static::historyFields();
        $actions = static::historyActions();

        return $this->auditLogs->map(function (AuditLog $log) use ($fields, $actions) {
            // getAttribute: di dalam turunan Model, $log->changes membaca properti internal Eloquent, bukan kolom
            $changes = $log->getAttribute('changes') ?? [];

            return [
                'action' => $changes['jenis'] ?? $actions[$log->action] ?? $log->action,
                'user' => $log->user?->name ?? 'Sistem',
                'at' => $log->timestamp->copy()->timezone(self::HISTORY_TIMEZONE)->locale('id')->translatedFormat('d M Y, H:i').' WIB',
                'changes' => collect($changes['fields'] ?? [])->map(fn (array $change, string $field) => [
                    'field' => $fields[$field] ?? $field,
                    'before' => $change['before'] ?? null,
                    'after' => $change['after'] ?? null,
                ])->values()->all(),
                'note' => $changes['catatan'] ?? null,
                'meta' => $changes['referensi'] ?? null,
            ];
        })->values()->all();
    }
}
