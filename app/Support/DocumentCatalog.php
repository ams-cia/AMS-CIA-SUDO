<?php

namespace App\Support;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\RiskAssessment;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Support\Collection;

/**
 * Repositori Audit Documents: gabungan dokumen yang diunggah + dokumen yang
 * dihasilkan modul lain (Annual Audit, SPT, Risk Assessment, KKP, DTS, LHP,
 * tanggapan manajemen, bukti tindak lanjut). Setiap item berbentuk array siap tampil.
 */
class DocumentCatalog
{
    private const UPLOAD_RELATIONS = ['engagement', 'auditPlan', 'finding', 'recommendation', 'uploader', 'editor', 'locker'];

    /** Dokumen audit (KKP, DTS, Laporan, tanggapan, lampirannya) hanya untuk nama di SPT-nya (App\Support\AuditAccess). */
    public static function all(User $user): Collection
    {
        return collect()
            ->merge(static::uploaded($user))
            ->merge(static::auditPlans())
            ->merge(static::spts())
            ->merge(static::riskRegisters())
            ->merge(static::workingPapers($user))
            ->merge(static::draftReports($user))
            ->merge(static::finalReports($user))
            ->merge(static::managementResponses($user))
            ->merge(static::followUpEvidence())
            ->sortByDesc(fn ($doc) => $doc['date'].'|'.$doc['key'])
            ->values();
    }

    private static function item(array $data): array
    {
        return $data + ['download' => null, 'source' => 'Upload', 'file' => null, 'related_url' => null, 'id' => null, 'folder' => null,
            'kind' => 'module', 'can' => false, 'details' => null, 'modified_by' => $data['by'] ?? '-', 'modified' => $data['date'] ?? null, 'locked_by' => null];
    }

    /** Dokumen unggahan (versi terbaru saja). */
    private static function uploaded(User $user): Collection
    {
        return AuditDocument::with(self::UPLOAD_RELATIONS)->visibleTo($user)->whereNull('superseded_at')->get()
            ->map(fn (AuditDocument $d) => static::uploadedItem($d, $user));
    }

    /** Isi Trash yang boleh dikelola user (miliknya; Administrator: semua). */
    public static function trashed(User $user): Collection
    {
        return AuditDocument::onlyTrashed()->visibleTo($user)->with([...self::UPLOAD_RELATIONS, 'deleter'])->latest('deleted_at')->get()
            ->filter(fn (AuditDocument $d) => $d->canManage($user))
            ->map(fn (AuditDocument $d) => [
                'modified' => $d->deleted_at->toIso8601String(), 'modified_by' => $d->deleter?->name ?? '-', 'url' => null, 'details' => null, 'download' => null,
                'starred' => false, 'opened' => null,
            ] + static::uploadedItem($d, $user))->values();
    }

    private static function uploadedItem(AuditDocument $d, ?User $user): array
    {
        return static::item([
            'key' => 'doc-'.$d->id,
            'code' => $d->doc_code,
            'title' => $d->title,
            'category' => $d->category,
            'related' => $d->related_label,
            'by' => $d->uploader?->name ?? '-',
            'date' => $d->document_date->toDateString(),
            'version' => $d->version,
            'status' => $d->status,
            'url' => route('documents.open', $d),
            'details' => route('documents.show', $d),
            'download' => route('documents.download', $d),
            'file' => strtoupper($d->extension),
            'id' => $d->id,
            'folder' => $d->folder_id,
            'kind' => match (true) {
                $d->editor_kind !== 'none' => $d->editor_kind,
                in_array($d->extension, ['ppt', 'pptx'], true) => 'slide',
                $d->extension === 'doc' => 'word',
                default => 'file',
            },
            'can' => $user !== null && $d->canManage($user),
            'modified' => ($d->edited_at ?? $d->created_at)->toIso8601String(),
            'modified_by' => ($d->editor ?? $d->uploader)?->name ?? '-',
            'locked_by' => $user && $d->lockedByOther($user) ? ($d->locker?->name ?? 'pengguna lain') : null,
        ]);
    }

