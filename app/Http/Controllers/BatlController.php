<?php

namespace App\Http\Controllers;

use App\Models\Batl;
use App\Models\Spt;
use App\Notifications\AuditActivity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Berita Acara Tindak Lanjut (BATL): Draft disusun Penyelia SPT, disetujui Penanggungjawab SPT.
 */
class BatlController extends Controller
{
    private const ONLY_PENYELIA = 'Draft BATL hanya dapat disusun oleh Penyelia pada SPT yang sudah disetujui.';

    public function index(Request $request)
    {
        return view('batl.index', [
            'batls' => Batl::with(['spt', 'creator', 'approver'])->latest()->get(),
            'canCreate' => Batl::creatableSpts($request->user())->isNotEmpty(),
        ]);
    }

    public function create(Request $request)
    {
        $spts = Batl::creatableSpts($request->user());
        abort_if($spts->isEmpty(), 403, self::ONLY_PENYELIA);

        return view('batl.form', ['batl' => null, 'spts' => $spts]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $spt = Spt::findOrFail($validated['spt_id']);
        abort_unless(Batl::canCreateFromSpt($spt, $request->user()), 403, self::ONLY_PENYELIA);

        $batl = Batl::create($validated + ['nomor_batl' => Batl::nextNumber(), 'status' => 'DRAFT', 'created_by' => $request->user()->id]);
        $this->notify($batl, 'Draft BATL disusun', "disusun oleh {$request->user()->name}", ['penanggungjawab', 'ketuaTim']);

        return redirect()->route('batls.show', $batl)->with('status', "Draft BATL {$batl->nomor_batl} tersimpan. Ajukan untuk persetujuan Penanggungjawab bila sudah lengkap.");
    }

    public function show(Request $request, Batl $batl)
    {
        $batl->load(['spt.department', 'spt.penanggungjawab', 'spt.penyelia', 'creator', 'approver']);
        $user = $request->user();

        return view('batl.show', [
            'batl' => $batl,
            'recommendations' => $batl->recommendations(),
            'canEdit' => $batl->canEdit($user),
            'canSubmit' => $batl->canSubmit($user),
            'canApprove' => $batl->canApprove($user),
        ]);
    }

    /** Ubah BATL: Penyelia selama masih Draft, Administrator kapan saja. */
    public function edit(Request $request, Batl $batl)
    {
        abort_unless($batl->canEdit($request->user()), 403, 'BATL hanya dapat diubah oleh Penyelia selama masih Draft.');

        return view('batl.form', ['batl' => $batl, 'spts' => Spt::whereKey($batl->spt_id)->get()]);
    }

    public function update(Request $request, Batl $batl)
    {
        abort_unless($batl->canEdit($request->user()), 403, 'BATL hanya dapat diubah oleh Penyelia selama masih Draft.');

        $validated = $this->validated($request);
        unset($validated['spt_id']); // SPT rujukan tidak berpindah
        $batl->update($validated);

        return redirect()->route('batls.show', $batl)->with('status', "BATL {$batl->nomor_batl} berhasil diperbarui.");
    }

    /** Hapus BATL (Administrator). */
    public function destroy(Batl $batl)
    {
        $batl->delete();

        return redirect()->route('batls.index')->with('status', "BATL {$batl->nomor_batl} dihapus.");
    }

    /**
     * Alur persetujuan: submit (Penyelia: Draft → Menunggu Persetujuan), approve (Penanggungjawab → Disetujui),
     * return (Penanggungjawab → kembali Draft, wajib catatan).
     */
    public function workflow(Request $request, Batl $batl)
    {
        $user = $request->user();
        $validated = $request->validate([
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);
        $note = $validated['note'] ?? null;

        switch ($validated['action']) {
            case 'submit':
                abort_unless($batl->canSubmit($user), 403, 'Draft BATL diajukan oleh Penyelia SPT.');
                $batl->update(['status' => 'PENDING_APPROVAL', 'submitted_at' => now(), 'approval_note' => null]);
                $this->notify($batl, 'BATL menunggu persetujuan', 'diajukan Penyelia untuk persetujuan Penanggungjawab', ['penanggungjawab', 'ketuaTim'], important: true);
                $message = "BATL {$batl->nomor_batl} diajukan untuk persetujuan Penanggungjawab.";
                break;

            case 'approve':
                abort_unless($batl->canApprove($user), 403, 'Persetujuan BATL merupakan kewenangan Penanggungjawab.');
                $batl->update(['status' => 'APPROVED', 'approved_by' => $user->id, 'approved_at' => now(), 'approval_note' => $note]);
                $this->notify($batl, 'BATL disetujui', 'telah disetujui Penanggungjawab', ['penyelia', 'ketuaTim', 'anggotaTim']);
                $message = "BATL {$batl->nomor_batl} disetujui.";
                break;

            default:
                abort_unless($batl->canApprove($user), 403, 'Pengembalian BATL merupakan kewenangan Penanggungjawab.');
                if (blank($note)) {
                    throw ValidationException::withMessages(['note' => 'Jelaskan perbaikan yang diperlukan.']);
                }
                $batl->update(['status' => 'DRAFT', 'approval_note' => $note]);
                $this->notify($batl, 'BATL dikembalikan untuk perbaikan', "Catatan: {$note}", ['penyelia', 'ketuaTim'], important: true);
                $message = "BATL {$batl->nomor_batl} dikembalikan ke Draft.";
        }

        return redirect()->route('batls.show', $batl)->with('status', $message);
    }

    /** Notifikasi ke pemegang peran SPT (relasi Spt: penanggungjawab, penyelia, ketuaTim, anggotaTim). */
    private function notify(Batl $batl, string $title, string $text, array $roles, bool $important = false): void
    {
        $spt = $batl->spt()->with(['penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim'])->first();
        $recipients = collect($roles)->flatMap(fn ($role) => collect([$spt?->{$role}])->flatten())->filter()->unique('id')->all();

        (new AuditActivity(
            'followup',
            $title,
            "{$batl->nomor_batl} — {$batl->judul_batl}: {$text}".($spt ? " (SPT {$spt->nomor_surat})" : '').'.',
            route('batls.show', $batl),
            important: $important,
        ))->sendTo(...$recipients);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'spt_id' => 'required|exists:spts,id',
            'judul_batl' => 'required|string|max:255',
            'tanggal_batl' => 'required|date',
            'uraian' => 'nullable|string|max:10000',
            'kesimpulan' => 'nullable|string|max:10000',
        ], [
            'spt_id.required' => 'SPT rujukan wajib dipilih.',
            'judul_batl.required' => 'Judul BATL wajib diisi.',
            'tanggal_batl.required' => 'Tanggal BATL wajib diisi.',
        ]);
    }
}
