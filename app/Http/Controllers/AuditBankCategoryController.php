<?php

namespace App\Http\Controllers;

use App\Models\BankDocumentCategory;
use App\Support\AuditBank;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pengaturan kategori Audit Bank (Administrator, Gate manage-data):
 * menambah kategori Data Pendukung, mengatur wajib/opsional kategori dokumen audit untuk kelengkapan, aktif/nonaktif.
 * Nama & kode enam kategori inti (KKP, DTS, LHP, Exsum, MTL, BATL) tidak dapat diubah.
 */
class AuditBankCategoryController extends Controller
{
    public function index(): View
    {
        return view('audit-bank.categories', [
            'categories' => BankDocumentCategory::ordered()->withCount(['documents' => fn ($q) => $q->active()])->get()->groupBy('group'),
            'groups' => BankDocumentCategory::GROUPS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // Kategori baru hanya untuk Data Pendukung; dokumen audit mengikuti menu AMS
            'group' => ['required', Rule::in([BankDocumentCategory::GROUP_SUPPORTING])],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_required' => ['nullable', 'boolean'],
        ], ['name.required' => 'Nama kategori wajib diisi.']);

        $code = Str::upper(Str::limit(Str::slug($validated['name'], '_'), 30, ''));
        $duplicate = BankDocumentCategory::where('group', $validated['group'])
            ->where(fn ($q) => $q->where('code', $code)->orWhereRaw('LOWER(name) = ?', [Str::lower($validated['name'])]))
            ->exists();
        if ($duplicate || $code === '') {
            return back()->withErrors(['name' => 'Kategori dengan nama tersebut sudah ada.'])->withInput();
        }

        $category = BankDocumentCategory::create([
            'group' => $validated['group'],
            'code' => $code,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            // Data Pendukung tidak dihitung pada kelengkapan dokumen audit
            'is_required' => false,
            'is_core' => false,
            'is_active' => true,
            'sort_order' => (int) BankDocumentCategory::max('sort_order') + 1,
        ]);
        AuditBank::log('category_create', $category, null, ['category' => $category->name, 'group' => BankDocumentCategory::GROUPS[$category->group]]);

        return back()->with('status', "Kategori {$category->name} ditambahkan.");
    }

    public function update(Request $request, BankDocumentCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [$category->is_core ? 'nullable' : 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], ['name.required' => 'Nama kategori wajib diisi.']);

        $category->fill([
            // Nama kategori inti tetap (tidak boleh diubah)
            'name' => $category->is_core ? $category->name : $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_required' => $category->isAudit() && $request->boolean('is_required'),
            'is_active' => $request->boolean('is_active'),
        ]);
        $changes = $category->getDirty();
        $category->save();

        if ($changes) {
            AuditBank::log('category_update', $category, null, ['category' => $category->name, 'fields' => implode(', ', array_keys($changes))]);
        }

        return back()->with('status', "Kategori {$category->name} diperbarui.");
    }
}
