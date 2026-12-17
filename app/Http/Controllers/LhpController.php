<?php

namespace App\Http\Controllers;

use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Notifications\AuditActivity;
use App\Support\AuditAccess;
use App\Support\AuditTrail;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Laporan Hasil Pemeriksaan (LHP) & Matriks Tindak Lanjut (MTL): Draft disusun Penyelia SPT, disetujui Penanggungjawab SPT.
 * Dokumen mengikuti format LHP resmi; isi awal disinkronkan dari SPT, Audit Program, dan DTS.
 */
class LhpController extends Controller
{
    private const ONLY_PENYELIA = 'Draft LHP hanya dapat disusun oleh Penyelia pada SPT terkait, setelah temuan DTS SPT tersebut disetujui Penyelia.';

    public function index(Request $request)
    {
        $user = $request->user();
        // exsum.items: panel EXSUM saat nomor Laporan PKPT diklik
        $lhps = Lhp::with(['spt.department', 'spt.penanggungjawab', 'creator', 'approver', ...(Exsum::ready() ? ['exsum.items'] : [])])
            ->visibleTo($user)->latest()->get();

        return view('lhp.index', [
            'lhps' => $lhps,
            // Satu Laporan per SPT: tombol "Buat Draft LHP" nonaktif bila seluruh SPT user sudah dibuatkan Laporan
            'canCreate' => Lhp::availableSpts($user)->isNotEmpty(),
            'allDrafted' => Lhp::draftedSpts($user)->isNotEmpty() && Lhp::availableSpts($user)->isEmpty(),
        ]);
    }

    /** Form Draft LHP; isi awal disinkronkan dari SPT terpilih (?spt=), Audit Program, dan DTS-nya. */
    public function create(Request $request)
    {
        $spts = Lhp::availableSpts($request->user());
        abort_if($spts->isEmpty(), 403, Lhp::draftedSpts($request->user())->isNotEmpty()
            ? 'Laporan untuk seluruh SPT Anda sudah dibuat — satu SPT hanya memiliki satu Laporan.' : self::ONLY_PENYELIA);

        $spt = $spts->firstWhere('id', (int) $request->query('spt')) ?? $spts->first();
        $lhp = new Lhp(Lhp::defaultsFromSpt($spt) + ['spt_id' => $spt->id, 'nomor_lhp' => Lhp::nextNumber(), 'tanggal_lhp' => now()]);

        return view('lhp.create', ['lhp' => $lhp, 'spts' => $spts, 'draftedSpts' => Lhp::draftedSpts($request->user()), 'synced' => true] + $this->uraianData($lhp));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $spt = Spt::findOrFail($validated['spt_id']);
        abort_unless(Lhp::canCreateFromSpt($spt, $request->user()), 403, self::ONLY_PENYELIA);
        // Satu Laporan per SPT
        if (Lhp::where('spt_id', $spt->id)->exists()) {
            throw ValidationException::withMessages(['spt_id' => "Laporan untuk SPT {$spt->nomor_surat} sudah dibuat. Buka Laporan tersebut dari daftar Laporan Audit."]);
        }

        $lhp = new Lhp($validated + ['status' => 'DRAFT', 'created_by' => $request->user()->id]);
        $lhp->nomor_lhp = $validated['nomor_lhp'] ?? Lhp::nextNumber();
        $this->storeSuratKuasa($request, $lhp);
        $lhp->save();
        $this->saveNarratives($request, $lhp);
        $this->saveTargets($request, $lhp);
        $this->saveMtl($request, $lhp);
        $this->saveRisks($request, $lhp);
        $this->notify($lhp, 'Draft LHP disusun', "disusun oleh {$request->user()->name}", ['penanggungjawab', 'ketuaTim']);

        return redirect()->route('lhps.show', $lhp)->with('status', "Draft LHP {$lhp->nomor_lhp} tersimpan. Ajukan untuk persetujuan Penanggungjawab bila sudah lengkap.");
    }

