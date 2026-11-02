<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskImportLog;
use App\Models\User;
use App\Support\Risk\RiskSheet;
use App\Support\Risk\RiskSpreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RiskImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function userWithRole(string $role, ?Department $department = null): User
    {
        Role::findOrCreate($role);
        $user = User::factory()->create(['department_id' => $department?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function row(array $overrides = []): array
    {
        return $overrides + [
            'no' => 1,
            'year' => 2026,
            'division' => 'Information Technology Group',
            'process' => 'Pengelolaan hak akses aplikasi',
            'title' => 'Akses tidak sah ke sistem keuangan',
            'cause' => 'Hak akses pegawai mutasi belum dicabut',
            'likelihood' => 3,
            'impact' => 5,
            'mitigation' => 'Otomasi pencabutan akses',
            'pic' => 'IT Security Manager',
            'target_date' => '31-12-2026',
        ];
    }

    /** Isi template resmi dengan $rows (mulai baris 2), lalu jadikan file unggahan. */
    private function file(array $rows, ?callable $mutate = null): UploadedFile
    {
        $spreadsheet = RiskSpreadsheet::template();
        $sheet = $spreadsheet->getSheetByName(RiskSheet::DATA_SHEET);
        $fields = array_keys(RiskSheet::columns());

        foreach (array_values($rows) as $index => $row) {
            foreach ($row as $field => $value) {
                $sheet->setCellValue([array_search($field, $fields, true) + 1, $index + 2], $value);
            }
        }

        if ($mutate) {
            $mutate($sheet, $fields);
        }

        $path = tempnam(sys_get_temp_dir(), 'risk-import').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'risiko-2026.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function upload(User $user, UploadedFile $file): RiskImportLog
    {
        $this->actingAs($user)->post(route('risk-assessments.import.store'), ['file' => $file])->assertSessionHasNoErrors();

        $log = RiskImportLog::latest('id')->firstOrFail();
        $this->assertSame(route('risk-assessments.import.show', $log), route('risk-assessments.import.show', RiskImportLog::latest('id')->first()));

        return $log;
    }

    /** @return array<int, string> "row|field|type" */
    private function errorKeys(RiskImportLog $log): array
    {
        return $log->errors()->orderBy('row_number')->orderBy('id')->get()
            ->map(fn ($error) => "{$error->row_number}|{$error->field_name}|{$error->error_type}")->all();
    }

    public function test_template_can_be_downloaded_and_matches_import_structure(): void
    {
        $response = $this->actingAs($this->userWithRole('Admin'))->get(route('risk-assessments.template'))->assertOk();
        $this->assertStringContainsString('template-risk-assessment.xlsx', $response->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'risk-template').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = IOFactory::load($path);
        unlink($path);

        $this->assertSame(
            [RiskSheet::DATA_SHEET, RiskSheet::GUIDE_SHEET, RiskSheet::EXAMPLE_SHEET, RiskSheet::DIVISION_SHEET],
            $spreadsheet->getSheetNames()
        );

        $headers = $spreadsheet->getSheetByName(RiskSheet::DATA_SHEET)->rangeToArray('A1:S1')[0];
        $this->assertSame(['No', 'Tahun *', 'Group Divisi *', 'Unit/Departemen', 'Risk Owner', 'Aktivitas/Proses *', 'Jenis Risiko', 'Risiko *',
            'Penyebab', 'Dampak', 'Existing Control', 'Likelihood *', 'Impact *', 'Mitigasi', 'Action Plan', 'PIC', 'Target', 'Status', 'Catatan'], $headers);

        // Petunjuk pengisian: field wajib, format tanggal, rentang Likelihood & Impact, daftar divisi
        $guide = collect($spreadsheet->getSheetByName(RiskSheet::GUIDE_SHEET)->toArray())->flatten()->filter()->implode(' | ');
        $this->assertStringContainsString('PETUNJUK PENGISIAN', $guide);
        $this->assertStringContainsString('Kolom bertanda * wajib diisi', $guide);
        $this->assertStringContainsString('DD-MM-YYYY', $guide);
        $this->assertStringContainsString('Angka 1–5', $guide);
        $this->assertStringContainsString('Almost Certain', $guide);

        $divisions = array_column($spreadsheet->getSheetByName(RiskSheet::DIVISION_SHEET)->toArray(), 0);
        $this->assertContains('Information Technology Group', $divisions);
        // Hanya Group Divisi aktif (kode lama / baris direktorat lama yang nonaktif tidak ditawarkan)
        $this->assertSame(Department::active()->count() + 1, count($divisions));
        $this->assertNotContains('Finance Directorate', $divisions);

        // Template kosong (belum diisi) ditolak dengan pesan yang jelas
        $log = $this->upload($this->userWithRole('Admin'), $this->file([]));
        $this->assertSame(RiskImportLog::STATUS_FAILED, $log->status);
        $this->assertSame(['2|Data|Empty'], $this->errorKeys($log));
    }

    public function test_old_template_with_divisi_header_is_still_accepted_and_inactive_group_is_rejected(): void
    {
        $admin = $this->userWithRole('Admin');

        // Template lama (sebelum istilah Group Divisi): header kolom "Divisi *"
        $log = $this->upload($admin, $this->file([$this->row()], function ($sheet, array $fields) {
            $sheet->setCellValue([array_search('division', $fields, true) + 1, 1], 'Divisi *');
        }));
        $this->assertSame([RiskImportLog::STATUS_VALIDATED, 1, 0], [$log->status, $log->valid_rows, $log->error_rows]);

        // Group Divisi nonaktif (baris direktorat lama) tidak dapat dipakai untuk risiko baru
        $log = $this->upload($admin, $this->file([$this->row(['division' => 'JKTDFQG'])]));
        $this->assertSame(['2|Group Divisi|Invalid'], $this->errorKeys($log));
    }

    public function test_valid_file_is_previewed_then_imported_after_confirmation(): void
    {
        $admin = $this->userWithRole('Admin');

        $log = $this->upload($admin, $this->file([
            $this->row(),
            $this->row(['no' => 2, 'division' => 'JKTWAQG', 'title' => 'Salah saji laporan keuangan', 'process' => 'Akuntansi sewa pesawat',
                'likelihood' => 4, 'impact' => 5, 'category' => 'financial risk', 'status' => 'In Progress', 'target_date' => '15/01/2027']),
            [], // baris kosong dilewati
            $this->row(['no' => 3, 'title' => 'Risiko tanpa target', 'likelihood' => 1, 'impact' => 2, 'target_date' => null]),
        ]));

        // Lolos validasi, tetapi belum ada data yang masuk
        $this->assertSame(RiskImportLog::STATUS_VALIDATED, $log->status);
        $this->assertSame([3, 3, 0], [$log->total_rows, $log->valid_rows, $log->error_rows]);
        $this->assertSame(0, RiskAssessment::count());
        Storage::disk('local')->assertExists($log->stored_path);

        $this->actingAs($admin)->get(route('risk-assessments.import.show', $log))
            ->assertOk()
            ->assertSee('File berhasil divalidasi.')
            ->assertSee('Preview Data')
            ->assertSee('Salah saji laporan keuangan')
            ->assertSee('Accounting Group')
            ->assertSee('Import Data (3)')
            ->assertSee('Cancel');

        $this->actingAs($admin)->post(route('risk-assessments.import.confirm', $log))
            ->assertRedirect(route('risk-assessments.index'))
            ->assertSessionHas('status');

        $this->assertSame(3, RiskAssessment::count());
        $log->refresh();
        $this->assertSame(RiskImportLog::STATUS_IMPORTED, $log->status);
        $this->assertNotNull($log->imported_at);
        $this->assertNull($log->stored_path);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Perhitungan import = perhitungan input manual
        $risk = RiskAssessment::where('title', 'Salah saji laporan keuangan')->first();
        $this->assertSame([20, 'Extreme'], [$risk->risk_score, $risk->risk_level]);
        $this->assertSame('Accounting Group', $risk->division_name);
        $this->assertSame('Financial Risk', $risk->category);
        $this->assertSame('In Progress', $risk->status);
        $this->assertSame('2027-01-15', $risk->target_date->format('Y-m-d'));
        $this->assertSame($admin->id, $risk->created_by);
        $this->assertSame(['RA-001', 'RA-002', 'RA-003'], RiskAssessment::orderBy('id')->pluck('risk_code')->all());

        $first = RiskAssessment::where('title', 'Akses tidak sah ke sistem keuangan')->first();
        $this->assertSame([15, 'High', 'Open', '2026-12-31'], [$first->risk_score, $first->risk_level, $first->status, $first->target_date->format('Y-m-d')]);

        // Audit trail: satu catatan import, bukan satu per baris
        $audit = AuditLog::where('action', 'risk.imported')->get();
        $this->assertCount(1, $audit);
        $this->assertSame(['risiko-2026.xlsx', 3, 3, 0], [$audit[0]->changes['file_name'], $audit[0]->changes['total_rows'], $audit[0]->changes['valid_rows'], $audit[0]->changes['error_rows']]);
        $this->assertSame(0, AuditLog::where('action', 'risk.created')->count());

        // Konfirmasi kedua tidak menggandakan data
        $this->actingAs($admin)->post(route('risk-assessments.import.confirm', $log))->assertSessionHas('error');
        $this->assertSame(3, RiskAssessment::count());
    }

    public function test_errors_are_reported_by_row_and_field_and_nothing_is_imported(): void
    {
        $admin = $this->userWithRole('Admin');

        $log = $this->upload($admin, $this->file([
            $this->row(),                                                             // row 2: valid
            $this->row(['title' => 'Risiko A', 'division' => 'Financee']),            // row 3: divisi tidak terdaftar
            $this->row(['title' => 'Risiko B', 'likelihood' => 8]),                   // row 4: likelihood di luar 1–5
            $this->row(['title' => 'Risiko C', 'impact' => null]),                    // row 5: impact kosong
            $this->row(['title' => 'Risiko D', 'target_date' => '2026/12/31']),       // row 6: format tanggal salah
            $this->row(['title' => 'Risiko E', 'division' => null, 'year' => 'dua ribu', 'likelihood' => 2.5, 'status' => 'Selesai', 'category' => 'Lainnya']), // row 7
        ]));

        $this->assertSame(RiskImportLog::STATUS_FAILED, $log->status);
        $this->assertSame([6, 1, 5], [$log->total_rows, $log->valid_rows, $log->error_rows]);
        $this->assertNull($log->stored_path);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->assertSame([
            '3|Group Divisi|Invalid',
            '4|Likelihood|Invalid',
            '5|Impact|Empty',
            '6|Target|Invalid Format',
            '7|Group Divisi|Empty',
            '7|Tahun|Invalid',
            '7|Likelihood|Invalid',
            '7|Jenis Risiko|Invalid',
            '7|Status|Invalid',
        ], $this->errorKeys($log));

        $messages = $log->errors()->pluck('error_message', 'row_number');
        $this->assertStringContainsString('Group Divisi "Financee" tidak ditemukan', $messages[3]);
        $this->assertStringContainsString('Nilai harus berada antara 1–5', $messages[4]);
        $this->assertSame('Kolom "Impact" wajib diisi.', $messages[5]);
        $this->assertStringContainsString('Gunakan format DD-MM-YYYY', $messages[6]);

        // Satu baris valid pun tidak ikut masuk
        $this->assertSame(0, RiskAssessment::count());

        $this->actingAs($admin)->get(route('risk-assessments.import.show', $log))
            ->assertOk()
            ->assertSee('Import Gagal')
            ->assertSee('Ditemukan 9 kesalahan pada file Anda.')
            ->assertSee('Import tidak dapat dilanjutkan karena terdapat 5 data yang harus diperbaiki.')
            ->assertSee('Financee')
            ->assertSee('Invalid Format')
            ->assertDontSee('Import Data (');

        // Tidak ada yang bisa dikonfirmasi
        $this->actingAs($admin)->post(route('risk-assessments.import.confirm', $log))->assertSessionHas('error');
        $this->assertSame(0, RiskAssessment::count());

        $audit = AuditLog::where('action', 'risk.import_failed')->first();
        $this->assertSame([6, 1, 5, 9], [$audit->changes['total_rows'], $audit->changes['valid_rows'], $audit->changes['error_rows'], $audit->changes['errors']]);
    }

    public function test_wrong_file_and_wrong_structure_are_rejected(): void
    {
        $admin = $this->userWithRole('Admin');

        // Bukan .xlsx
        $this->actingAs($admin)->post(route('risk-assessments.import.store'), ['file' => UploadedFile::fake()->create('risiko.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $this->actingAs($admin)->post(route('risk-assessments.import.store'), [])->assertSessionHasErrors('file');
        $this->assertSame(0, RiskImportLog::count());

        // Berekstensi .xlsx tetapi bukan file Excel
        $log = $this->upload($admin, UploadedFile::fake()->createWithContent('palsu.xlsx', 'bukan file excel'));
        $this->assertSame(RiskImportLog::STATUS_FAILED, $log->status);
        $this->assertSame(['0|File|Structure'], $this->errorKeys($log));

        // Header diganti, dihapus, dan ditambah
        $log = $this->upload($admin, $this->file([$this->row()], function (Worksheet $sheet, array $fields) {
            $sheet->setCellValue([array_search('impact', $fields, true) + 1, 1], 'Risk Score');
            $sheet->setCellValue([array_search('pic', $fields, true) + 1, 1], null);
            $sheet->setCellValue([count($fields) + 1, 1], 'Kolom Tambahan');
        }));

        $this->assertSame(RiskImportLog::STATUS_FAILED, $log->status);
        $messages = $log->errors()->pluck('error_message')->all();
        $this->assertContains('Header "Impact" tidak ditemukan.', $messages);
        $this->assertContains('Header "PIC" tidak ditemukan.', $messages);
        $this->assertContains('Header "Risk Score" tidak dikenal. Jangan menambah atau mengganti nama kolom template.', $messages);
        $this->assertContains('Header "Kolom Tambahan" tidak dikenal. Jangan menambah atau mengganti nama kolom template.', $messages);
        $this->assertTrue($log->errors()->get()->every(fn ($error) => $error->row_number === 1 && $error->error_type === 'Structure'));

        // Sheet data dihapus/diganti nama
        $log = $this->upload($admin, $this->file([$this->row()], fn (Worksheet $sheet) => $sheet->setTitle('Sheet1')));
        $this->assertStringContainsString('Sheet "Data Risiko" tidak ditemukan', $log->errors()->first()->error_message);

        $this->assertSame(0, RiskAssessment::count());
    }

    public function test_duplicates_in_file_and_in_database_are_flagged(): void
    {
        $admin = $this->userWithRole('Admin');
        $it = Department::where('code', 'JKTIXQG')->first();

        RiskAssessment::create(['year' => 2026, 'department_id' => $it->id, 'process' => 'Backup data', 'title' => 'Backup gagal dipulihkan', 'likelihood' => 2, 'impact' => 4]);

        $log = $this->upload($admin, $this->file([
            $this->row(),                                                                          // row 2
            $this->row(['title' => 'Risiko lain']),                                               // row 3
            $this->row(['division' => 'JKTIXQG', 'title' => ' AKSES tidak sah ke sistem keuangan ']), // row 4: duplikat row 2
            $this->row(['process' => 'backup data', 'title' => 'Backup gagal dipulihkan']),       // row 5: sudah ada di sistem
            $this->row(['year' => 2027]),                                                         // row 6: tahun berbeda, bukan duplikat
        ]));

        $this->assertSame(RiskImportLog::STATUS_FAILED, $log->status);
        $this->assertSame(['4|Risiko|Duplicate', '5|Risiko|Duplicate'], $this->errorKeys($log));

        $messages = $log->errors()->pluck('error_message', 'row_number');
        $this->assertSame('Risk Assessment terindikasi duplikat dengan data pada Row 2.', $messages[4]);
        $this->assertStringContainsString('sudah ada di sistem (RA-001)', $messages[5]);
        $this->assertSame(1, RiskAssessment::count());
    }

    public function test_excel_date_cells_are_accepted_as_target(): void
    {
        $admin = $this->userWithRole('Admin');

        $log = $this->upload($admin, $this->file([$this->row(['target_date' => null])], function (Worksheet $sheet, array $fields) {
            $cell = [array_search('target_date', $fields, true) + 1, 2];
            $sheet->setCellValue($cell, Date::PHPToExcel(new \DateTime('2026-11-30')));
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DDMMYYYY);
        }));

        $this->assertSame(RiskImportLog::STATUS_VALIDATED, $log->status);
        $this->actingAs($admin)->post(route('risk-assessments.import.confirm', $log));
        $this->assertSame('2026-11-30', RiskAssessment::first()->target_date->format('Y-m-d'));
    }

    public function test_import_is_revalidated_on_confirm_and_can_be_cancelled(): void
    {
        $admin = $this->userWithRole('Admin');
        $it = Department::where('code', 'JKTIXQG')->first();

        // Dibatalkan: tidak ada data, file sementara dihapus
        $cancelled = $this->upload($admin, $this->file([$this->row()]));
        $this->actingAs($admin)->delete(route('risk-assessments.import.destroy', $cancelled))->assertRedirect(route('risk-assessments.import.create'));
        $this->assertSame(RiskImportLog::STATUS_CANCELLED, $cancelled->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, RiskAssessment::count());

        // Data yang sama ditambahkan orang lain setelah preview: konfirmasi ditolak, tidak ada baris yang masuk
        $log = $this->upload($admin, $this->file([$this->row(), $this->row(['title' => 'Risiko kedua'])]));
        $this->assertSame(RiskImportLog::STATUS_VALIDATED, $log->status);

        RiskAssessment::create(['year' => 2026, 'department_id' => $it->id, 'process' => 'Pengelolaan hak akses aplikasi',
            'title' => 'Akses tidak sah ke sistem keuangan', 'likelihood' => 1, 'impact' => 1]);

        $this->actingAs($admin)->post(route('risk-assessments.import.confirm', $log))
            ->assertRedirect(route('risk-assessments.import.show', $log))
            ->assertSessionHas('error');

        $log->refresh();
        $this->assertSame(RiskImportLog::STATUS_FAILED, $log->status);
        $this->assertSame(['2|Risiko|Duplicate'], $this->errorKeys($log));
        $this->assertSame(1, RiskAssessment::count());
    }

    public function test_only_system_admin_can_import(): void
    {
        $it = Department::where('code', 'JKTIXQG')->first();
        $owner = $this->userWithRole('Auditee Head', $it);
        $admin = $this->userWithRole('Admin');

        // Risk Owner hanya dapat mengunduh template; import (tambah data) hanya oleh Administrator
        $this->actingAs($owner)->get(route('risk-assessments.template'))->assertOk();
        $this->actingAs($owner)->get(route('risk-assessments.import.create'))->assertForbidden();
        $this->actingAs($owner)->post(route('risk-assessments.import.store'), ['file' => $this->file([$this->row()])])->assertForbidden();

        $this->actingAs($admin)->get(route('risk-assessments.import.create'))->assertOk()->assertSee('Unggah File');
        $valid = $this->upload($admin, $this->file([$this->row()]));
        $this->actingAs($owner)->post(route('risk-assessments.import.confirm', $valid))->assertForbidden();
        $this->actingAs($owner)->get(route('risk-assessments.import.show', $valid))->assertForbidden();
        $this->actingAs($admin)->post(route('risk-assessments.import.confirm', $valid))->assertRedirect(route('risk-assessments.index'));
        $this->assertSame([$it->id], RiskAssessment::pluck('department_id')->all());

        // Auditor & Management tidak boleh import
        foreach (['Ketua Tim', 'Executive'] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAs($user)->post(route('risk-assessments.import.store'), ['file' => $this->file([$this->row(['title' => 'X'])])])->assertForbidden();
            $this->actingAs($user)->post(route('risk-assessments.import.confirm', $valid))->assertForbidden();
        }

        $this->assertSame(1, RiskAssessment::count());
    }
}
