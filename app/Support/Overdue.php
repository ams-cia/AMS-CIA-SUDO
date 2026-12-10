<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Teks keterlambatan / sisa waktu terhadap target (Follow Up, Recommendations, Dashboard).
 *
 * Keterlambatan dirinci per kalender: "Lewat 1 tahun 2 bulan 5 hari (430 hari)". Total hari ditambahkan
 * dalam kurung bila sudah lewat sebulan atau lebih, agar tetap mudah dibandingkan.
 */
final class Overdue
{
    /** Selisih kalender dua tanggal: tahun, bulan, hari, dan total hari. */
    public static function parts(CarbonInterface $from, CarbonInterface $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        // Bulan penuh dihitung tanpa "meluber" (31 Des + 11 bulan = 30 Nov), sisanya hari
        $months = ($to->year - $from->year) * 12 + ($to->month - $from->month);
        if ($from->copy()->addMonthsNoOverflow($months)->gt($to)) {
            $months--;
        }
        $days = (int) $from->copy()->addMonthsNoOverflow($months)->diffInDays($to);

        return ['y' => intdiv($months, 12), 'm' => $months % 12, 'd' => $days, 'days' => (int) $from->diffInDays($to)];
    }

    /** "1 tahun 2 bulan 5 hari"; bagian bernilai 0 tidak ditulis. */
    public static function duration(CarbonInterface $from, CarbonInterface $to): string
    {
        $p = self::parts($from, $to);
        $text = array_filter([
            $p['y'] ? $p['y'].' tahun' : null,
            $p['m'] ? $p['m'].' bulan' : null,
            $p['d'] ? $p['d'].' hari' : null,
        ]);

        return $text ? implode(' ', $text) : '0 hari';
    }

    /** Lama keterlambatan sejak target sampai hari ini, mis. "11 bulan 8 hari (342 hari)". */
    public static function late(CarbonInterface $target, ?CarbonInterface $today = null): string
    {
        $today ??= today();
        $p = self::parts($target, $today);

        return self::duration($target, $today).($p['y'] || $p['m'] ? ' ('.$p['days'].' hari)' : '');
    }

    /** Label di bawah tanggal target: "Lewat …", "Jatuh tempo hari ini", atau "Sisa N hari". */
    public static function dueLabel(?CarbonInterface $target, ?CarbonInterface $today = null): ?string
    {
        if (! $target) {
            return null;
        }
        $today ??= today();
        $days = (int) $today->copy()->startOfDay()->diffInDays($target->copy()->startOfDay(), false);

        return match (true) {
            $days < 0 => 'Lewat '.self::late($target, $today),
            $days === 0 => 'Jatuh tempo hari ini',
            default => 'Sisa '.$days.' hari',
        };
    }
}
