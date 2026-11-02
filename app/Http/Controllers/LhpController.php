<?php

namespace App\Http\Controllers;

use App\Models\Lhp;
use App\Models\Spt;
use App\Notifications\AuditActivity;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Laporan Hasil Pemeriksaan (LHP) & Matriks Tindak Lanjut (MTL): Draft disusun Penyelia SPT, disetujui Penanggungjawab SPT.
 * Dokumen mengikuti format LHP resmi; isi awal disinkronkan dari SPT, Audit Program, dan DTS.
 */
class LhpController extends Controller
{
    private const ONLY_PENYELIA = 'Draft LHP hanya dapat disusun oleh Penyelia pada SPT yang sudah disetujui.';

    public function index(Request $request)
    {
        $lhps = Lhp::with(['spt.department', 'creator', 'approver'])->latest()->get();

        return view('lhp.index', ['lhps' => $lhps, 'canCreate' => Lhp::creatableSpts($request->user())->isNotEmpty()]);
    }

    /** Form Draft LHP; isi awal disinkronkan dari SPT terpilih (?spt=), Audit Program, dan DTS-nya. */
    public function create(Request $request)
    {
        $spts = Lhp::creatableSpts($request->user());
        abort_if($spts->isEmpty(), 403, self::ONLY_PENYELIA);

        $spt = $spts->firstWhere('id', (int) $request->query('spt')) ?? $spts->first();
        $lhp = new Lhp(Lhp::defaultsFromSpt($spt) + ['spt_id' => $spt->id, 'nomor_lhp' => Lhp::nextNumber(), 'tanggal_lhp' => now()]);

        return view('lhp.create', ['lhp' => $lhp, 'spts' => $spts, 'synced' => true]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $spt = Spt::findOrFail($validated['spt_id']);
        abort_unless(Lhp::canCreateFromSpt($spt, $request->user()), 403, self::ONLY_PENYELIA);

        $lhp = new Lhp($validated + ['status' => 'DRAFT', 'created_by' => $request->user()->id]);
        $lhp->nomor_lhp = $validated['nomor_lhp'] ?? Lhp::nextNumber();
        $this->storeSuratKuasa($request, $lhp);
        $lhp->save();
        $this->notify($lhp, 'Draft LHP disusun', "disusun oleh {$request->user()->name}", ['penanggungjawab', 'ketuaTim']);

        return redirect()->route('lhps.show', $lhp)->with('status', "Draft LHP {$lhp->nomor_lhp} tersimpan. Ajukan untuk persetujuan Penanggungjawab bila sudah lengkap.");
    }

    public function show(Request $request, Lhp $lhp)
    {
        $lhp->load(['spt.department', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim', 'creator', 'approver']);
        $user = $request->user();

        return view('lhp.show', [
            'lhp' => $lhp,
            'mtlRows' => $lhp->mtlRows(),
            'canEdit' => $lhp->canEdit($user),
            'canSubmit' => $lhp->canSubmit($user),
            'canApprove' => $lhp->canApprove($user),
            'canManageMtl' => ! $lhp->isApproved() && ($lhp->isPenyelia($user) || $user->isAdministrator()),
        ]);
    }

    /** Dokumen LHP siap cetak (A4; Matriks Tindak Lanjut lanskap). */
    public function print(Lhp $lhp)
    {
        $lhp->load(['spt.department', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim']);

        return view('lhp.print', ['lhp' => $lhp, 'mtlRows' => $lhp->mtlRows()]);
    }

    /**
     * Ubah LHP: Penyelia selama masih Draft, Administrator kapan saja.
     * ?sync=1 memuat ulang isi dari SPT, Audit Program, dan DTS (baru tersimpan setelah form disimpan).
     */
    public function edit(Request $request, Lhp $lhp)
    {
        abort_unless($lhp->canEdit($request->user()), 403, 'LHP hanya dapat diubah oleh Penyelia selama masih Draft.');

        $synced = $request->boolean('sync') && $lhp->spt;
        if ($synced) {
            $lhp->fill(array_filter(Lhp::defaultsFromSpt($lhp->spt), fn ($value) => filled($value)));
        }

        return view('lhp.create', ['lhp' => $lhp, 'spts' => Spt::whereKey($lhp->spt_id)->get(), 'synced' => $synced]);
    }

    public function update(Request $request, Lhp $lhp)
    {
        abort_unless($lhp->canEdit($request->user()), 403, 'LHP hanya dapat diubah oleh Penyelia selama masih Draft.');

        $validated = $this->validated($request, $lhp);
        unset($validated['spt_id']); // SPT rujukan tidak berpindah
        $lhp->fill($validated);
        if ($request->boolean('remove_surat_kuasa') && $lhp->surat_kuasa_path) {
            Storage::disk(Lhp::IMAGE_DISK)->delete($lhp->surat_kuasa_path);
            $lhp->fill(['surat_kuasa_path' => null, 'surat_kuasa_name' => null]);
        }
        $this->storeSuratKuasa($request, $lhp);
        $lhp->save();

        return redirect()->route('lhps.show', $lhp)->with('status', "LHP {$lhp->nomor_lhp} berhasil diperbarui.");
    }

    public function destroy(Lhp $lhp)
    {
        if ($lhp->surat_kuasa_path) {
            Storage::disk(Lhp::IMAGE_DISK)->delete($lhp->surat_kuasa_path);
        }
        $lhp->delete();

        return redirect()->route('lhps.index')->with('status', "LHP {$lhp->nomor_lhp} dihapus.");
    }

    /**
     * Alur persetujuan: submit (Penyelia: Draft → Menunggu Persetujuan), approve (Penanggungjawab → Disetujui),
     * return (Penanggungjawab → kembali Draft, wajib catatan).
     */
    public function workflow(Request $request, Lhp $lhp)
    {
        $user = $request->user();
        $validated = $request->validate([
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);
        $note = $validated['note'] ?? null;

        switch ($validated['action']) {
            case 'submit':
                abort_unless($lhp->canSubmit($user), 403, 'Draft LHP diajukan oleh Penyelia SPT.');
                $lhp->update(['status' => 'PENDING_APPROVAL', 'submitted_at' => now(), 'approval_note' => null]);
                $this->notify($lhp, 'LHP menunggu persetujuan', 'diajukan Penyelia untuk persetujuan Penanggungjawab', ['penanggungjawab', 'ketuaTim'], important: true);
                $message = "LHP {$lhp->nomor_lhp} diajukan untuk persetujuan Penanggungjawab.";
                break;

            case 'approve':
                abort_unless($lhp->canApprove($user), 403, 'Persetujuan LHP merupakan kewenangan Penanggungjawab.');
                $lhp->update(['status' => 'APPROVED', 'approved_by' => $user->id, 'approved_at' => now(), 'approval_note' => $note]);
                $this->notify($lhp, 'LHP disetujui', 'LHP & MTL telah disetujui Penanggungjawab dan diterbitkan', ['penyelia', 'ketuaTim', 'anggotaTim']);
                $message = "LHP {$lhp->nomor_lhp} disetujui.";
                break;

            default:
                abort_unless($lhp->canApprove($user), 403, 'Pengembalian LHP merupakan kewenangan Penanggungjawab.');
                if (blank($note)) {
                    throw ValidationException::withMessages(['note' => 'Jelaskan perbaikan yang diperlukan.']);
                }
                $lhp->update(['status' => 'DRAFT', 'approval_note' => $note]);
                $this->notify($lhp, 'LHP dikembalikan untuk perbaikan', "Catatan: {$note}", ['penyelia', 'ketuaTim'], important: true);
                $message = "LHP {$lhp->nomor_lhp} dikembalikan ke Draft.";
        }

        return redirect()->route('lhps.show', $lhp)->with('status', $message);
    }

    /** Unggah gambar dari editor LHP (tangkapan layar, tabel bukti): hanya penyusun LHP. */
    public function uploadImage(Request $request)
    {
        abort_unless(Lhp::creatableSpts($request->user())->isNotEmpty(), 403, self::ONLY_PENYELIA);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:png,jpg,jpeg,gif,webp']], [
            'file.mimes' => 'Gambar harus berformat PNG, JPG, GIF, atau WEBP.',
            'file.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $file = $request->file('file');
        $name = Str::random(32).'.'.strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $file->storeAs(Lhp::IMAGE_DIR, $name, Lhp::IMAGE_DISK);

        return response()->json(['location' => route('lhps.images.show', $name, false)]);
    }

    /** Gambar pada isi LHP (hanya untuk user yang login). */
    public function image(string $file)
    {
        $path = Lhp::IMAGE_DIR.'/'.$file;
        abort_unless(Storage::disk(Lhp::IMAGE_DISK)->exists($path), 404);

        return response()->file(Storage::disk(Lhp::IMAGE_DISK)->path($path), ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Lampiran 2: Surat Kuasa yang diunggah. */
    public function suratKuasa(Lhp $lhp)
    {
        abort_unless($lhp->surat_kuasa_path && Storage::disk(Lhp::IMAGE_DISK)->exists($lhp->surat_kuasa_path), 404);

        return response()->file(Storage::disk(Lhp::IMAGE_DISK)->path($lhp->surat_kuasa_path), [
            'Content-Disposition' => 'inline; filename="'.addslashes($lhp->surat_kuasa_name ?: 'surat-kuasa').'"',
        ]);
    }

    private function storeSuratKuasa(Request $request, Lhp $lhp): void
    {
        if (! $file = $request->file('surat_kuasa')) {
            return;
        }
        if ($lhp->surat_kuasa_path) {
            Storage::disk(Lhp::IMAGE_DISK)->delete($lhp->surat_kuasa_path);
        }
        $lhp->surat_kuasa_name = $file->getClientOriginalName();
        $lhp->surat_kuasa_path = $file->storeAs('lhp-surat-kuasa', Str::random(32).'.'.strtolower($file->getClientOriginalExtension()), Lhp::IMAGE_DISK);
    }

    /** Notifikasi ke pemegang peran SPT (relasi Spt: penanggungjawab, penyelia, ketuaTim, anggotaTim). */
    private function notify(Lhp $lhp, string $title, string $text, array $roles, bool $important = false): void
    {
        $spt = $lhp->spt()->with(['penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim'])->first();
        $recipients = collect($roles)->flatMap(fn ($role) => collect([$spt?->{$role}])->flatten())->filter()->unique('id')->all();

        (new AuditActivity(
            'lhp',
            $title,
            "{$lhp->nomor_lhp} — {$lhp->judul_lhp}: {$text}".($spt ? " (SPT {$spt->nomor_surat})" : '').'.',
            route('lhps.show', $lhp),
            important: $important,
        ))->sendTo(...$recipients);
    }

    private function validated(Request $request, ?Lhp $lhp = null): array
    {
        $rich = array_fill_keys(array_keys(Lhp::RICH_FIELDS), ['nullable', 'string', 'max:2000000']);

        $validated = $request->validate([
            'spt_id' => 'required|exists:spts,id',
            'nomor_lhp' => ['nullable', 'string', 'max:100', Rule::unique('lhps', 'nomor_lhp')->ignore($lhp?->id)],
            'judul_lhp' => 'required|string|max:255',
            'tanggal_lhp' => 'required|date',
            'kepada' => 'nullable|string|max:255',
            'tembusan' => 'nullable|string|max:255',
            'dari' => 'nullable|string|max:255',
            'lampiran_surat' => 'nullable|string|max:1000',
            'penutup' => 'nullable|string|max:2000',
            'signer_title' => 'nullable|string|max:255',
            'signer_name' => 'nullable|string|max:255',
            'surat_kuasa' => ['nullable', 'file', 'max:10240', 'mimes:'.implode(',', Lhp::SURAT_KUASA_TYPES)],
        ] + $rich, [
            'spt_id.required' => 'SPT rujukan wajib dipilih.',
            'judul_lhp.required' => 'Perihal / judul LHP wajib diisi.',
            'tanggal_lhp.required' => 'Tanggal LHP wajib diisi.',
            'nomor_lhp.unique' => 'Nomor LHP sudah dipakai.',
            'surat_kuasa.mimes' => 'Surat Kuasa harus berformat PDF, PNG, atau JPG.',
            'surat_kuasa.max' => 'Ukuran Surat Kuasa maksimal 10 MB.',
        ]);
        unset($validated['surat_kuasa']);
        if (blank($validated['nomor_lhp'] ?? null)) {
            unset($validated['nomor_lhp']);
        }
        foreach (array_keys(Lhp::RICH_FIELDS) as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = RichText::clean($validated[$field], images: true);
            }
        }

        return $validated;
    }
}
