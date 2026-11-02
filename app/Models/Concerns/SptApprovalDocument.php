<?php

namespace App\Models\Concerns;

use App\Models\Spt;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Dokumen per SPT yang Draft-nya disusun Penyelia dan disetujui Penanggungjawab (LHP & MTL, BATL).
 * Peran mengikuti SPT, bukan role akun. Status: DRAFT → PENDING_APPROVAL → APPROVED.
 */
trait SptApprovalDocument
{
    /** Status tersimpan => [label, kelas badge, ikon]. */
    public static function statusList(): array
    {
        return [
            'DRAFT' => ['label' => 'Draft', 'class' => 'bg-gray-100 text-gray-700', 'icon' => 'fa-pen'],
            'PENDING_APPROVAL' => ['label' => 'Menunggu Persetujuan', 'class' => 'bg-amber-100 text-amber-800', 'icon' => 'fa-hourglass-half'],
            'APPROVED' => ['label' => 'Disetujui', 'class' => 'bg-green-100 text-citilinkDarkGreen', 'icon' => 'fa-circle-check'],
            'FINAL' => ['label' => 'Final', 'class' => 'bg-green-100 text-citilinkDarkGreen', 'icon' => 'fa-circle-check'],
        ];
    }

    public function getStatusMetaAttribute(): array
    {
        return static::statusList()[$this->status] ?? static::statusList()['DRAFT'];
    }

    public function isApproved(): bool
    {
        return in_array($this->status, ['APPROVED', 'FINAL'], true);
    }

    /** Draft disusun oleh Penyelia pada SPT yang sudah disetujui; Administrator tetap dapat. */
    public static function canCreateFromSpt(Spt $spt, User $user): bool
    {
        return $user->isAdministrator()
            || ($spt->status === 'APPROVED' && $spt->penyelia_id !== null && (int) $spt->penyelia_id === (int) $user->id);
    }

    /** SPT tempat user boleh menyusun Draft. */
    public static function creatableSpts(User $user): Collection
    {
        return Spt::orderByDesc('tanggal_surat')->get()->filter(fn (Spt $spt) => static::canCreateFromSpt($spt, $user))->values();
    }

    public function isPenyelia(User $user): bool
    {
        return $this->spt?->penyelia_id !== null && (int) $this->spt->penyelia_id === (int) $user->id;
    }

    public function isPenanggungjawab(User $user): bool
    {
        return $this->spt?->penanggungjawab_id !== null && (int) $this->spt->penanggungjawab_id === (int) $user->id;
    }

    /** Isi diubah Penyelia selama masih Draft; Administrator kapan saja. */
    public function canEdit(User $user): bool
    {
        return $user->isAdministrator() || ($this->status === 'DRAFT' && $this->isPenyelia($user));
    }

    /** Penyelia mengajukan Draft untuk persetujuan. */
    public function canSubmit(User $user): bool
    {
        return $this->status === 'DRAFT' && $this->isPenyelia($user);
    }

    /** Persetujuan (atau pengembalian) hanya oleh Penanggungjawab SPT. */
    public function canApprove(User $user): bool
    {
        return $this->status === 'PENDING_APPROVAL' && $this->isPenanggungjawab($user);
    }

    public function spt(): BelongsTo
    {
        return $this->belongsTo(Spt::class, 'spt_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
