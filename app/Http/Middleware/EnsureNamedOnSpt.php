<?php

namespace App\Http\Middleware;

use App\Models\AuditDocument;
use App\Models\Concerns\RestrictedToSpt;
use App\Support\AuditAccess;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setiap rute yang memuat Audit Program, KKP, DTS, Laporan, atau lampirannya pada alamatnya (lihat, ubah, hapus, cetak,
 * unduh, komentar, alur persetujuan) hanya untuk nama yang ada di SPT dan Super Admin. Dipasang untuk seluruh rute web,
 * jadi rute baru otomatis ikut terlindungi.
 */
class EnsureNamedOnSpt
{
    /** Menu yang tetap terbuka bagi semua user walau alamatnya memuat temuan. */
    private const OPEN_ROUTES = ['tindak-lanjut.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! AuditAccess::seesAll($user) && ! $request->routeIs(self::OPEN_ROUTES)) {
            foreach ($request->route()?->parameters() ?? [] as $parameter) {
                $restricted = $parameter instanceof AuditDocument
                    || ($parameter instanceof Model && in_array(RestrictedToSpt::class, class_uses($parameter), true));
                abort_if($restricted && ! $parameter->isVisibleTo($user), 403, AuditAccess::DENIED);
            }
        }

        return $next($request);
    }
}
