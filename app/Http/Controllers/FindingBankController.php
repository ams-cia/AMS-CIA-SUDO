<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\Finding;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Bank Temuan (tab pada menu Daftar Temuan Sementara) — bank data temuan audit lintas engagement & tahun:
 * referensi kondisi, kriteria, sebab, rekomendasi, dan lampiran temuan terdahulu,
 * dapat difilter per Direktorat, Group Divisi, Klasifikasi Temuan, Risk Level, dan Audit Finding.
 */
class FindingBankController extends Controller
{
    public function __invoke(Request $request): View
    {
        $findings = Finding::with(['engagement', 'department', 'directorates', 'divisions', 'recommendations'])
            ->withCount('attachments')
            ->visibleTo($request->user())
            ->latest('id')
            ->get();

        $rows = $findings->map(fn (Finding $f) => [
            'id' => $f->id,
            'code' => $f->nomor_dts,
            'title' => $f->title,
            'engagement' => $f->engagement?->engagement_code,
            'engagement_title' => $f->engagement?->title,
            'year' => (string) ($f->engagement?->start_date?->year ?? $f->created_at->year),
            'department' => $f->department?->name ?? '-',
            // Direktorat boleh lebih dari satu (checklist pada DTS); filter cocok bila salah satunya dipilih
            'directorate_id' => $f->directorates->first() ? (string) $f->directorates->first()->id : null,
            'directorate_ids' => $f->directorates->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
            'directorate' => $f->directorate_names ?: null,
            'division_ids' => $f->divisions->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'divisions' => $f->division_names,
            'classification' => $f->classification,
            'funding' => $f->audit_funding,
            'risk' => $f->risk_level,
            'stage' => $f->dts_stage,
            'status' => $f->follow_up_status,
            'kondisi' => Str::limit($f->plainText('kondisi'), 400),
            'kriteria' => Str::limit($f->plainText('kriteria'), 400),
            'sebab' => Str::limit($f->plainText('sebab'), 400),
            'rekomendasi' => Str::limit($f->plainText('rekomendasi'), 400),
            'attachments' => $f->attachments_count,
            'url' => route('findings.show', $f),
        ])->values();

        return view('findings.bank', [
            'rows' => $rows,
            'years' => $rows->pluck('year')->unique()->sortDesc()->values(),
            // Bank data historis: seluruh Direktorat & Group Divisi, termasuk yang sudah nonaktif
            'directorates' => Directorate::ordered()->get(['id', 'code', 'name']),
            'divisions' => Department::ordered()->get(['id', 'name', 'code', 'status']),
            'classifications' => collect(config('findings.classifications', []))->merge($rows->pluck('classification'))->filter()->unique()->values(),
            'fundings' => collect(config('findings.audit_funding', []))->merge($rows->pluck('funding'))->filter()->unique()->values(),
            'byClassification' => $rows->whereNotNull('classification')->countBy('classification')->sortDesc(),
            'engagementCount' => $rows->pluck('engagement')->filter()->unique()->count(),
        ]);
    }
}