    private static function auditPlans(): Collection
    {
        return AuditPlan::with('creator')->get()->map(fn (AuditPlan $p) => static::item([
            'key' => 'plan-'.$p->id,
            'code' => $p->nomor_pkpt,
            'title' => $p->title,
            'category' => 'Annual Audit',
            'related' => $p->nomor_pkpt,
            'by' => $p->creator?->name ?? '-',
            'date' => $p->created_at->toDateString(),
            'version' => 'v1.0',
            'status' => match ($p->status) {
                'Draft' => 'Draft',
                'Proposed' => 'In Review',
                default => 'Final',
            },
            'url' => route('audit-plans.show', $p),
            'source' => 'Annual Audit',
        ]));
    }

    private static function spts(): Collection
    {
        return Spt::with(['auditPlan', 'creator', 'engagements'])->get()->map(fn (Spt $s) => static::item([
            'key' => 'spt-'.$s->id,
            'code' => $s->nomor_surat,
            'title' => 'Surat Perintah Tugas — '.($s->perihal ?: $s->nomor_surat),
            'category' => 'Surat Tugas',
            'related' => $s->engagements->first()?->engagement_code ?? $s->auditPlan?->nomor_pkpt ?? $s->nomor_surat,
            'by' => $s->creator?->name ?? '-',
            'date' => $s->tanggal_surat?->toDateString() ?? $s->created_at->toDateString(),
            'version' => 'v1.0',
            'status' => match ($s->status) {
                'APPROVED' => 'Final',
                'REVIEW', 'PENDING_APPROVAL' => 'In Review',
                default => 'Draft',
            },
            'url' => route('spt.show', $s),
            'download' => $s->status === 'APPROVED' ? route('spt.pdf', $s) : null,
            'source' => 'Surat Perintah Tugas',
        ]));
    }

    /** Satu register risiko per tahun. */
    private static function riskRegisters(): Collection
    {
        return RiskAssessment::with('creator')->get()
            ->groupBy(fn ($r) => $r->year ?? $r->created_at->year)
            ->map(function (Collection $risks, $year) {
                $latest = $risks->sortByDesc('updated_at')->first();

                return static::item([
                    'key' => 'risk-'.$year,
                    'code' => 'RA-'.$year,
                    'title' => "Risk Assessment Register {$year}",
                    'category' => 'Risk Assessment',
                    'related' => $risks->count().' risiko · '.$risks->pluck('department_id')->filter()->unique()->count().' Group Divisi',
                    'by' => $latest->creator?->name ?? '-',
                    'date' => $latest->updated_at->toDateString(),
                    'version' => 'v1.0',
                    'status' => 'Final',
                    'url' => route('risk-assessments.index'),
                    'source' => 'Risk Assessment',
                ]);
            })->values();
    }

    private static function workingPapers(User $user): Collection
    {
        return WorkingPaper::with(['engagement', 'preparer', 'attachments'])->visibleTo($user)->get()->map(fn (WorkingPaper $w) => static::item([
            'key' => 'wp-'.$w->id,
            'code' => $w->wp_code,
            'title' => $w->title,
            'category' => 'Kertas Kerja Pemeriksaan',
            'related' => $w->engagement?->engagement_code ?? '-',
            'by' => $w->preparer?->name ?? '-',
            'date' => $w->prepared_date->toDateString(),
            'version' => 'v1.0',
            'status' => ['In Progress' => 'Draft', 'In Review' => 'In Review', 'Reviewed' => 'Reviewed'][$w->status] ?? 'Draft',
            'url' => route('working-papers.show', $w),
            'download' => $w->attachments->first()?->viewerData()['download'] ?? route('working-papers.print', $w),
            'file' => $w->file_extension,
            'source' => 'Kertas Kerja Pemeriksaan',
        ]));
    }

    /** Satu DTS per engagement. */
    private static function draftReports(User $user): Collection
    {
        return Finding::with(['engagement', 'createdBy'])->visibleTo($user)->whereNotNull('audit_engagement_id')->orderBy('id')->get()
            ->groupBy('audit_engagement_id')
            ->map(function (Collection $findings) {
                $first = $findings->first();
                $stages = $findings->pluck('dts_stage');

                return static::item([
                    'key' => 'dts-'.$first->audit_engagement_id,
                    'code' => 'DTS · '.$first->engagement?->engagement_code,
                    'title' => 'Daftar Temuan Sementara — '.($first->engagement?->title ?? '-'),
                    'category' => 'Draft Report',
                    'related' => $first->engagement?->engagement_code ?? '-',
                    'by' => $first->createdBy?->name ?? '-',
                    'date' => $findings->max('updated_at')->toDateString(),
                    'version' => 'v1.'.max(0, $findings->count() - 1),
                    'status' => $stages->every(fn ($s) => in_array($s, ['Persetujuan', 'Ditolak'], true)) ? 'Final'
                        : ($stages->contains('Persetujuan DTS') || $stages->contains('Persetujuan') ? 'In Review' : 'Draft'),
                    'url' => route('findings.show', $first),
                    'download' => route('findings.print', $first),
                    'source' => 'Daftar Temuan Sementara',
                ]);
            })->values();
    }

