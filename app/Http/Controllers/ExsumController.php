<?php

namespace App\Http\Controllers;

use App\Models\Exsum;
use App\Models\Lhp;
use App\Notifications\AuditActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Executive Summary (EXSUM, DA-010) — dibuat dari menu Laporan Audit untuk Laporan PKPT yang sudah disetujui.
 * Disusun & difinalkan Penanggungjawab SPT; setelah Final, EXSUM bertanda tangan basah dapat diunggah (Completed).
 */
class ExsumController extends Controller
{
    private const ONLY_PJ = 'EXSUM hanya dapat disusun oleh Penanggungjawab pada SPT PKPT terkait, setelah Laporan Audit disetujui.';

    public function create(Request $request)
    {
        abort_unless(Exsum::ready(), 404);
        $lhp = Lhp::with(['spt.penanggungjawab'])->findOrFail((int) $request->query('lhp'));
        abort_unless($lhp->isVisibleTo($request->user()), 403);
        if ($existing = Exsum::where('lhp_id', $lhp->id)->first()) {
            return redirect()->route('exsums.show', $existing);
        }
        abort_unless(Exsum::canCreateFor($lhp, $request->user()), 403, self::ONLY_PJ);

        return view('exsum.form', [
            'exsum' => new Exsum(Exsum::defaultsFromLhp($lhp)),
            'lhp' => $lhp,
            'items' => Exsum::itemDefaults($lhp),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Exsum::ready(), 404);
        $lhp = Lhp::with('spt')->findOrFail((int) $request->input('lhp_id'));
        abort_unless(Exsum::canCreateFor($lhp, $request->user()), 403, self::ONLY_PJ);

        $validated = $this->validated($request);
        $exsum = Exsum::create($validated['fields'] + [
            'lhp_id' => $lhp->id,
            'spt_id' => $lhp->spt_id,
            'status' => 'DRAFT',
            'created_by' => $request->user()->id,
        ]);
        $this->saveItems($exsum, $validated['items']);

        return $this->afterSave($request, $exsum, "Draft EXSUM {$exsum->nomor} tersimpan.");
    }

    public function show(Request $request, Exsum $exsum)
    {
        $exsum->load(['lhp', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'items.finding', 'creator', 'finalizer', 'signedUploader']);
        $user = $request->user();

        return view('exsum.show', [
            'exsum' => $exsum,
            'canEdit' => $exsum->canEdit($user),
            'canFinalize' => $exsum->canFinalize($user),
            'canUploadSigned' => $exsum->canUploadSigned($user),
            'problems' => $exsum->isFinal() ? [] : $exsum->finalizeProblems(),
        ]);
    }

    public function print(Exsum $exsum)
    {
        $exsum->load(['lhp', 'spt', 'items']);

        return view('exsum.print', ['exsum' => $exsum]);
    }

    public function edit(Request $request, Exsum $exsum)
    {
        abort_unless($exsum->canEdit($request->user()), 403, 'EXSUM hanya dapat diubah oleh Penanggungjawab selama masih Draft.');
        $exsum->load(['lhp.spt', 'items.finding']);

        $items = $exsum->items->map(fn ($item) => [
            'finding_id' => $item->finding_id,
            'judul' => (string) ($item->finding?->title ?? 'Temuan'),
            'code' => $item->finding?->nomor_dts,
            'risk' => $item->finding?->risk_level,
            'poin' => (string) $item->poin,
            'uic' => (string) $item->uic,
            'rekomendasi' => (string) $item->rekomendasi,
            'rating' => $item->rating,
        ]);

        return view('exsum.form', ['exsum' => $exsum, 'lhp' => $exsum->lhp, 'items' => $items]);
    }

    public function update(Request $request, Exsum $exsum)
    {
        abort_unless($exsum->canEdit($request->user()), 403, 'EXSUM hanya dapat diubah oleh Penanggungjawab selama masih Draft.');

        $validated = $this->validated($request, $exsum);
        $exsum->update($validated['fields']);
        $this->saveItems($exsum, $validated['items']);

        return $this->afterSave($request, $exsum, "EXSUM {$exsum->nomor} berhasil diperbarui.");
    }

    /** Finalkan EXSUM (Penanggungjawab): seluruh temuan wajib diberi rating dan lesson learned wajib diisi. */
    public function finalize(Request $request, Exsum $exsum)
    {
        abort_unless($exsum->canFinalize($request->user()), 403, 'EXSUM difinalkan oleh Penanggungjawab selama masih Draft.');
        if ($problems = $exsum->finalizeProblems()) {
            return redirect()->route('exsums.show', $exsum)->with('error', 'EXSUM belum dapat difinalkan: '.implode(' ', $problems));
        }

        $exsum->update(['status' => 'FINAL', 'finalized_at' => now(), 'finalized_by' => $request->user()->id]);
        $this->notify($exsum, 'EXSUM difinalkan', "Executive Summary difinalkan oleh {$request->user()->name}", ['penyelia', 'ketuaTim', 'anggotaTim']);

        return redirect()->route('exsums.show', $exsum)->with('status', "EXSUM {$exsum->nomor} difinalkan. Unggah EXSUM yang sudah ditandatangani basah agar berstatus Completed.");
    }

    public function destroy(Exsum $exsum)
    {
        if ($exsum->signed_file_path) {
            Storage::disk(Exsum::SIGNED_DISK)->delete($exsum->signed_file_path);
        }
        $exsum->delete();

        return redirect()->route('lhps.index')->with('status', "EXSUM {$exsum->nomor} dihapus.");
    }

    /** Unggah / ganti EXSUM bertanda tangan basah → Completed. */
    public function uploadSigned(Request $request, Exsum $exsum)
    {
        abort_unless($exsum->canUploadSigned($request->user()), 403, 'EXSUM bertanda tangan diunggah oleh Penanggungjawab setelah EXSUM difinalkan.');
        $types = strtoupper(implode(', ', Exsum::SIGNED_TYPES));
        $validator = Validator::make($request->all(), [
            'signed_file' => ['required', 'file', 'max:10240', 'mimes:'.implode(',', Exsum::SIGNED_TYPES)],
        ], [
            'signed_file.required' => 'Pilih file EXSUM yang sudah ditandatangani.',
            'signed_file.mimes' => "EXSUM bertanda tangan harus berformat {$types}.",
            'signed_file.max' => 'Ukuran file maksimal 10 MB.',
        ]);
        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $file = $request->file('signed_file');
        $first = blank($exsum->signed_file_path);
        if (! $first) {
            Storage::disk(Exsum::SIGNED_DISK)->delete($exsum->signed_file_path);
        }
        $exsum->update([
            'signed_file_path' => $file->storeAs('exsum-signed', Str::random(32).'.'.strtolower($file->getClientOriginalExtension()), Exsum::SIGNED_DISK),
            'signed_file_name' => $file->getClientOriginalName(),
            'signed_uploaded_by' => $request->user()->id,
            'signed_uploaded_at' => now(),
        ]);
        $this->notify($exsum, $first ? 'EXSUM selesai (Completed)' : 'EXSUM bertanda tangan diganti',
            "EXSUM bertanda tangan diunggah oleh {$request->user()->name}", ['penanggungjawab', 'penyelia', 'ketuaTim']);

        return back()->with('status', "EXSUM bertanda tangan {$exsum->nomor} berhasil diunggah. EXSUM berstatus Completed.");
    }

    public function signed(Exsum $exsum)
    {
        $disk = Storage::disk(Exsum::SIGNED_DISK);
        abort_unless($exsum->signed_file_path && $disk->exists($exsum->signed_file_path), 404);

        return response()->file($disk->path($exsum->signed_file_path), [
            'Content-Disposition' => 'inline; filename="'.addslashes($exsum->signed_file_name ?: 'exsum-bertanda-tangan').'"',
        ]);
    }

    /** Simpan lalu (opsional) langsung finalkan — tombol "Simpan & Finalkan" di form. */
    private function afterSave(Request $request, Exsum $exsum, string $message)
    {
        if ($request->input('after') === 'finalize') {
            return $this->finalize($request, $exsum->refresh());
        }

        return redirect()->route('exsums.show', $exsum)->with('status', $message.' Finalkan bila seluruh rating temuan dan lesson learned sudah lengkap.');
    }

    /** @return array{fields: array<string, mixed>, items: array<int, array<string, mixed>>} */
    private function validated(Request $request, ?Exsum $exsum = null): array
    {
        $validated = $request->validate([
            'nomor' => ['required', 'string', 'max:100', Rule::unique('exsums', 'nomor')->ignore($exsum?->id)],
            'tanggal' => ['required', 'date'],
            'kepada' => ['nullable', 'string', 'max:255'],
            'tembusan' => ['nullable', 'string', 'max:255'],
            'dari' => ['nullable', 'string', 'max:255'],
            'perihal' => ['required', 'string', 'max:255'],
            'pembuka' => ['nullable', 'string', 'max:5000'],
            'penutup' => ['nullable', 'string', 'max:2000'],
            'signer_title' => ['nullable', 'string', 'max:255'],
            'signer_name' => ['nullable', 'string', 'max:255'],
            'lesson_learned' => ['nullable', 'string', 'max:20000'],
            'items' => ['nullable', 'array'],
            'items.*.finding_id' => ['nullable', 'integer', 'exists:findings,id'],
            'items.*.poin' => ['nullable', 'string', 'max:20000'],
            'items.*.rating' => ['nullable', Rule::in(Exsum::RATINGS)],
            'items.*.uic' => ['nullable', 'string', 'max:255'],
            'items.*.rekomendasi' => ['nullable', 'string', 'max:20000'],
        ], [
            'nomor.unique' => 'Nomor EXSUM sudah dipakai.',
            'items.*.rating.in' => 'Rating temuan harus High, Moderate, atau Low.',
        ]);

        $items = collect($validated['items'] ?? [])->values()->all();
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'EXSUM harus memuat minimal satu poin hasil pemeriksaan.']);
        }
        unset($validated['items']);

        return ['fields' => $validated, 'items' => $items];
    }

    /** Ganti seluruh poin EXSUM dengan isian form (urutan mengikuti form). */
    private function saveItems(Exsum $exsum, array $items): void
    {
        $exsum->items()->delete();
        foreach (array_values($items) as $index => $item) {
            $exsum->items()->create([
                'finding_id' => $item['finding_id'] ?? null,
                'urutan' => $index + 1,
                'poin' => trim((string) ($item['poin'] ?? '')),
                'rating' => $item['rating'] ?? null,
                'uic' => trim((string) ($item['uic'] ?? '')) ?: null,
                'rekomendasi' => trim((string) ($item['rekomendasi'] ?? '')) ?: null,
            ]);
        }
    }

    /** Notifikasi ke pemegang peran SPT. */
    private function notify(Exsum $exsum, string $title, string $text, array $roles): void
    {
        $spt = $exsum->spt()->with(['penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim'])->first();
        $recipients = collect($roles)->flatMap(fn ($role) => collect([$spt?->{$role}])->flatten())->filter()->unique('id')->all();

        (new AuditActivity(
            'lhp',
            $title,
            "{$exsum->nomor} — {$exsum->perihal}: {$text}".($spt ? " (SPT {$spt->nomor_surat})" : '').'.',
            route('exsums.show', $exsum),
        ))->sendTo(...$recipients);
    }
}
