<?php

namespace App\Http\Controllers;

use App\Models\Batl;
use App\Models\BatlItem;
use App\Models\Lhp;
use App\Models\Spt;
use App\Notifications\AuditActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Berita Acara Tindak Lanjut (BATL) format resmi: Draft disusun Penyelia SPT, disetujui Penanggungjawab SPT.
 * Matriks Tindak Lanjut = temuan DTS disetujui Penyelia + rekomendasi LHP; Status & Keterangan diisi manual
 * dan diterapkan ke Follow Up (MTL) saat BATL disetujui.
 */
class BatlController extends Controller
{
    private const ONLY_PENYELIA = 'Draft BATL hanya dapat disusun oleh Penyelia SPT untuk audit yang Laporan Audit-nya sudah disetujui.';

    public function index(Request $request)
    {
        $batls = Batl::with(['spt', 'lhp', 'creator', 'approver', 'items'])->latest()->get();

        return view('batl.index', [
            'batls' => $batls,
            // Tautan Laporan hanya bagi nama di SPT-nya
            'openableLhps' => Lhp::visibleTo($request->user())->pluck('id')->all(),
            'canCreate' => Batl::creatableSpts($request->user())->isNotEmpty(),
            'counts' => [
                'total' => $batls->count(),
                'draft' => $batls->where('status', 'DRAFT')->count(),
                'pending' => $batls->where('status', 'PENDING_APPROVAL')->count(),
                'approved' => $batls->filter->isApproved()->count(),
            ],
        ]);
    }

    /** Form Draft BATL; isian awal dari SPT terpilih (?spt=), temuan DTS disetujui, dan rekomendasi LHP. */
    public function create(Request $request)
    {
        $spts = Batl::creatableSpts($request->user());
        abort_if($spts->isEmpty(), 403, self::ONLY_PENYELIA);

        $spt = $spts->firstWhere('id', (int) $request->query('spt')) ?? $spts->first();
        $batl = new Batl(Batl::defaultsFromSpt($spt) + ['spt_id' => $spt->id, 'nomor_batl' => Batl::nextNumber(), 'tanggal_batl' => now()]);

        return view('batl.form', ['batl' => $batl, 'spts' => $spts, 'sptOptions' => $this->sptOptions($spts)] + $this->formData($batl, $spt, collect()));
    }

    /** Pilihan SPT untuk combobox form: nomor, judul, Group Divisi, Laporan Audit yang disetujui, dan jumlah BATL yang sudah ada. */
    private function sptOptions(Collection $spts): array
    {
        $lhps = Lhp::whereIn('spt_id', $spts->pluck('id'))->whereIn('status', Batl::APPROVED_LHP_STATUSES)
            ->orderByDesc('approved_at')->orderByDesc('id')->get()->unique('spt_id')->keyBy('spt_id');
        $batlCounts = Batl::whereIn('spt_id', $spts->pluck('id'))->selectRaw('spt_id, count(*) as total')->groupBy('spt_id')->pluck('total', 'spt_id');

        return $spts->map(function (Spt $spt) use ($lhps, $batlCounts) {
            $lhp = $lhps->get($spt->id);
            $approvedAt = $lhp?->approved_at ?? $lhp?->tanggal_lhp;

            return [
                'id' => $spt->id,
                'nomor' => $spt->nomor_surat,
                'judul' => $spt->perihal,
                'divisi' => $spt->department?->name,
                'kode' => $spt->department?->code,
                'lhp' => $lhp?->nomor_lhp,
                'disetujui' => $approvedAt?->locale('id')->translatedFormat('d M Y'),
                'batl' => (int) ($batlCounts[$spt->id] ?? 0),
            ];
        })->values()->all();
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $spt = Spt::findOrFail($validated['spt_id']);
        abort_unless(Batl::canCreateFromSpt($spt, $request->user()), 403, self::ONLY_PENYELIA);

        $batl = Batl::create($this->attributes($validated, $spt) + [
            'spt_id' => $spt->id,
            'nomor_batl' => $validated['nomor_batl'] ?? Batl::nextNumber(),
            'status' => 'DRAFT',
            'created_by' => $request->user()->id,
        ]);
        $batl->syncItems($validated['rows'] ?? []);
        $this->notify($batl, 'Draft BATL disusun', "disusun oleh {$request->user()->name}", ['penanggungjawab', 'ketuaTim']);

        return redirect()->route('batls.show', $batl)->with('status', "Draft BATL {$batl->nomor_batl} tersimpan. Ajukan untuk persetujuan Penanggungjawab bila sudah lengkap.");
    }

