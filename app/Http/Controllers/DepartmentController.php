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
 * Master Group Divisi (tabel departments) — Group Divisi / auditee PT Citilink Indonesia, di bawah Direktorat.
 * Dipakai oleh Annual Audit, SPT, Audit Engagement, Daftar Temuan Sementara, Recommendations, Reports, dan User.
 * Ganti kode resmi, pemekaran, peleburan, pindah direktorat, dan nonaktif/aktif kembali lewat Perubahan Struktur.
 */
class DepartmentController extends Controller
{
    public function index(): View
    {
        $departments = Department::ordered()
            ->with(['auditLogs.user', 'directorate'])
            ->withCount(['auditPlans', 'spts', 'engagements', 'findings', 'users'])
            ->get();

        // Lineage dari Perubahan Struktur: pendahulu, penerus, dan Group Divisi aktif yang kini meneruskannya
        $lineage = Department::lineageMap();
        $statusById = $departments->pluck('status', 'id')->all();
        $codeById = $departments->pluck('code', 'id')->all();
        $codes = fn (array $ids) => array_values(array_filter(array_map(fn ($id) => $codeById[$id] ?? null, $ids)));
        $date = fn ($value) => $value?->locale('id')->translatedFormat('d M Y');

        return view('departments.index', [
            'departments' => $departments,
            'directorates' => Directorate::ordered()->get(),
            'rows' => $departments->map(fn (Department $d) => [
                'id' => $d->id,
                'no' => $d->sort_order < 999 ? $d->sort_order : null,
                'code' => $d->code,
                'name' => $d->name,
                'directorate_id' => $d->directorate_id,
                'directorate_code' => $d->directorate?->code,
                'directorate_name' => $d->directorate?->name,
                'status' => $d->status ?? 'ACTIVE',
                'status_label' => Department::STATUSES[$d->status ?? 'ACTIVE'],
                'active_from' => $date($d->active_from),
                'active_until' => $date($d->active_until),
                'position' => $d->position,
                'manual_type' => $d->manual_type,
                'description' => $d->description,
                'usage' => $d->audit_plans_count + $d->spts_count + $d->engagements_count + $d->findings_count,
                'usage_detail' => "Annual Audit {$d->audit_plans_count} · SPT {$d->spts_count} · Engagement {$d->engagements_count} · Temuan {$d->findings_count}",
                'users' => $d->users_count,
                'predecessors' => $codes($lineage[$d->id]['predecessors'] ?? []),
                'successors' => $codes($lineage[$d->id]['successors'] ?? []),
                'current_successors' => $d->isActive() ? [] : $codes(Department::currentSuccessorIds($d->id, $lineage, $statusById)),
                // Side panel View: riwayat perubahan (oleh siapa, kapan, apa yang diubah, catatan)
                'history' => $d->historyEntries(),
                'edit_url' => route('backend.departments.edit', $d),
                'delete_url' => route('backend.departments.destroy', $d),
            ])->values(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Department([
            'manual_type' => 'Soft Copy',
            'status' => 'ACTIVE',
            'sort_order' => (int) Department::where('sort_order', '<', 999)->max('sort_order') + 1,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $department = Department::create($this->validateDepartment($request) + ['status' => 'ACTIVE']);

        AuditTrail::record('department.created', $department, [
            'fields' => Department::historyDiff([], array_filter($department->historySnapshot(), fn ($value) => filled($value))),
        ]);

        return redirect()->route('backend.departments.index')->with('success', "Group Divisi {$department->label} berhasil ditambahkan.");
    }

    public function edit(Department $department): View
    {
        return $this->form($department, $department->historyEntries());
    }

    /** Ubah Group Divisi: Catatan Perubahan wajib; field yang berubah (sebelum → sesudah) dicatat di riwayat. */
    public function update(Request $request, Department $department): RedirectResponse
    {
        $validated = $this->validateDepartment($request, $department);
        $note = trim($validated['catatan']);
        unset($validated['catatan']);

        $before = $department->historySnapshot();
        $department->fill($validated);
        $fields = Department::historyDiff($before, $department->historySnapshot());

        if (! $fields) {
            return back()->withInput()->withErrors(['form' => 'Tidak ada perubahan data. Ubah minimal satu field sebelum menyimpan.']);
        }

        $department->save();
        AuditTrail::record('department.updated', $department, ['fields' => $fields, 'catatan' => $note]);

        return redirect()->route('backend.departments.index')->with('success', "Group Divisi {$department->label} diperbarui.");
    }

    public function destroy(Department $department): RedirectResponse
    {
        $used = array_filter($department->usageCounts());
        if ($used || $department->changeItems()->exists()) {
            $detail = collect($used)->map(fn ($count, $module) => "{$module} {$count}")
                ->when($department->changeItems()->exists(), fn ($items) => $items->push('Perubahan Struktur'))
                ->implode(', ');

            return redirect()->route('backend.departments.index')
                ->with('error', "Group Divisi {$department->label} masih dipakai ({$detail}) sehingga tidak dapat dihapus. Nonaktifkan lewat Perubahan Struktur.");
        }

        $before = $department->historySnapshot();
        $department->delete();
        AuditTrail::record('department.deleted', $department, ['fields' => Department::historyDiff($before, array_fill_keys(array_keys($before), null))]);

        return redirect()->route('backend.departments.index')->with('success', "Group Divisi {$department->label} dihapus.");
    }

    /** @param  array<int, array<string, mixed>>  $history */
    private function form(Department $department, array $history = []): View
    {
        return view('departments.form', [
            'department' => $department,
            'history' => $history,
            'directorates' => Directorate::options($department->directorate_id),
        ]);
    }

    private function validateDepartment(Request $request, ?Department $department = null): array
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_num', Rule::unique('departments', 'code')->ignore($department?->id)],
            // Direktorat aktif; direktorat yang sudah tersimpan tetap sah walau nonaktif
            'directorate_id' => ['nullable', 'integer', Rule::in(Directorate::options($department?->directorate_id)->pluck('id')->all())],
            'name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'manual_type' => ['required', Rule::in(Department::MANUAL_TYPES)],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:998'],
            'description' => ['nullable', 'string', 'max:2000'],
            // Alasan perubahan, wajib saat mengubah Group Divisi (tampil di riwayat)
            'catatan' => [$department ? 'required' : 'exclude', 'string', 'max:1000'],
        ], [
            'catatan.required' => 'Catatan perubahan wajib diisi.',
            'catatan.max' => 'Catatan perubahan maksimal 1000 karakter.',
            'code.required' => 'Kode organisasi wajib diisi.',
            'code.unique' => 'Kode organisasi sudah dipakai Group Divisi lain (termasuk kode lama yang nonaktif).',
            'code.alpha_num' => 'Kode organisasi hanya huruf dan angka, mis. JKTDAQG.',
            'directorate_id.in' => 'Direktorat harus dipilih dari daftar Direktorat aktif.',
            'name.required' => 'Nama Group Divisi wajib diisi.',
            'position.required' => 'Pejabat / position wajib diisi.',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $validated['sort_order'] ??= 999;
        $validated['directorate_id'] = $validated['directorate_id'] ?? null;

        return $validated;
    }
}
