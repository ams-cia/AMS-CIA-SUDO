<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Notifications\AuditActivity;
use Illuminate\Http\Request;

class TindakLanjutController extends Controller
{
    public function index()
    {
        $findings = Finding::with(['spt', 'department', 'assignedTo'])->whereNotNull('rekomendasi')->latest()->get();

        return view('tindak-lanjut.index', compact('findings'));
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