    public function show(Request $request, Batl $batl)
    {
        $batl->load(['spt.department', 'spt.penanggungjawab', 'spt.penyelia', 'lhp', 'items', 'creator', 'approver']);
        $user = $request->user();

        return view('batl.show', [
            'batl' => $batl,
            'canEdit' => $batl->canEdit($user),
            'canSubmit' => $batl->canSubmit($user),
            'canApprove' => $batl->canApprove($user),
        ]);
    }

    /** Dokumen BATL siap cetak (A4). */
    public function print(Batl $batl)
    {
        $batl->load(['spt.department', 'lhp', 'items']);

        return view('batl.print', ['batl' => $batl]);
    }

    /** Ubah BATL: Penyelia selama masih Draft, Administrator kapan saja. */
    public function edit(Request $request, Batl $batl)
    {
        abort_unless($batl->canEdit($request->user()), 403, 'BATL hanya dapat diubah oleh Penyelia selama masih Draft.');
        $batl->load(['spt', 'lhp', 'items']);

        return view('batl.form', ['batl' => $batl, 'spts' => Spt::whereKey($batl->spt_id)->get()] + $this->formData($batl, $batl->spt, $batl->items));
    }

    public function update(Request $request, Batl $batl)
    {
        abort_unless($batl->canEdit($request->user()), 403, 'BATL hanya dapat diubah oleh Penyelia selama masih Draft.');

        $validated = $this->validated($request, $batl);
        $batl->update($this->attributes($validated, $batl->spt) + array_filter(['nomor_batl' => $validated['nomor_batl'] ?? null]));
        // Setelah disetujui, isi Matriks Tindak Lanjut dibekukan (Administrator hanya mengubah identitas & penandatangan)
        if (! $batl->isApproved()) {
            $batl->syncItems($validated['rows'] ?? []);
        }

        return redirect()->route('batls.show', $batl)->with('status', "BATL {$batl->nomor_batl} berhasil diperbarui.");
    }

    /** Hapus BATL (Administrator). */
    public function destroy(Batl $batl)
    {
        $batl->delete();

        return redirect()->route('batls.index')->with('status', "BATL {$batl->nomor_batl} dihapus.");
    }

