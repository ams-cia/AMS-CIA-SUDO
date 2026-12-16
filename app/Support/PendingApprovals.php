<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Batl;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use Illuminate\Support\Facades\Cache;

/**
 * Badge angka pada menu sidebar: jumlah dokumen yang sedang MENUNGGU PERSETUJUAN / TINJAUAN user yang login,
 * berdasarkan perannya pada SPT terkait (bukan role akun — Administrator tidak otomatis ikut dihitung):
 *   - SPT            : SPT berstatus REVIEW → Penanggungjawab SPT.
 *   - Audit Program  : Completed → Penyelia SPT; Approved Penyelia → Penanggungjawab SPT.
 *   - KKP            : Judul KKP diajukan (submitted) → Ketua Tim KKP.
 *   - DTS            : Draft DTS (Judul KKP disetujui) → Ketua Tim; DTS belum disetujui Penyelia → Penyelia SPT.
 *   - Laporan Audit  : LHP Menunggu Persetujuan → Penanggungjawab SPT; LHP PKPT disetujui yang EXSUM-nya belum Final
 *                      → Penanggungjawab SPT (penyusun EXSUM).
 *   - BATL           : BATL Menunggu Persetujuan → Penanggungjawab SPT.
 * Hasil di-cache per user dan dibuang otomatis setiap kali data terkait berubah (versi cache global),
 * sehingga navigasi tetap cepat walau database di Supabase.
 */
class PendingApprovals
{
    private const VERSION_KEY = 'pending-approvals:version';

    /** Batas umur cache (detik) sebagai pengaman bila ada perubahan data yang tidak memicu event model. */
    private const TTL = 300;

    /** Model yang perubahannya dapat mengubah hitungan. */
    private const WATCHED = [Spt::class, AuditEngagement::class, AuditProcedure::class, WorkingPaper::class, WorkingPaperSection::class, Finding::class, Lhp::class, Exsum::class, Batl::class];

    /** Kunci menu => [label untuk tooltip]. */
    public const MENUS = [
        'spt' => 'SPT',
        'audit_program' => 'Audit Program',
        'kkp' => 'Judul KKP',
        'dts' => 'temuan DTS',
        'lhp' => 'LHP / EXSUM',
        'batl' => 'BATL',
    ];

    /** Daftarkan pembuang cache pada event simpan / hapus model terkait (AppServiceProvider::boot). */
    public static function watch(): void
    {
        foreach (self::WATCHED as $model) {
            $model::saved(fn () => self::flush());
            $model::deleted(fn () => self::flush());
        }
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);
    }

    /** @return array<string, int> kunci menu => jumlah menunggu persetujuan user */
    public static function for(User $user): array
    {
        $version = (int) Cache::get(self::VERSION_KEY, 0);

        // Per portal: dokumen Audit Khusus (Riksus) dan Reguler dihitung terpisah (App\Support\Portal)
        $portal = Portal::current() ?? 'all';

        return Cache::remember("pending-approvals:{$user->id}:{$portal}:{$version}", self::TTL, fn () => self::compute($user));
    }

    /** @return array<string, int> */
    public static function compute(User $user): array
    {
        $id = $user->id;
        $sptRole = fn (string $column) => fn ($query) => $query->where($column, $id);

        $auditProgram = AuditProcedure::query()
            ->where(fn ($q) => $q->where('status', 'Completed')->whereHas('engagement.spt', $sptRole('penyelia_id')))
            ->orWhere(fn ($q) => $q->where('status', 'Penyelia Reviewed')->whereHas('engagement.spt', $sptRole('penanggungjawab_id')))
            ->count();

        $kkp = WorkingPaperSection::with('paper.engagement.spt')->where('review_status', 'submitted')->get()
            ->filter(fn (WorkingPaperSection $section) => $section->paper?->canReview($user))->count();

        $dts = Finding::with(['section', 'engagement.spt', 'spt'])
            ->whereIn('dts_stage', ['Draft DTS', 'DTS'])->whereNull('penyelia_approved_at')->get()
            ->filter(function (Finding $finding) use ($id) {
                $holders = $finding->roleHolders();

                return $finding->dts_stage === 'Draft DTS'
                    ? $finding->isKkpApproved() && (int) $holders['Ketua Tim'] === (int) $id
                    : (int) $holders['Penyelia'] === (int) $id;
            })->count();

        // EXSUM: Laporan PKPT yang sudah disetujui tetapi EXSUM-nya belum Final, menunggu Penanggungjawab
        $exsum = ! Exsum::ready() ? 0 : Lhp::with('spt')->whereIn('status', ['APPROVED', 'FINAL'])->whereHas('spt', $sptRole('penanggungjawab_id'))
            ->whereDoesntHave('exsum', fn ($q) => $q->where('status', 'FINAL'))->get()
            ->filter(fn (Lhp $lhp) => Exsum::appliesTo($lhp))->count();

        return [
            'spt' => Spt::where('status', 'REVIEW')->where('penanggungjawab_id', $id)->count(),
            'audit_program' => $auditProgram,
            'kkp' => $kkp,
            'dts' => $dts,
            'lhp' => Lhp::where('status', 'PENDING_APPROVAL')->whereHas('spt', $sptRole('penanggungjawab_id'))->count() + $exsum,
            'batl' => Batl::where('status', 'PENDING_APPROVAL')->whereHas('spt', $sptRole('penanggungjawab_id'))->count(),
        ];
    }
}
