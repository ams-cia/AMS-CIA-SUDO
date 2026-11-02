<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\Finding;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Audit Bank — bank data temuan audit lintas engagement & tahun:
 * referensi kondisi, kriteria, sebab, rekomendasi, dan lampiran temuan terdahulu,
 * dapat difilter per Direktorat, Group Divisi, Klasifikasi Temuan, Risk Level, dan Audit Finding.
 */
class AuditBankController extends Controller
{
    public function index(): View
    {
        $findings = Finding::with(['engagement', 'department', 'directorate', 'divisions', 'recommendations'])
            ->withCount('attachments')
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
            'directorate_id' => $f->directorate_id ? (string) $f->directorate_id : null,
            'directorate' => $f->directorate?->label,
            'division_ids' => $f->divisions->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'divisions' => $f->division_names,
            'classification' => $f->classification,
            'funding' => $f->audit_funding,
            'risk' => $f->risk_level,
            'stage' => $f->dts_stage,
            'status' => $f->follow_up_status,
            'kondisi' => Str::limit((string) $f->kondisi, 400),
            'kriteria' => Str::limit((string) $f->kriteria, 400),
            'sebab' => Str::limit((string) $f->sebab, 400),
            'rekomendasi' => Str::limit((string) $f->rekomendasi, 400),
            'attachments' => $f->attachments_count,
            'url' => route('findings.show', $f),
        ])->values();

        return view('audit-bank.index', [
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