    private static function finalReports(User $user): Collection
    {
        return Lhp::with(['spt.engagements', 'creator'])->visibleTo($user)->get()->map(fn (Lhp $l) => static::item([
            'key' => 'lhp-'.$l->id,
            'code' => $l->nomor_lhp,
            'title' => $l->judul_lhp,
            'category' => 'Final Report',
            'related' => $l->spt?->engagements->first()?->engagement_code ?? $l->nomor_lhp,
            'by' => $l->creator?->name ?? '-',
            'date' => $l->tanggal_lhp?->toDateString() ?? $l->created_at->toDateString(),
            'version' => 'v1.0',
            'status' => match ($l->status) {
                'FINAL', 'APPROVED' => 'Final',
                'PENDING_APPROVAL' => 'In Review',
                default => 'Draft',
            },
            'url' => route('lhps.show', $l),
            'source' => 'Reports (LHP)',
        ]));
    }

    /** Tanggapan auditee saat exit meeting (kolom KOMENTAR PEJABAT pada DTS). */
    private static function managementResponses(User $user): Collection
    {
        return Finding::with(['engagement', 'department'])->visibleTo($user)->whereNotNull('tanggapan_auditee')->where('tanggapan_auditee', '!=', '')->get()
            ->map(fn (Finding $f) => static::item([
                'key' => 'resp-'.$f->id,
                'code' => $f->nomor_dts,
                'title' => 'Tanggapan Manajemen — '.$f->title,
                'category' => 'Management Response',
                'related' => $f->engagement?->engagement_code ?? $f->nomor_dts,
                'by' => $f->pic ?: ($f->department?->name ?? '-'),
                'date' => $f->updated_at->toDateString(),
                'version' => 'v1.0',
                'status' => $f->dts_stage === 'Persetujuan' ? 'Final' : 'Draft',
                'url' => route('findings.show', $f),
                'download' => route('findings.print', $f),
                'source' => 'Daftar Temuan Sementara',
            ]));
    }

    /** Hasil verifikasi penyelesaian rekomendasi (Closed). */
    private static function followUpEvidence(): Collection
    {
        return Recommendation::with(['finding.engagement', 'closer'])->where('status', 'Closed')->whereNotNull('closure_note')->get()
            ->map(fn (Recommendation $r) => static::item([
                'key' => 'rec-'.$r->id,
                'code' => $r->rec_code,
                'title' => 'Verifikasi Tindak Lanjut '.$r->rec_code.' — '.($r->finding?->title ?? '-'),
                'category' => 'Follow Up Evidence',
                'related' => $r->finding?->engagement?->engagement_code ?? $r->finding?->nomor_dts ?? '-',
                'by' => $r->closer?->name ?? '-',
                'date' => ($r->closed_at ?? $r->updated_at)->toDateString(),
                'version' => 'v1.0',
                'status' => 'Final',
                'url' => route('recommendations.show', $r),
                'source' => 'Recommendations',
            ]));
    }

    /** Pilihan "Related Audit" pada form unggah. */
    public static function relatedOptions(User $user): array
    {
        return [
            'engagements' => AuditEngagement::orderByDesc('start_date')->get(['id', 'engagement_code', 'title', 'audit_plan_id']),
            'plans' => AuditPlan::orderByDesc('fiscal_year')->orderBy('nomor_pkpt')->get(['id', 'nomor_pkpt', 'title']),
            'findings' => Finding::visibleTo($user)->orderBy('nomor_dts')->get(['id', 'nomor_dts', 'title', 'audit_engagement_id']),
            'recommendations' => Recommendation::with('finding:id,audit_engagement_id,title')->orderBy('rec_code')->get(['id', 'rec_code', 'finding_id', 'pic']),
        ];
    }
}
