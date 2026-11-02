<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kalimat periode pada isi SPT ("mulai tanggal ... sampai dengan tanggal ...") ditulis dengan tanggal panjang:
 * 09/10/2026 → 09 Oktober 2026. SPT yang sudah tersimpan ikut disesuaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $long = fn (array $m) => Carbon::createFromFormat('d/m/Y', $m[0])->locale('id')->translatedFormat('d F Y');

        DB::table('spts')->where('memutuskan', 'like', '%tanggal %/%/%')->orderBy('id')->get(['id', 'memutuskan'])->each(function ($spt) use ($long) {
            $text = preg_replace_callback(
                '~((?:mulai|sampai dengan) tanggal )(\d{2}/\d{2}/\d{4})~',
                fn (array $m) => $m[1].$long([$m[2]]),
                $spt->memutuskan
            );
            if ($text !== $spt->memutuskan) {
                DB::table('spts')->where('id', $spt->id)->update(['memutuskan' => $text]);
            }
        });
    }

    public function down(): void
    {
        // Tidak dikembalikan: format panjang tetap terbaca pada form SPT.
    }
};