    /**
     * Alur persetujuan: submit (Penyelia: Draft → Menunggu Persetujuan; seluruh baris wajib berstatus & berketerangan),
     * approve (Penanggungjawab → Disetujui; Status & Keterangan diterapkan ke Follow Up / MTL),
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
                $batl->load('items');
                if ($batl->items->isEmpty()) {
                    throw ValidationException::withMessages(['action' => 'BATL belum memiliki baris Matriks Tindak Lanjut (temuan DTS yang disetujui Penyelia).']);
                }
                if ($missing = $batl->incompleteRows()) {
                    throw ValidationException::withMessages(['action' => 'Lengkapi Status & Keterangan Tindak Lanjut pada baris No. '.implode(', ', $missing).' sebelum diajukan.']);
                }
                $batl->update(['status' => 'PENDING_APPROVAL', 'submitted_at' => now(), 'approval_note' => null]);
                $this->notify($batl, 'BATL menunggu persetujuan', 'diajukan Penyelia untuk persetujuan Penanggungjawab', ['penanggungjawab', 'ketuaTim'], important: true);
                $message = "BATL {$batl->nomor_batl} diajukan untuk persetujuan Penanggungjawab.";
                break;

            case 'approve':
                abort_unless($batl->canApprove($user), 403, 'Persetujuan BATL merupakan kewenangan Penanggungjawab.');
                $batl->update(['status' => 'APPROVED', 'approved_by' => $user->id, 'approved_at' => now(), 'approval_note' => $note]);
                $synced = $batl->syncToFollowUp($user);
                $this->notify($batl, 'BATL disetujui', 'telah disetujui Penanggungjawab; status tindak lanjut di Follow Up (MTL) diperbarui', ['penyelia', 'ketuaTim', 'anggotaTim']);
                $message = "BATL {$batl->nomor_batl} disetujui. {$synced} rekomendasi di Follow Up (MTL) diperbarui sesuai BATL.";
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

    /**
     * Data form: baris Matriks Tindak Lanjut (sumber DTS/LHP + isian manual tersimpan / old()) dan LHP rujukan.
     *
     * @param  Collection<int, BatlItem>  $saved
     */
    private function formData(Batl $batl, ?Spt $spt, Collection $saved): array
    {
        $saved = $saved->keyBy('finding_id');
        $old = (array) old('rows', []);
        $rows = ($spt ? Batl::sourceRows($spt) : collect())->map(function (array $row) use ($saved, $old) {
            $item = $saved->get($row['finding_id']);
            $input = $old[$row['finding_id']] ?? null;

            return $row + [
                'status' => $input['status'] ?? $item?->status,
                'keterangan' => $input['keterangan'] ?? $item?->keterangan,
            ];
        });

        return [
            'rows' => $rows,
            'lhp' => $batl->lhp_id ? $batl->lhp : ($spt ? Batl::lhpFor($spt) : null),
        ];
    }

    /** Kolom BATL dari isian tervalidasi; LHP rujukan selalu LHP milik SPT tersebut. */
    private function attributes(array $validated, ?Spt $spt): array
    {
        $fields = ['judul_batl', 'tanggal_batl', 'tempat', 'pihak_auditee', 'kode_auditee', 'pihak_ia', 'kode_ia',
            'diajukan_jabatan', 'diajukan_nama', 'ia_jabatan', 'ia_nama', 'auditee_jabatan', 'auditee_nama'];

        return array_intersect_key($validated, array_flip($fields)) + ['lhp_id' => $spt ? Batl::lhpFor($spt)?->id : null];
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

    private function validated(Request $request, ?Batl $batl = null): array
    {
        $validated = $request->validate([
            'spt_id' => 'required|exists:spts,id',
            'nomor_batl' => ['nullable', 'string', 'max:100', Rule::unique('batls', 'nomor_batl')->ignore($batl?->id)],
            'judul_batl' => 'required|string|max:255',
            'tanggal_batl' => 'required|date',
            'tempat' => 'nullable|string|max:255',
            'pihak_auditee' => 'nullable|string|max:255',
            'kode_auditee' => 'nullable|string|max:50',
            'pihak_ia' => 'nullable|string|max:255',
            'kode_ia' => 'nullable|string|max:50',
            'diajukan_jabatan' => 'nullable|string|max:255',
            'diajukan_nama' => 'nullable|string|max:255',
            'ia_jabatan' => 'nullable|string|max:255',
            'ia_nama' => 'nullable|string|max:255',
            'auditee_jabatan' => 'nullable|string|max:255',
            'auditee_nama' => 'nullable|string|max:255',
            'rows' => 'nullable|array',
            'rows.*.status' => ['nullable', Rule::in(Batl::ITEM_STATUSES)],
            'rows.*.keterangan' => 'nullable|string|max:5000',
        ], [
            'spt_id.required' => 'SPT rujukan wajib dipilih.',
            'judul_batl.required' => 'Judul BATL wajib diisi.',
            'tanggal_batl.required' => 'Tanggal BATL wajib diisi.',
            'nomor_batl.unique' => 'Nomor BATL sudah dipakai.',
            'rows.*.status.in' => 'Status Tindak Lanjut harus Open, In Progress, atau Closed.',
        ]);
        if (blank($validated['nomor_batl'] ?? null)) {
            unset($validated['nomor_batl']);
        }

        return $validated;
    }
}
