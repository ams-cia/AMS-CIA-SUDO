<?php

namespace App\Services;

use RuntimeException;

/**
 * Tanggal yang perlu dihitung belum memiliki data di kalender kerja.
 */
class CalendarNotAvailableException extends RuntimeException
{
    public function __construct(public readonly int $year)
    {
        parent::__construct("Kalender kerja untuk tahun {$year} belum tersedia. Silakan generate kalender terlebih dahulu.");
    }
}
