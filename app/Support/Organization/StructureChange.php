<?php

namespace App\Support\Organization;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\GroupDivisionChange;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menjalankan satu peristiwa Perubahan Struktur Group Divisi:
 * Group Divisi asal dinonaktifkan (atau dipindah direktorat), Group Divisi tujuan dibuat / diaktifkan,
 * asal → tujuan dicatat sebagai lineage, dan setiap Group Divisi yang tersentuh mendapat entri riwayat
 * (siapa, kapan, sebelum → sesudah, No. SK, catatan).
 */
class StructureChange
{
    /**
     * @param  array{type: string, effective_date: string, decree_number?: ?string, note: string, from_ids?: array<int, int>,
     *     directorate_id?: ?int, targets?: array<int, array<string, mixed>>}  $data
     */
    public static function apply(array $data, User $by): GroupDivisionChange
    {
        $type = $data['type'];
        $meta = GroupDivisionChange::TYPES[$type];
        $from = Department::query()->whereIn('id', $data['from_ids'] ?? [])->get();
        $targets = collect($data['targets'] ?? [])->values();

        self::validate($type, $meta, $from, $targets, $data);

        return DB::transaction(function () use ($type, $meta, $from, $targets, $data, $by) {
            $change = GroupDivisionChange::create([
                'type' => $type,
                'effective_date' => $data['effective_date'],
                'decree_number' => filled($data['decree_number'] ?? null) ? trim($data['decree_number']) : null,
                'note' => trim($data['note']),
                'created_by' => $by->id,
            ]);
            $date = $change->effective_date->toDateString();
            $touched = [];

            // Asal: pindah direktorat (kode tetap) atau dinonaktifkan
            foreach ($from as $department) {
                $before = $department->historySnapshot();
                if ($type === 'move') {
                    $department->directorate_id = (int) $data['directorate_id'];
                } else {
                    $department->status = 'INACTIVE';
                    $department->active_until = $date;
                }
                $department->save();
                $touched[] = self::item($change, $department, 'from', $before);
            }

            // Tujuan: Group Divisi baru atau yang sudah ada (diaktifkan kembali bila nonaktif)
            $source = $from->first();
            $toDepartments = collect();
            foreach ($targets as $target) {
                if (($target['mode'] ?? 'new') === 'existing') {
                    $department = Department::query()->findOrFail((int) $target['department_id']);
                    $before = $department->historySnapshot();
                    $department->fill([
                        'status' => 'ACTIVE',
                        'active_from' => $date,
                        'active_until' => null,
                        'directorate_id' => ($target['directorate_id'] ?? null) ?: ($data['directorate_id'] ?? null) ?: $department->directorate_id,
                    ])->save();
                } else {
                    $before = null;
                    $department = Department::create([
                        'code' => strtoupper(trim($target['code'])),
                        'name' => trim($target['name']),
                        'position' => trim((string) ($target['position'] ?? '')) ?: null,
                        'manual_type' => $target['manual_type'] ?? $source?->manual_type ?? 'Soft Copy',
                        'directorate_id' => ($target['directorate_id'] ?? null) ?: $source?->directorate_id,
                        'status' => 'ACTIVE',
                        'active_from' => $date,
                        'sort_order' => $source?->sort_order ?? 999,
                    ]);
                }
                $touched[] = self::item($change, $department, 'to', $before);
                $toDepartments->push($department);
            }

            // Riwayat tiap Group Divisi yang tersentuh
            $reference = self::reference($change, $from, $toDepartments);
            foreach ($touched as [$department, $before]) {
                $after = $department->historySnapshot();
                AuditTrail::record('department.structure_changed', $department, [
                    'jenis' => $meta['label'],
                    'fields' => Department::historyDiff($before ?? [], $before === null ? array_filter($after, fn ($value) => filled($value)) : $after),
                    'catatan' => $change->note,
                    'referensi' => $reference,
                    'change_id' => $change->id,
                ]);
            }

            return $change->load('items.department');
        });
    }

    /** Simpan item asal/tujuan beserta nilai sebelum & sesudah. */
    private static function item(GroupDivisionChange $change, Department $department, string $role, ?array $before): array
    {
        $change->items()->create([
            'department_id' => $department->id,
            'role' => $role,
            'before' => $before,
            'after' => $department->historySnapshot(),
        ]);

        return [$department, $before];
    }

