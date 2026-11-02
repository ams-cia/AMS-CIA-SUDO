<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\GroupDivisionChange;
use App\Support\Organization\StructureChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Perubahan Struktur Group Divisi (Super Admin): ganti kode, pemekaran, peleburan / penyatuan,
 * pindah direktorat, dihapus / dinonaktifkan, dan diaktifkan kembali — dengan No. SK, tanggal efektif,
 * dan catatan wajib. Kode lama tidak pernah ditimpa; asal → tujuan menjadi lineage.
 */
class StructureChangeController extends Controller
{
    public function index(): View
    {
        $changes = GroupDivisionChange::with(['items.department', 'creator'])
            ->orderByDesc('effective_date')->orderByDesc('id')->get();

        return view('structure-changes.index', [
            'rows' => $changes->map(fn (GroupDivisionChange $change) => [
                'id' => $change->id,
                'type' => $change->type,
                'type_label' => $change->type_label,
                'effective_date' => $change->effective_date->locale('id')->translatedFormat('d M Y'),
                'decree_number' => $change->decree_number,
                'note' => $change->note,
                'from' => $this->describe($change, 'from'),
                'to' => $this->describe($change, 'to'),
                'by' => $change->creator?->name ?? 'Sistem',
                'at' => $change->created_at->copy()->timezone(Department::HISTORY_TIMEZONE)->locale('id')->translatedFormat('d M Y, H:i').' WIB',
            ])->values(),
        ]);
    }

    public function create(Request $request): View
    {
        $departments = Department::ordered()->with('directorate')->get(['id', 'code', 'name', 'position', 'manual_type', 'status', 'directorate_id']);
        $type = array_key_exists((string) $request->query('type'), GroupDivisionChange::TYPES) ? $request->query('type') : 'rename';

        return view('structure-changes.form', [
            'types' => GroupDivisionChange::TYPES,
            'defaultType' => $type,
            'defaultFrom' => array_values(array_filter([(int) $request->query('from')])),
            'departments' => $departments->map(fn (Department $d) => [
                'id' => $d->id,
                'code' => $d->code,
                'name' => $d->name,
                'position' => $d->position,
                'manual_type' => $d->manual_type,
                'active' => $d->isActive(),
                'directorate_id' => $d->directorate_id,
                'directorate' => $d->directorate?->code,
            ])->values(),
            'directorates' => Directorate::query()->active()->ordered()->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(GroupDivisionChange::TYPES))],
            'effective_date' => ['required', 'date'],
            'decree_number' => ['nullable', 'string', 'max:150'],
            'note' => ['required', 'string', 'max:2000'],
            'from_ids' => ['nullable', 'array'],
            'from_ids.*' => ['integer', 'distinct', 'exists:departments,id'],
            'directorate_id' => ['nullable', 'integer'],
            'targets' => ['nullable', 'array'],
            'targets.*.mode' => ['required', Rule::in(['new', 'existing'])],
            'targets.*.department_id' => ['nullable', 'integer'],
            'targets.*.code' => ['nullable', 'string', 'max:20'],
            'targets.*.name' => ['nullable', 'string', 'max:255'],
            'targets.*.position' => ['nullable', 'string', 'max:255'],
            'targets.*.manual_type' => ['nullable', Rule::in(Department::MANUAL_TYPES)],
            'targets.*.directorate_id' => ['nullable', 'integer'],
        ], [
            'type.required' => 'Jenis perubahan wajib dipilih.',
            'effective_date.required' => 'Tanggal efektif wajib diisi.',
            'note.required' => 'Catatan wajib diisi.',
        ]);

        // Spasi saja tidak dianggap catatan
        if (blank(trim($data['note']))) {
            return back()->withInput()->withErrors(['note' => 'Catatan wajib diisi.']);
        }

        $change = StructureChange::apply($data, $request->user());

        return redirect()->route('backend.structure-changes.index')
            ->with('success', "Perubahan Struktur \"{$change->type_label}\" tersimpan ({$change->reference}).");
    }

    /** "JKTDFQG — Treasury Management Group" per item asal/tujuan. */
    private function describe(GroupDivisionChange $change, string $role): array
    {
        return $change->items->where('role', $role)->map(fn ($item) => [
            'code' => $item->department?->code,
            'name' => $item->department?->name,
            'before_directorate' => $item->before['directorate_id'] ?? null,
            'after_directorate' => $item->after['directorate_id'] ?? null,
        ])->values()->all();
    }
}
