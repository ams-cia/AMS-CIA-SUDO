<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Notifications\AuditActivity;
use Illuminate\Http\Request;

class TindakLanjutController extends Controller
{
    public function index()
    {
        $findings = Finding::with(['spt', 'department', 'assignedTo', 'recommendations'])->whereNotNull('rekomendasi')->latest()->get();

        // Status pemantauan (Open / In Progress / Overdue / Closed) mengikuti Finding::follow_up_status
        $counts = $findings->countBy(fn (Finding $finding) => $finding->follow_up_status);

        return view('tindak-lanjut.index', [
            'findings' => $findings,
            // Tautan "Lihat DTS" hanya bagi nama di SPT temuan
            'openable' => Finding::visibleTo(request()->user())->pluck('id')->all(),
            'counts' => collect(Finding::FOLLOW_UP_STATUSES)->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)]),
            'divisions' => $findings->pluck('department')->filter()->unique('id')->sortBy('name')->values(),
        ]);
    }

    public function updateStatus(Request $request, Finding $finding)
    {
        $validated = $request->validate([
            'status' => 'required|in:DTS_DRAFT,DTS_ISSUED,EXIT_MEETING,LHP_FINAL,CLOSED,OVERDUE',
            'tanggapan_auditee' => 'nullable|string',
        ]);

        $finding->update($validated);

        // Temuan ditutup dari Follow Up → seluruh rekomendasinya ikut Closed
        if ($finding->wasChanged('status') && $finding->status === 'CLOSED') {
            $finding->recommendations()->where('status', '!=', 'Closed')->get()->each(fn ($recommendation) => $recommendation->update([
                'status' => 'Closed',
                'closed_at' => now(),
                'closed_by' => $request->user()->id,
                'closure_note' => 'Ditutup melalui Follow Up temuan '.$finding->nomor_dts.'.',
            ]));
        }

        if ($finding->wasChanged('status')) {
            $finding->load(['createdBy', 'assignedTo']);
            (new AuditActivity(
                'followup',
                'Status tindak lanjut diperbarui',
                "{$finding->nomor_dts} — {$finding->title}: status kini {$finding->status}.",
                route('findings.show', $finding),
                important: $finding->status === 'OVERDUE',
            ))->sendTo($finding->createdBy, $finding->assignedTo);
        }

        return redirect()->route('tindak-lanjut.index')->with('status', 'Status Tindak Lanjut rekomendasi berhasil diperbarui.');
    }
}
