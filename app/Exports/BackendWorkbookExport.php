<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Workbook export backend: satu atau beberapa sheet (BackendSheet). */
class BackendWorkbookExport implements WithMultipleSheets
{
    /** @param  array<int, BackendSheet>  $sheets */
    public function __construct(private array $sheets) {}

    public function sheets(): array
    {
        return $this->sheets;
    }
}
