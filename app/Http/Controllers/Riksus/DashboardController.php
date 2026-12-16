<?php

namespace App\Http\Controllers\Riksus;

use App\Http\Controllers\Controller;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\WorkingPaper;
use App\Support\PendingApprovals;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Dashboard portal Audit Khusus (Riksus): ringkasan SPT, KKP, dan Laporan Audit Riksus (data portal Riksus saja). */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        // Sama dengan daftar SPT: seluruh SPT portal Audit Khusus
        $spts = Spt::query();
        $papers = WorkingPaper::query()->visibleTo($user);
        $reports = Lhp::query()->visibleTo($user);

        $pending = PendingApprovals::for($user);

        return view('riksus.dashboard', [
            'modules' => [
                [
                    'title' => 'Surat Perintah Tugas', 'icon' => 'fa-solid fa-file-signature', 'url' => route('spt.index'),
                    'total' => (clone $spts)->count(),
                    'pending' => (int) ($pending['spt'] ?? 0),
                    'rows' => [
                        'Draft' => (clone $spts)->where('status', 'DRAFT')->count(),
                        'Review' => (clone $spts)->where('status', 'REVIEW')->count(),
                        'Disetujui' => (clone $spts)->where('status', 'APPROVED')->count(),
                    ],
                ],
                [
                    'title' => 'Kertas Kerja Pemeriksaan', 'icon' => 'fa-regular fa-folder-open', 'url' => route('working-papers.index'),
                    'total' => (clone $papers)->count(),
                    'pending' => (int) ($pending['kkp'] ?? 0),
                    'rows' => collect(WorkingPaper::STATUSES)
                        ->mapWithKeys(fn (string $label, string $status) => [$label => (clone $papers)->where('status', $status)->count()])
                        ->all(),
                ],
                [
                    'title' => 'Laporan Audit', 'icon' => 'fa-solid fa-file-contract', 'url' => route('lhps.index'),
                    'total' => (clone $reports)->count(),
                    'pending' => (int) ($pending['lhp'] ?? 0),
                    'rows' => [
                        'Draft' => (clone $reports)->where('status', 'DRAFT')->count(),
                        'Menunggu Persetujuan' => (clone $reports)->where('status', 'PENDING_APPROVAL')->count(),
                        'Disetujui' => (clone $reports)->whereIn('status', ['APPROVED', 'FINAL'])->count(),
                    ],
                ],
            ],
            'pendingTotal' => (int) ($pending['spt'] ?? 0) + (int) ($pending['kkp'] ?? 0) + (int) ($pending['lhp'] ?? 0),
            'recentSpts' => (clone $spts)->with('department')->latest('id')->limit(8)->get(),
        ]);
    }
}
