<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Directorate;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master Direktorat (BOD, DZ, DN, DF, DI, DO, ...) di atas Group Divisi.
 * Daftar dapat dibaca semua user; tambah, ubah (Catatan wajib + riwayat), hapus oleh Super Admin di backend.
 */
class DirectorateController extends Controller
{
    public function index(): View
    {
        $directorates = Directorate::ordered()->with(['auditLogs.user', 'departments' => fn ($query) => $query->ordered()])
            ->withCount('findings')->get();

        return view('directorates.index', [
            'directorates' => $directorates,
            'unassigned' => Department::query()->active()->whereNull('directorate_id')->ordered()->get(['id', 'code', 'name']),
            'rows' => $directorates->map(fn (Directorate $d) => [
                'id' => $d->id,
                'no' => $d->sort_order < 999 ? $d->sort_order : null,
                'code' => $d->code,
                'name' => $d->name,
                'position' => $d->position,
                'status' => $d->status,
                'status_label' => Directorate::STATUSES[$d->status] ?? $d->status,
                'description' => $d->description,
                'groups' => $d->departments->map(fn (Department $g) => [
                    'code' => $g->code, 'name' => $g->name, 'active' => $g->isActive(),
                ])->values(),
                'active_groups' => $d->departments->filter->isActive()->count(),
                'findings' => $d->findings_count,
                'history' => $d->historyEntries(),
                'edit_url' => route('backend.directorates.edit', $d),
                'delete_url' => route('backend.directorates.destroy', $d),
            ])->values(),
        ]);
    }

    public function create(): View
    {
        return view('directorates.form', ['directorate' => new Directorate([
            'status' => 'ACTIVE',
            'sort_order' => (int) Directorate::where('sort_order', '<', 999)->max('sort_order') + 1,
        ]), 'history' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $directorate = Directorate::create($this->validated($request));

        AuditTrail::record('directorate.created', $directorate, [
            'fields' => Directorate::historyDiff([], array_filter($directorate->historySnapshot(), fn ($value) => filled($value))),
        ]);

        return redirect()->route('backend.directorates.index')->with('success', "Direktorat {$directorate->label} berhasil ditambahkan.");
    }

    public function edit(Directorate $directorate): View
    {
        return view('directorates.form', ['directorate' => $directorate, 'history' => $directorate->historyEntries()]);
    }

    /** Ubah Direktorat: Catatan Perubahan wajib; field yang berubah dicatat di riwayat. */
    public function update(Request $request, Directorate $directorate): RedirectResponse
    {
        $validated = $this->validated($request, $directorate);
        $note = trim($validated['catatan']);
        unset($validated['catatan']);

        $before = $directorate->historySnapshot();
        $directorate->fill($validated);
        $fields = Directorate::historyDiff($before, $directorate->historySnapshot());

        if (! $fields) {
            return back()->withInput()->withErrors(['form' => 'Tidak ada perubahan data. Ubah minimal satu field sebelum menyimpan.']);
        }

        // Direktorat yang masih membawahi Group Divisi aktif tidak dapat dinonaktifkan
        if ($directorate->isDirty('status') && ! $directorate->isActive() && $directorate->departments()->active()->exists()) {
            return back()->withInput()->withErrors(['status' => 'Direktorat masih membawahi Group Divisi aktif. Pindahkan Group Divisi tersebut lewat Perubahan Struktur terlebih dahulu.']);
        }

        $directorate->save();
        AuditTrail::record('directorate.updated', $directorate, ['fields' => $fields, 'catatan' => $note]);

        return redirect()->route('backend.directorates.index')->with('success', "Direktorat {$directorate->label} diperbarui.");
    }

    public function destroy(Directorate $directorate): RedirectResponse
    {
        $used = array_filter($directorate->usageCounts());
        if ($used) {
            $detail = collect($used)->map(fn ($count, $module) => "{$module} {$count}")->implode(', ');

            return redirect()->route('backend.directorates.index')
                ->with('error', "Direktorat {$directorate->label} masih dipakai ({$detail}) sehingga tidak dapat dihapus. Nonaktifkan bila sudah tidak berlaku.");
        }

        $before = $directorate->historySnapshot();
        $directorate->delete();
        AuditTrail::record('directorate.deleted', $directorate, ['fields' => Directorate::historyDiff($before, array_fill_keys(array_keys($before), null))]);

        return redirect()->route('backend.directorates.index')->with('success', "Direktorat {$directorate->label} dihapus.");
    }

    private function validated(Request $request, ?Directorate $directorate = null): array
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_num', Rule::unique('directorates', 'code')->ignore($directorate?->id)],
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Directorate::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:998'],
            'description' => ['nullable', 'string', 'max:2000'],
            'catatan' => [$directorate ? 'required' : 'exclude', 'string', 'max:1000'],
        ], [
            'code.required' => 'Kode Direktorat wajib diisi.',
            'code.unique' => 'Kode Direktorat sudah dipakai.',
            'code.alpha_num' => 'Kode Direktorat hanya huruf dan angka, mis. DZ.',
            'name.required' => 'Nama Direktorat wajib diisi.',
            'catatan.required' => 'Catatan perubahan wajib diisi.',
            'catatan.max' => 'Catatan perubahan maksimal 1000 karakter.',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $validated['sort_order'] ??= 999;

        return $validated;
    }
}
