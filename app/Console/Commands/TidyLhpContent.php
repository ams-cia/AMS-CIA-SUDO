<?php

namespace App\Console\Commands;

use App\Models\Lhp;
use App\Models\LhpFindingNarrative;
use App\Support\RichText;
use Illuminate\Console\Command;

/**
 * Rapikan isi LHP yang sudah tersimpan mengikuti format Template Laporan (sama dengan perapi saat form disimpan).
 * LHP baru / yang disimpan ulang sudah otomatis rapi; perintah ini untuk data lama. --dry-run: hanya menghitung.
 */
class TidyLhpContent extends Command
{
    protected $signature = 'lhp:tidy {--dry-run : Hanya tampilkan jumlah isi yang akan dirapikan, tanpa menyimpan}';

    protected $description = 'Rapikan isi Laporan Hasil Pemeriksaan (LHP) & uraian per temuan mengikuti format Template Laporan';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $changedFields = 0;
        $changedLhps = 0;

        foreach (Lhp::all() as $lhp) {
            $before = $changedFields;
            foreach (array_keys(Lhp::RICH_FIELDS) as $field) {
                $tidy = RichText::tidyReport(RichText::clean($lhp->{$field}, images: true), maxBlank: Lhp::MAX_BLANK_LINES);
                if ($tidy !== $lhp->{$field} && ! (blank($tidy) && blank($lhp->{$field}))) {
                    $lhp->{$field} = $tidy;
                    $changedFields++;
                }
            }
            foreach (['penutup', 'lampiran_surat'] as $field) {
                $tidy = RichText::tidyReport($lhp->{$field}, maxBlank: Lhp::MAX_BLANK_LINES);
                if ($tidy !== $lhp->{$field} && ! (blank($tidy) && blank($lhp->{$field}))) {
                    $lhp->{$field} = $tidy;
                    $changedFields++;
                }
            }
            if ($changedFields > $before) {
                $changedLhps++;
                $dry || $lhp->save();
            }
        }

        $changedNarratives = 0;
        foreach (LhpFindingNarrative::all() as $narrative) {
            $tidy = RichText::tidyReport(RichText::clean($narrative->uraian, images: true), maxBlank: Lhp::MAX_BLANK_LINES);
            if ($tidy !== null && $tidy !== $narrative->uraian) {
                $changedNarratives++;
                $dry || $narrative->update(['uraian' => $tidy]);
            }
        }

        $this->info(($dry ? '[Dry run] Akan dirapikan: ' : 'Dirapikan: ')
            ."{$changedFields} isian pada {$changedLhps} LHP, {$changedNarratives} uraian per temuan.");

        return self::SUCCESS;
    }
}