    /**
     * "No. SK ... · efektif ... · JKTDFQG → JKTWFQG" untuk entri riwayat.
     *
     * @param  Collection<int, Department>  $from
     * @param  Collection<int, Department>  $to
     */
    private static function reference(GroupDivisionChange $change, Collection $from, Collection $to): string
    {
        $codes = fn (Collection $items) => $items->pluck('code')->filter()->implode(', ');
        $flow = $from->isNotEmpty() && $to->isNotEmpty() ? $codes($from).' → '.$codes($to) : null;

        return collect([$change->reference, $flow])->filter()->implode(' · ');
    }

    /**
     * Aturan per jenis perubahan; pelanggaran dilaporkan sebagai error validasi form.
     *
     * @param  Collection<int, Department>  $from
     * @param  Collection<int, array<string, mixed>>  $targets
     */
    private static function validate(string $type, array $meta, Collection $from, Collection $targets, array $data): void
    {
        $errors = [];
        [$minFrom, $maxFrom] = $meta['from'];
        [$minTo, $maxTo] = $meta['to'];

        if ($from->count() < $minFrom || ($maxFrom !== null && $from->count() > $maxFrom)) {
            $errors['from_ids'] = match (true) {
                $maxFrom === 1 => "{$meta['label']}: pilih tepat satu Group Divisi asal.",
                default => "{$meta['label']}: pilih minimal {$minFrom} Group Divisi asal.",
            };
        }
        if ($from->contains(fn (Department $department) => ! $department->isActive())) {
            $errors['from_ids'] = 'Group Divisi asal harus berstatus Aktif.';
        }

        if ($targets->count() < $minTo || ($maxTo !== null && $targets->count() > $maxTo)) {
            $errors['targets'] = match (true) {
                $maxTo === 1 => "{$meta['label']}: isi tepat satu Group Divisi tujuan.",
                default => "{$meta['label']}: isi minimal {$minTo} Group Divisi tujuan.",
            };
        }

        $newCodes = [];
        foreach ($targets as $index => $target) {
            $number = $index + 1;
            if (($target['mode'] ?? 'new') === 'existing') {
                $existing = Department::query()->find((int) ($target['department_id'] ?? 0));
                if (! $existing) {
                    $errors["targets.{$index}.department_id"] = "Tujuan {$number}: pilih Group Divisi yang terdaftar.";
                } elseif ($from->contains('id', $existing->id)) {
                    $errors["targets.{$index}.department_id"] = "Tujuan {$number}: Group Divisi tujuan tidak boleh sama dengan asal.";
                } elseif ($type === 'reactivate' && $existing->isActive()) {
                    $errors["targets.{$index}.department_id"] = "{$existing->code} masih Aktif; pilih Group Divisi yang Nonaktif.";
                }
            } else {
                if ($type === 'reactivate') {
                    $errors["targets.{$index}.mode"] = 'Diaktifkan Kembali memakai Group Divisi yang sudah ada (kode yang sama).';
                }
                $code = strtoupper(trim((string) ($target['code'] ?? '')));
                if ($code === '' || ! ctype_alnum($code) || strlen($code) > 20) {
                    $errors["targets.{$index}.code"] = "Tujuan {$number}: kode baru wajib diisi (huruf & angka, maks. 20).";
                } elseif (Department::withTrashed()->where('code', $code)->exists() || in_array($code, $newCodes, true)) {
                    $errors["targets.{$index}.code"] = "Tujuan {$number}: kode {$code} sudah terdaftar. Pilih \"Group Divisi yang sudah ada\" bila memakai kode tersebut.";
                }
                $newCodes[] = $code;
                if (blank($target['name'] ?? null)) {
                    $errors["targets.{$index}.name"] = "Tujuan {$number}: nama Group Divisi wajib diisi.";
                }
            }
            if (filled($target['directorate_id'] ?? null) && ! Directorate::query()->active()->whereKey($target['directorate_id'])->exists()) {
                $errors["targets.{$index}.directorate_id"] = "Tujuan {$number}: pilih Direktorat yang aktif.";
            }
        }

        if ($type === 'move') {
            $directorate = Directorate::query()->active()->find((int) ($data['directorate_id'] ?? 0));
            if (! $directorate) {
                $errors['directorate_id'] = 'Pindah Direktorat: pilih Direktorat tujuan yang aktif.';
            } elseif ($from->count() === 1 && (int) $from->first()->directorate_id === $directorate->id) {
                $errors['directorate_id'] = "{$from->first()->code} sudah berada di {$directorate->label}.";
            }
        } elseif (filled($data['directorate_id'] ?? null) && ! Directorate::query()->active()->whereKey($data['directorate_id'])->exists()) {
            $errors['directorate_id'] = 'Pilih Direktorat yang aktif.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
