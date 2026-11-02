<?php

namespace App\Http\Controllers;

use App\Models\RiskAssessment;
use App\Models\RiskImportLog;
use App\Support\AuditTrail;
use App\Support\Risk\RiskAccess;
use App\Support\Risk\RiskImportValidator;
use App\Support\Risk\RiskSpreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import Risk Assessment: unduh template → unggah → validasi → preview → konfirmasi.
 * Data baru masuk ke database setelah seluruh baris valid dan user menekan Import Data.
 */
class RiskImportController extends Controller
{
    private const DISK = 'local';

    private const FOLDER = 'risk-imports';

    /** Tipe yang dilaporkan server untuk file .xlsx (pada dasarnya arsip zip). */
    private const MIME_TYPES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip',
        'application/octet-stream',
    ];

    public function template(): StreamedResponse
    {
        Gate::authorize('risk.template');

        return RiskSpreadsheet::download(RiskSpreadsheet::template(), 'template-risk-assessment.xlsx');
    }

    public function create(Request $request): View
    {
        Gate::authorize('risk.import');

        return view('risk-assessments.import.create', [
            'logs' => $this->visibleLogs($request)->with('uploader')->latest('uploaded_at')->latest('id')->paginate((int) config('risk.per_page', 10)),
        ]);
    }

    public function store(Request $request, RiskImportValidator $validator): RedirectResponse
    {
        Gate::authorize('risk.import');

        $maxKb = (int) config('risk.import.max_file_kb', 5120);

        $request->validate([
            // Isi file diperiksa lagi saat dibaca: file .xlsx yang rusak atau palsu ditolak oleh validator import.
            'file' => ['required', 'file', 'extensions:xlsx', 'mimetypes:'.implode(',', self::MIME_TYPES), 'max:'.$maxKb],
        ], [
            'file.required' => 'Pilih file template yang sudah diisi.',
            'file.extensions' => 'Format file tidak diperbolehkan. Unggah file Excel (.xlsx) dari menu Download Template.',
            'file.mimetypes' => 'Format file tidak diperbolehkan. Unggah file Excel (.xlsx) dari menu Download Template.',
            'file.max' => 'Ukuran file melebihi batas '.round($maxKb / 1024).' MB.',
        ]);

        $file = $request->file('file');
        $path = $file->storeAs(self::FOLDER, Str::uuid().'.xlsx', self::DISK);
        $result = $validator->validate(Storage::disk(self::DISK)->path($path), $request->user());
        $failed = $result['errors'] !== [];

        $log = DB::transaction(function () use ($request, $file, $path, $result, $failed) {
            $log = RiskImportLog::create([
                'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'stored_path' => $failed ? null : $path,
                'total_rows' => $result['total_rows'],
                'valid_rows' => $result['valid_rows'],
                'error_rows' => $result['error_rows'],
                'status' => $failed ? RiskImportLog::STATUS_FAILED : RiskImportLog::STATUS_VALIDATED,
                'uploaded_by' => $request->user()->id,
                'uploaded_at' => now(),
            ]);

            $log->errors()->createMany($this->errorRecords($result['errors']));

            return $log;
        });

        if ($failed) {
            Storage::disk(self::DISK)->delete($path);
            AuditTrail::record('risk.import_failed', $log, $this->summary($log) + ['errors' => count($result['errors'])]);
        }

        return redirect()->route('risk-assessments.import.show', $log);
    }

    public function show(Request $request, RiskImportLog $log, RiskImportValidator $validator): View
    {
        $this->authorizeLog($request, $log);

        $preview = [];
        if ($log->awaitsConfirmation() && $this->fileExists($log)) {
            $result = $validator->validate(Storage::disk(self::DISK)->path($log->stored_path), $request->user());
            $preview = array_slice($result['rows'], 0, (int) config('risk.import.preview_rows', 200), true);
        }

        return view('risk-assessments.import.show', [
            'log' => $log->load('uploader'),
            'importErrors' => $log->errors()->orderBy('row_number')->orderBy('id')->get(),
            'preview' => $preview,
            'fileMissing' => $log->awaitsConfirmation() && ! $this->fileExists($log),
        ]);
    }

    public function confirm(Request $request, RiskImportLog $log, RiskImportValidator $validator): RedirectResponse
    {
        $this->authorizeLog($request, $log);

        if (! $log->awaitsConfirmation() || ! $this->fileExists($log)) {
            return redirect()->route('risk-assessments.import.show', $log)
                ->with('error', 'Import ini sudah diproses atau dibatalkan. Unggah ulang file untuk mengimpor.');
        }

        // Validasi ulang tepat sebelum menyimpan: master divisi atau data risiko bisa berubah sejak preview.
        $result = $validator->validate(Storage::disk(self::DISK)->path($log->stored_path), $request->user());

        if ($result['errors'] !== []) {
            DB::transaction(function () use ($log, $result) {
                $log->errors()->delete();
                $log->errors()->createMany($this->errorRecords($result['errors']));
                $log->update([
                    'status' => RiskImportLog::STATUS_FAILED,
                    'valid_rows' => $result['valid_rows'],
                    'error_rows' => $result['error_rows'],
                ]);
            });
            $this->discardFile($log);
            AuditTrail::record('risk.import_failed', $log, $this->summary($log) + ['errors' => count($result['errors'])]);

            return redirect()->route('risk-assessments.import.show', $log)
                ->with('error', 'Data berubah sejak file divalidasi, sehingga import dibatalkan. Perbaiki kesalahan di bawah lalu unggah ulang.');
        }

        // Semua baris masuk atau tidak sama sekali
        DB::transaction(function () use ($request, $log, $result) {
            RiskAssessment::withoutAuditTrail(function () use ($request, $result) {
                // Nomor Risk ID dihitung sekali lalu diurutkan, bukan dicari ulang per baris
                $number = (int) substr(RiskAssessment::nextCode(), 3);

                foreach ($result['rows'] as $row) {
                    unset($row['division_name']);
                    RiskAssessment::create($row + [
                        'risk_code' => sprintf('RA-%03d', $number++),
                        'created_by' => $request->user()->id,
                    ]);
                }
            });

            $log->update(['status' => RiskImportLog::STATUS_IMPORTED, 'imported_at' => now()]);
        });

        $this->discardFile($log);
        AuditTrail::record('risk.imported', $log, $this->summary($log));

        return redirect()->route('risk-assessments.index')
            ->with('status', "{$log->valid_rows} data Risk Assessment berhasil diimpor dari {$log->file_name}.");
    }

    public function destroy(Request $request, RiskImportLog $log): RedirectResponse
    {
        $this->authorizeLog($request, $log);

        if ($log->awaitsConfirmation()) {
            $log->update(['status' => RiskImportLog::STATUS_CANCELLED]);
            $this->discardFile($log);
            AuditTrail::record('risk.import_cancelled', $log, $this->summary($log));
        }

        return redirect()->route('risk-assessments.import.create')->with('status', 'Import dibatalkan. Tidak ada data yang disimpan.');
    }

    /* ------------------------------------------------------------------ Pembantu */

    /** User dengan hak pengaturan (Admin) melihat semua riwayat import; user lain hanya unggahannya sendiri. */
    private function visibleLogs(Request $request): Builder
    {
        return RiskImportLog::query()
            ->when(! RiskAccess::can($request->user(), 'settings'), fn (Builder $query) => $query->where('uploaded_by', $request->user()->id));
    }

    private function authorizeLog(Request $request, RiskImportLog $log): void
    {
        Gate::authorize('risk.import');

        abort_unless($this->visibleLogs($request)->whereKey($log->id)->exists(), 403);
    }

    /**
     * @param  array<int, array{row: int, field: string, type: string, message: string}>  $errors
     * @return array<int, array<string, mixed>>
     */
    private function errorRecords(array $errors): array
    {
        return array_map(fn (array $error) => [
            'row_number' => $error['row'],
            'field_name' => mb_substr($error['field'], 0, 100),
            'error_type' => $error['type'],
            'error_message' => mb_substr($error['message'], 0, 500),
        ], $errors);
    }

    private function fileExists(RiskImportLog $log): bool
    {
        return $log->stored_path && Storage::disk(self::DISK)->exists($log->stored_path);
    }

    private function discardFile(RiskImportLog $log): void
    {
        if ($log->stored_path) {
            Storage::disk(self::DISK)->delete($log->stored_path);
            $log->update(['stored_path' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(RiskImportLog $log): array
    {
        return [
            'file_name' => $log->file_name,
            'total_rows' => $log->total_rows,
            'valid_rows' => $log->valid_rows,
            'error_rows' => $log->error_rows,
            'status' => $log->status,
        ];
    }
}
