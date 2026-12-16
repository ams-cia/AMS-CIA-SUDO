<?php

namespace App\Support;

use App\Models\Finding;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperSection;
use Illuminate\Support\Str;

/**
 * DTS terbentuk otomatis dari KKP: setiap Judul KKP yang memuat unsur temuan (Kondisi, Kriteria,
 * Rekomendasi) menjadi satu temuan pada DTS KKP tersebut (1 KKP = 1 DTS, 1 Judul KKP = 1 temuan).
 *
 * - Temuan baru berstatus Draft DTS dengan Kode Temuan DTS-2025-010-01 (nomor DTS + urutan Judul KKP).
 * - Selama Judul KKP belum disetujui Ketua Tim, judul dan uraian temuan mengikuti isi KKP.
 * - Judul KKP yang tidak lagi memuat unsur temuan / dihapus: temuannya dihapus selama masih Draft DTS.
 */
class KkpDtsSync
{
    /** Isi temuan yang berasal dari KKP (hanya-baca di form DTS selama Judul KKP belum disetujui). */
    public const KKP_FIELDS = ['title', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi'];

    /** @param  bool  $updateExisting  false = hanya membentuk temuan yang belum ada (pengisian data lama) */
    public static function syncPaper(WorkingPaper $paper, ?User $user = null, bool $updateExisting = true): void
    {
        $paper->loadMissing('engagement');
        foreach ($paper->sections()->with('finding')->get() as $section) {
            if ($updateExisting || ! $section->finding) {
                static::syncSection($section, $paper, $user);
            }
        }
    }

    public static function syncSection(WorkingPaperSection $section, WorkingPaper $paper, ?User $user = null): ?Finding
    {
        $finding = $section->finding;
        if (! $section->hasFindingElements()) {
            if ($finding) {
                static::discard($finding);
            }

            return null;
        }

        $content = static::content($section);
        if (! $finding) {
            $engagement = $paper->engagement;
            if (! $engagement?->department_id) {
                return null;
            }
            $finding = new Finding($content + [
                'audit_engagement_id' => $engagement->id,
                'working_paper_section_id' => $section->id,
                'spt_id' => $engagement->spt_id,
                'department_id' => $engagement->department_id,
                'assigned_to' => $section->prepared_by,
                'created_by' => $user?->id ?? $section->prepared_by,
                'status' => 'DTS_DRAFT',
                'dts_stage' => 'Draft DTS',
                'nomor_dts' => static::code($paper, $section),
            ]);
            $finding->setRelation('engagement', $engagement);
            $finding->logHistory('Draft DTS terbentuk otomatis dari KKP', $user);
            $finding->save();
            $section->setRelation('finding', $finding);

            return $finding;
        }

        // Isi temuan mengikuti KKP sampai Judul KKP disetujui Ketua Tim
        if (! $section->isApproved() && $finding->dts_stage === 'Draft DTS') {
            $finding->fill($content);
            if ($finding->isDirty()) {
                $finding->save();
            }
        }

        return $finding;
    }

    /**
     * Audit Khusus (Riksus) tidak memiliki menu DTS: temuan Judul KKP yang disetujui Ketua Tim langsung final
     * (tahap Persetujuan) sehingga dapat diuraikan pada Laporan Audit (Lhp::uraianFindings()).
     */
    public static function approveForRiksus(?Finding $finding, User $user): void
    {
        if (! $finding || ! $finding->isRiksus() || $finding->penyelia_approved_at) {
            return;
        }
        $finding->fill([
            'dts_stage' => 'Persetujuan',
            'status' => in_array($finding->status, ['DTS_DRAFT', null], true) ? 'DTS_ISSUED' : $finding->status,
            'ketua_validated_by' => $user->id, 'ketua_validated_at' => now(),
            'penyelia_approved_by' => $user->id, 'penyelia_approved_at' => now(),
            'final_approved_by' => $user->id, 'final_approved_at' => now(),
        ]);
        $finding->logHistory('Judul KKP disetujui Ketua Tim — temuan Audit Khusus siap dituangkan ke Laporan', $user);
        $finding->save();
    }

    /** Audit Khusus: Judul KKP dibuka kembali → temuannya kembali Draft (mengikuti isi KKP lagi). */
    public static function reopenForRiksus(?Finding $finding, User $user): void
    {
        if (! $finding || ! $finding->isRiksus() || $finding->dts_stage === 'Draft DTS') {
            return;
        }
        $finding->fill([
            'dts_stage' => 'Draft DTS',
            'ketua_validated_by' => null, 'ketua_validated_at' => null,
            'penyelia_approved_by' => null, 'penyelia_approved_at' => null,
            'final_approved_by' => null, 'final_approved_at' => null,
        ]);
        $finding->logHistory('Judul KKP dibuka kembali — temuan Audit Khusus kembali Draft', $user);
        $finding->save();
    }

    /** Judul KKP dihapus: temuannya ikut dihapus selama masih Draft DTS. */
    public static function removeSection(WorkingPaperSection $section): void
    {
        if ($finding = $section->finding()->first()) {
            static::discard($finding);
        }
    }

    /** Temuan dapat dihapus bersama Judul KKP-nya selama masih Draft DTS dan belum memiliki rekomendasi. */
    public static function isDiscardable(Finding $finding): bool
    {
        return $finding->dts_stage === 'Draft DTS' && ! $finding->recommendations()->exists();
    }

    private static function discard(Finding $finding): void
    {
        if (! static::isDiscardable($finding)) {
            return;
        }
        $finding->attachments()->get()->each->delete();
        $finding->delete();
    }

    /**
     * Isi temuan dari KKP. Uraian disalin sebagai HTML editor (tabel, daftar, jenis & ukuran huruf pilihan penyusun
     * ikut), karena form DTS juga memakai editor rich text; mention lampiran KKP (@file) menjadi teks biasa.
     *
     * @return array<string, ?string>
     */
    private static function content(WorkingPaperSection $section): array
    {
        $copy = function (?string $value): ?string {
            if (! RichText::isHtml($value)) {
                return trim((string) $value);
            }
            $value = preg_replace('~<a\b[^>]*class="[^"]*'.preg_quote(RichText::MENTION_CLASS, '~').'[^"]*"[^>]*>(.*?)</a>~s', '$1', (string) $value);

            return RichText::templateFont(RichText::clean($value)) ?? '';
        };

        return ['title' => Str::limit(trim((string) $section->title), 255, '')]
            + collect(array_slice(self::KKP_FIELDS, 1))->mapWithKeys(fn (string $field) => [$field => $copy($section->{$field})])->all();
    }

    /** Kode Temuan: nomor DTS (mengikuti nomor KKP) + urutan Judul KKP, mis. DTS-2025-010-01. */
    private static function code(WorkingPaper $paper, WorkingPaperSection $section): string
    {
        $base = Finding::numberFromKkp($paper->wp_code);
        $taken = Finding::withoutGlobalScope(Finding::PORTAL_SCOPE)->where('nomor_dts', 'like', $base.'-%')->pluck('nomor_dts')
            ->map(fn (string $code) => (int) substr($code, strlen($base) + 1));
        $number = $taken->contains((int) $section->position) ? $taken->max() + 1 : (int) $section->position;

        return $base.'-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
    }
}
