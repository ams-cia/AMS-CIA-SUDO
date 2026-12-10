<?php

namespace App\Http\Controllers\Backend;

use App\Exports\BackendSheet;
use App\Exports\BackendWorkbookExport;
use App\Http\Controllers\Controller;
use App\Support\Backend\BackendExports;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Export Excel data Backend Panel (Super Admin): satu menu (mis. Manajemen User) atau seluruhnya (all = satu sheet per menu).
 */
class ExportController extends Controller
{
    public function __invoke(Request $request, string $dataset)
    {
        abort_unless(BackendExports::exists($dataset), 404);

        $meta = 'Diekspor '.now()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y H:i').' WIB oleh '.$request->user()->name;
        $keys = $dataset === 'all' ? array_keys(BackendExports::DATASETS) : [$dataset];
        $sheets = array_map(function (string $key) use ($meta) {
            $data = BackendExports::build($key);

            return new BackendSheet(BackendExports::DATASETS[$key][0], $data['headings'], $data['rows'], $meta);
        }, $keys);

        $filename = 'AMS-'.($dataset === 'all' ? 'Backend-Semua-Data' : str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', BackendExports::label($dataset)))).'-'.now()->format('Ymd-His').'.xlsx';

        return Excel::download(new BackendWorkbookExport($sheets), $filename);
    }
}
