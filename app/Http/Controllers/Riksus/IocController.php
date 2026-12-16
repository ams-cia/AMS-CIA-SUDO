<?php

namespace App\Http\Controllers\Riksus;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/** IOC (Inter-Office Correspondence) portal Audit Khusus: awal proses Riksus. Isi menu menyusul (bertahap). */
class IocController extends Controller
{
    public function __invoke(): View
    {
        return view('riksus.ioc');
    }
}