    public function show(Request $request, Lhp $lhp)
    {
        $lhp->load(['spt.department', 'spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim', 'creator', 'approver', 'signedUploader']);
        $user = $request->user();

        return view('lhp.show', [
            'lhp' => $lhp,
            'mtlRows' => $lhp->mtlRows(),
            'riskLogs' => $lhp->riskLogs(),
            // Edit isi langsung di Pratinjau: hanya Penyelia SPT selama Draft
            'canInlineEdit' => $lhp->canInlineEdit($user),
            'canEdit' => $lhp->canEdit($user),
            'canSubmit' => $lhp->canSubmit($user),
            'canApprove' => $lhp->canApprove($user),
            'canManageMtl' => ! $lhp->isApproved() && ($lhp->isPenyelia($user) || $user->isAdministrator()),
            // Laporan bertanda tangan basah: Penyelia / Administrator setelah disetujui → isi MTL masuk menu Recommendations
            'canUploadSigned' => $lhp->canUploadSigned($user),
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

        return view('lhp.create', ['lhp' => $lhp, 'spts' => Spt::whereKey($lhp->spt_id)->get(), 'synced' => $synced] + $this->uraianData($lhp));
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
        $this->saveNarratives($request, $lhp);
        $this->saveTargets($request, $lhp);
        $this->saveMtl($request, $lhp);
        $changedRisks = $this->saveRisks($request, $lhp);

        return redirect()->route('lhps.show', $lhp)->with('status', "LHP {$lhp->nomor_lhp} berhasil diperbarui."
            .($changedRisks ? " Risk {$changedRisks} temuan diubah dan diberitahukan kepada Ketua Tim & Anggota Tim." : ''));
    }

    /**
     * Simpan isi Laporan yang diedit langsung di mode review (Pratinjau): hanya Penyelia SPT selama Draft.
     * Hanya isian Laporan (Lhp::RICH_FIELDS, penutup) dan uraian per temuan yang disetujui Penyelia; isi dirapikan
     * otomatis seperti form (baris kosong buatan Penyelia dipertahankan maks. Lhp::MAX_BLANK_LINES).
     */
    public function inlineUpdate(Request $request, Lhp $lhp)
    {
        abort_unless($lhp->canInlineEdit($request->user()), 403, 'Isi Laporan di mode review hanya dapat diedit oleh Penyelia selama Laporan masih Draft.');

        $request->validate([
            'fields' => ['nullable', 'array'],
            'fields.*' => ['nullable', 'string', 'max:2000000'],
            'narratives' => ['nullable', 'array'],
            'narratives.*' => ['nullable', 'string', 'max:2000000'],
        ]);

        $fields = (array) $request->input('fields', []);
        foreach (array_keys(Lhp::RICH_FIELDS) as $field) {
            if (array_key_exists($field, $fields)) {
                $lhp->{$field} = RichText::tidyReport(RichText::clean($fields[$field], images: true), maxBlank: Lhp::MAX_BLANK_LINES);
            }
        }
        if (array_key_exists('penutup', $fields)) {
            $lhp->penutup = RichText::tidyReport(mb_substr((string) $fields['penutup'], 0, 2000), maxBlank: Lhp::MAX_BLANK_LINES);
        }
        $lhp->save();
        $this->saveNarratives($request, $lhp, (array) $request->input('narratives', []));

        $message = "Perubahan isi LHP {$lhp->nomor_lhp} dari mode review tersimpan dan dirapikan.";
        $request->session()->flash('status', $message);

        return response()->json(['ok' => true, 'message' => $message]);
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

    /** Unggah gambar dari editor LHP (tangkapan layar, tabel bukti): penyusun LHP, atau Administrator yang mengubah LHP. */
    public function uploadImage(Request $request)
    {
        abort_unless($request->user()->isAdministrator() || Lhp::creatableSpts($request->user())->isNotEmpty(), 403, self::ONLY_PENYELIA);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:png,jpg,jpeg,gif,webp']], [
            'file.mimes' => 'Gambar harus berformat PNG, JPG, GIF, atau WEBP.',
            'file.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $file = $request->file('file');
        $name = Str::random(32).'.'.strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $file->storeAs(Lhp::IMAGE_DIR, $name, Lhp::IMAGE_DISK);

        return response()->json(['location' => route('lhps.images.show', $name, false)]);
    }

    /**
     * Gambar pada isi LHP / DTS: yang boleh membuka Laporan atau DTS pemuatnya
     * (gambar yang baru diunggah belum dimuat dokumen mana pun).
     */
    public function image(Request $request, string $file)
    {
        $path = Lhp::IMAGE_DIR.'/'.$file;
        abort_unless(Storage::disk(Lhp::IMAGE_DISK)->exists($path), 404);
        $reports = Lhp::containingImage($file);
        $findings = Finding::containingImage($file);
        $owned = (clone $reports)->exists() || (clone $findings)->exists();
        abort_if($owned && ! $reports->visibleTo($request->user())->exists() && ! $findings->visibleTo($request->user())->exists(), 403, AuditAccess::DENIED);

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

    /**
     * Data II.B Uraian Hasil Pemeriksaan untuk form: temuan disetujui Penyelia (dapat diuraikan), temuan yang
     * masih menunggu persetujuan, dan uraian per temuan (isian lama dari old() diutamakan).
     */
    private function uraianData(Lhp $lhp): array
    {
        $old = (array) old('uraian_temuan', []);

        return [
            // Ubah Risk temuan: hanya Penyelia SPT (Draft); setiap perubahan tampil di Log Aktivitas
            'canChangeRisk' => $lhp->canChangeRisk(request()->user()),
            'riskLogs' => $lhp->riskLogs(),
            'uraianFindings' => $lhp->uraianFindings(),
            'pendingFindings' => $lhp->pendingFindings(),
            'narratives' => array_replace($lhp->narrativeTexts(), array_map(fn ($html) => (string) $html, $old)),
            // Isian bebas Matriks Tindak Lanjut (Temuan & Rekomendasi) per temuan
            'mtlItems' => $lhp->exists ? $lhp->mtlItems()->get()->keyBy('finding_id') : collect(),
        ];
    }

    /**
     * Simpan uraian per temuan: hanya temuan SPT LHP ini yang sudah disetujui Penyelia; HTML dibersihkan;
     * uraian kosong menghapus isian temuan tersebut.
     */
    private function saveNarratives(Request $request, Lhp $lhp, ?array $submitted = null): void
    {
        $submitted ??= $request->input('uraian_temuan');
        if (! is_array($submitted)) {
            return;
        }
        $allowed = $lhp->uraianFindings()->pluck('id')->all();

        foreach ($submitted as $findingId => $html) {
            if (! in_array((int) $findingId, $allowed, true)) {
                continue;
            }
            $clean = RichText::tidyReport(RichText::clean(is_string($html) ? $html : null, images: true), maxBlank: Lhp::MAX_BLANK_LINES);
            if (blank(trim(RichText::plain($clean))) && ! str_contains((string) $clean, '<img') && ! str_contains((string) $clean, '<table')) {
                $lhp->narratives()->where('finding_id', $findingId)->delete();

                continue;
            }
            $lhp->narratives()->updateOrCreate(['finding_id' => (int) $findingId], ['uraian' => $clean]);
        }
    }

    /**
     * Target Waktu per temuan (tabel Matriks Tindak Lanjut di II.C Lampiran; opsional). Target ditetapkan di LHP —
     * bukan di DTS — dan disimpan ke temuan (dipakai Follow Up / MTL) serta rekomendasi MTL-nya (Matriks Tindak Lanjut).
     * Hanya temuan SPT ini yang sudah disetujui Penyelia; tanggal kosong menghapus target temuan.
     */
    private function saveTargets(Request $request, Lhp $lhp): void
    {
        $submitted = $request->input('target_temuan');
        if (! is_array($submitted)) {
            return;
        }

        foreach ($lhp->uraianFindings() as $finding) {
            if (! array_key_exists($finding->id, $submitted) && ! array_key_exists((string) $finding->id, $submitted)) {
                continue;
            }
            $date = filled($submitted[$finding->id] ?? null) ? $submitted[$finding->id] : null;
            $finding->target_selesai = $date;
            if ($finding->isDirty('target_selesai')) {
                $finding->save();
            }
            if ($date) {
                $finding->recommendations()->get()->each(fn ($recommendation) => $recommendation->update(['target_date' => $date]));
            }
        }
    }

    /**
     * Matriks Tindak Lanjut — Temuan & Rekomendasi diketik bebas Penyelia per temuan (hanya temuan SPT ini yang
     * disetujui Penyelia). Kedua isian kosong menghapus isian temuan itu (MTL kembali memakai isi DTS). Belum masuk
     * menu Recommendations: itu terjadi saat Laporan bertanda tangan diunggah (Lhp::syncRecommendations()).
     */
    private function saveMtl(Request $request, Lhp $lhp): void
    {
        $temuan = $request->input('mtl_temuan');
        $rekomendasi = $request->input('mtl_rekomendasi');
        if (! is_array($temuan) && ! is_array($rekomendasi)) {
            return;
        }
        $tidy = fn ($text) => trim(preg_replace("~(\R[ \t]*){3,}~u", "\n\n", str_replace("\r\n", "\n", (string) $text)));

        foreach ($lhp->uraianFindings() as $finding) {
            $id = $finding->id;
            $hasTemuan = is_array($temuan) && array_key_exists($id, $temuan);
            $hasRekomendasi = is_array($rekomendasi) && array_key_exists($id, $rekomendasi);
            if (! $hasTemuan && ! $hasRekomendasi) {
                continue;
            }
            $item = $lhp->mtlItems()->firstOrNew(['finding_id' => $id]);
            if ($hasTemuan) {
                $item->temuan = $tidy($temuan[$id]) ?: null;
            }
            if ($hasRekomendasi) {
                $item->rekomendasi = $tidy($rekomendasi[$id]) ?: null;
            }
            if (blank($item->temuan) && blank($item->rekomendasi)) {
                if ($item->exists) {
                    $item->delete();
                }

                continue;
            }
            $item->save();
        }
    }

    /**
     * Unggah / ganti Laporan bertanda tangan basah: Penyelia SPT (atau Administrator) setelah Laporan disetujui.
     * Setelah tersimpan, isi Matriks Tindak Lanjut (Temuan & Rekomendasi) masuk ke menu Recommendations.
     */
    public function uploadSigned(Request $request, Lhp $lhp)
    {
        abort_unless($lhp->canUploadSigned($request->user()), 403, 'Laporan bertanda tangan diunggah oleh Penyelia SPT setelah Laporan disetujui Penanggungjawab.');
        $types = strtoupper(implode(', ', Lhp::SIGNED_TYPES));
        $validator = Validator::make($request->all(), [
            'signed_file' => ['required', 'file', 'max:10240', 'mimes:'.implode(',', Lhp::SIGNED_TYPES)],
        ], [
            'signed_file.required' => 'Pilih file Laporan Audit yang sudah ditandatangani.',
            'signed_file.mimes' => "Laporan bertanda tangan harus berformat {$types}.",
            'signed_file.max' => 'Ukuran file maksimal 10 MB.',
        ]);
        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $file = $request->file('signed_file');
        $first = blank($lhp->signed_file_path);
        $disk = Storage::disk(Lhp::SIGNED_DISK);
        if (! $first) {
            $disk->delete($lhp->signed_file_path);
        }
        $lhp->update([
            'signed_file_path' => $file->storeAs('lhp-signed', Str::random(32).'.'.strtolower($file->getClientOriginalExtension()), Lhp::SIGNED_DISK),
            'signed_file_name' => $file->getClientOriginalName(),
            'signed_uploaded_by' => $request->user()->id,
            'signed_uploaded_at' => now(),
        ]);
        // Audit Khusus (Riksus) belum memiliki menu Recommendations / Follow Up: rekomendasi tidak disinkronkan
        if ($lhp->isRiksus()) {
            $this->notify($lhp, $first ? 'Laporan Audit Khusus selesai (Completed)' : 'Laporan Audit Khusus bertanda tangan diganti',
                "Laporan bertanda tangan diunggah oleh {$request->user()->name}", ['penanggungjawab', 'ketuaTim', 'anggotaTim']);

            return back()->with('status', "Laporan bertanda tangan {$lhp->nomor_lhp} berhasil diunggah. Laporan berstatus Completed.");
        }

        $synced = $lhp->syncRecommendations($request->user());

        $this->notify($lhp, $first ? 'Laporan Audit selesai (Completed)' : 'Laporan Audit bertanda tangan diganti',
            "Laporan bertanda tangan diunggah oleh {$request->user()->name}; {$synced} rekomendasi MTL masuk menu Recommendations",
            ['penanggungjawab', 'ketuaTim', 'anggotaTim']);

        return back()->with('status', "Laporan bertanda tangan {$lhp->nomor_lhp} berhasil diunggah. Laporan berstatus Completed — "
            ."{$synced} rekomendasi dari Matriks Tindak Lanjut masuk ke menu Recommendations.");
    }

    /** Lihat Laporan bertanda tangan (siapa pun yang boleh membuka Laporan). */
    public function signed(Lhp $lhp)
    {
        $disk = Storage::disk(Lhp::SIGNED_DISK);
        abort_unless($lhp->signed_file_path && $disk->exists($lhp->signed_file_path), 404);

        return response()->file($disk->path($lhp->signed_file_path), [
            'Content-Disposition' => 'inline; filename="'.addslashes($lhp->signed_file_name ?: 'laporan-bertanda-tangan').'"',
        ]);
    }

    /**
     * Ubah Risk temuan (High / Medium / Low) dari form Laporan — hanya Penyelia SPT selama Laporan Draft.
     * Setiap perubahan dicatat di Log Aktivitas (audit_logs) dan Riwayat DTS temuan, lalu Ketua Tim &
     * Anggota Tim SPT diberi notifikasi. Mengembalikan jumlah temuan yang Risk-nya berubah.
     */
    private function saveRisks(Request $request, Lhp $lhp): int
    {
        $submitted = $request->input('risk_temuan');
        $user = $request->user();
        if (! is_array($submitted) || ! $lhp->canChangeRisk($user)) {
            return 0;
        }

        $changes = [];
        foreach ($lhp->uraianFindings() as $finding) {
            $value = strtoupper((string) ($submitted[$finding->id] ?? ''));
            if (! array_key_exists($value, Finding::SEVERITIES) || $value === $finding->severity) {
                continue;
            }
            $before = $finding->risk_level;
            $finding->severity = $value;
            $after = $finding->risk_level;
            $finding->logHistory('Risk diubah', $user, "Risk diubah dari {$before} menjadi {$after} oleh Penyelia melalui Laporan {$lhp->nomor_lhp}.");
            $finding->save();

            AuditTrail::record(Lhp::RISK_LOG_ACTION, $finding, [
                'lhp_id' => $lhp->id, 'nomor_lhp' => $lhp->nomor_lhp,
                'nomor_dts' => $finding->nomor_dts, 'title' => $finding->title,
                'before' => $before, 'after' => $after,
            ]);
            $changes[] = "{$finding->nomor_dts} ({$before} → {$after})";
        }

        if ($changes !== []) {
            $this->notify($lhp, 'Risk temuan diubah Penyelia', 'Penyelia '.$user->name.' mengubah Risk '.implode(', ', $changes), ['ketuaTim', 'anggotaTim'], important: true);
        }

        return count($changes);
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
            // Uraian per temuan (finding_id => HTML); disimpan terpisah lewat saveNarratives()
            'uraian_temuan' => 'nullable|array',
            'uraian_temuan.*' => 'nullable|string|max:2000000',
            // Target Waktu per temuan (finding_id => tanggal); disimpan lewat saveTargets()
            'target_temuan' => 'nullable|array',
            'target_temuan.*' => 'nullable|date',
            // Matriks Tindak Lanjut: Temuan & Rekomendasi diketik bebas per temuan (finding_id => teks); lewat saveMtl()
            'mtl_temuan' => 'nullable|array',
            'mtl_temuan.*' => 'nullable|string|max:10000',
            'mtl_rekomendasi' => 'nullable|array',
            'mtl_rekomendasi.*' => 'nullable|string|max:10000',
        ] + $rich, [
            'spt_id.required' => 'SPT rujukan wajib dipilih.',
            'judul_lhp.required' => 'Perihal / judul LHP wajib diisi.',
            'tanggal_lhp.required' => 'Tanggal LHP wajib diisi.',
            'nomor_lhp.unique' => 'Nomor LHP sudah dipakai.',
            'surat_kuasa.mimes' => 'Surat Kuasa harus berformat PDF, PNG, atau JPG.',
            'surat_kuasa.max' => 'Ukuran Surat Kuasa maksimal 10 MB.',
            'target_temuan.*.date' => 'Target Waktu harus berupa tanggal yang valid.',
        ]);
        unset($validated['surat_kuasa'], $validated['uraian_temuan'], $validated['target_temuan'], $validated['mtl_temuan'], $validated['mtl_rekomendasi']);
        if (blank($validated['nomor_lhp'] ?? null)) {
            unset($validated['nomor_lhp']);
        }
        // Isi dirapikan otomatis mengikuti format Template Laporan (huruf, spasi, indent, baris kosong)
        foreach (array_keys(Lhp::RICH_FIELDS) as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = RichText::tidyReport(RichText::clean($validated[$field], images: true), maxBlank: Lhp::MAX_BLANK_LINES);
            }
        }
        foreach (['penutup', 'lampiran_surat'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = RichText::tidyReport($validated[$field], maxBlank: Lhp::MAX_BLANK_LINES);
            }
        }

        return $validated;
    }
}
