<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kerahasiaan dokumen audit: Audit Program, KKP, DTS, dan Laporan Audit hanya tampil & dapat dibuka oleh nama yang ada
 * di SPT-nya (Penanggungjawab, Penyelia, Ketua Tim, Anggota Tim). Pengecualian hanya Super Admin; Administrator dan
 * Penanggungjawab yang tidak ada di SPT itu ikut dibatasi. Berlaku di semua pintu: daftar (scope visibleTo), tautan
 * langsung (middleware EnsureNamedOnSpt), pencarian, Bank Temuan, Audit Bank, Documents, Reports, Dashboard, notifikasi.
 */
class AuditAccess
{
    public const DENIED = 'Dokumen audit ini hanya dapat dibuka oleh nama yang ada di SPT-nya (Penanggungjawab, Penyelia, Ketua Tim, dan Anggota Tim).';

    /** Dokumen yang dibatasi & awalan alamatnya (mengenali tautan pada notifikasi). */
    private const PATHS = [
        'audit-programs' => AuditProcedure::class,
        'working-papers' => WorkingPaper::class,
        'findings' => Finding::class,
        'lhps' => Lhp::class,
        'exsums' => Exsum::class,
    ];

    public static function seesAll(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /** ID SPT yang mencantumkan nama user (subquery). */
    public static function sptIds(User $user): Builder
    {
        return Spt::query()->select('spts.id')->where(fn (Builder $query) => $query
            ->where('penanggungjawab_id', $user->id)
            ->orWhere('penyelia_id', $user->id)
            ->orWhere('ketua_tim_id', $user->id)
            ->orWhereHas('anggotaTim', fn (Builder $members) => $members->where('users.id', $user->id)));
    }

    /** ID engagement milik SPT user; engagement lama tanpa SPT hanya untuk Lead Auditor-nya (subquery). */
    public static function engagementIds(User $user): Builder
    {
        return AuditEngagement::query()->select('audit_engagements.id')->where(fn (Builder $query) => $query
            ->whereIn('spt_id', self::sptIds($user))
            ->orWhere(fn (Builder $query) => $query->whereNull('spt_id')->where('lead_auditor_id', $user->id)));
    }

    /** Nama user tercantum pada SPT. */
    public static function isNamed(?Spt $spt, User $user): bool
    {
        if (! $spt) {
            return false;
        }
        if (in_array((int) $user->id, [(int) $spt->penanggungjawab_id, (int) $spt->penyelia_id, (int) $spt->ketua_tim_id], true)) {
            return true;
        }

        return $spt->relationLoaded('anggotaTim')
            ? $spt->anggotaTim->contains('id', $user->id)
            : $spt->anggotaTim()->where('users.id', $user->id)->exists();
    }

    /** Dokumen audit SPT ini boleh dilihat user. */
    public static function canOpenSpt(?Spt $spt, User $user): bool
    {
        return self::seesAll($user) || self::isNamed($spt, $user);
    }

    /** Dokumen audit engagement ini boleh dilihat user. */
    public static function canOpenEngagement(?AuditEngagement $engagement, User $user): bool
    {
        return self::seesAll($user) || match (true) {
            $engagement === null => false,
            $engagement->spt_id === null => (int) $engagement->lead_auditor_id === (int) $user->id,
            default => self::isNamed($engagement->spt, $user),
        };
    }

    /** @return array{0: class-string, 1: int}|null dokumen dibatasi yang dituju sebuah tautan AMS */
    private static function target(?string $url): ?array
    {
        $path = (string) parse_url((string) $url, PHP_URL_PATH);

        return preg_match('~/('.implode('|', array_keys(self::PATHS)).')/(\d+)(?:/|$)~', $path, $match)
            ? [self::PATHS[$match[1]], (int) $match[2]] : null;
    }

    /**
     * Penerima notifikasi yang boleh membuka dokumen yang dituju tautannya.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public static function recipients(Collection $users, ?string $url): Collection
    {
        $target = self::target($url);
        $document = $target ? $target[0]::find($target[1]) : null;

        return $document ? $users->filter(fn (User $user) => $document->isVisibleTo($user))->values() : $users;
    }

    /**
     * Tautan yang menuju dokumen yang tidak boleh dibuka user (satu query per jenis dokumen).
     *
     * @param  iterable<string|null>  $urls
     * @return array<int, string>
     */
    public static function hiddenUrls(iterable $urls, User $user): array
    {
        if (self::seesAll($user)) {
            return [];
        }
        $targets = collect($urls)->filter()->unique()->mapWithKeys(fn (string $url) => [$url => self::target($url)])->filter();
        $visible = $targets->groupBy(fn (array $target) => $target[0])
            ->map(fn (Collection $group, string $model) => $model::query()->whereKey($group->pluck(1)->unique()->all())->visibleTo($user)->pluck('id')->all());

        return $targets->reject(fn (array $target) => in_array($target[1], $visible[$target[0]], false))->keys()->all();
    }
}
