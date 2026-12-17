<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\AuditProcedure;
use App\Models\BankDocument;
use App\Models\BankDocumentCategory;
use App\Models\Batl;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\DocumentFormat;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\RiskAssessment;
use App\Models\RiskImportLog;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Support\AuditBank;
use App\Support\AuditReportBuilder;
use App\Support\Formats\DocumentFormats;
use Database\Seeders\AuditEngagementSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\IamAuditSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji asap seluruh aplikasi: dengan data lengkap di semua modul, setiap halaman (rute GET)
 * harus bisa dibuka tanpa error server, dan setiap rute harus menunjuk ke fungsi yang ada.
 */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    /** Rute yang memang tidak dibuka lewat kunjungan biasa. */
    private const SKIPPED = ['logout', 'verification.verify', 'password.reset', 'storage.local', 'notifications.open'];

    /** Rute yang wajar menjawab 404 pada data contoh (user tanpa foto profil, kertas kerja tanpa lampiran). */
    private const MAY_BE_MISSING = ['users.photo', 'lhps.images.show', 'lhps.surat-kuasa', 'spt.signed', 'audit-programs.signed', 'lhps.signed', 'exsums.signed',
        // Buat EXSUM memerlukan ?lhp= (dibuka dari panel EXSUM di menu Laporan Audit)
        'exsums.create'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-10-02 09:00:00');
    }

    /** Isi semua modul dengan data contoh, lalu kembalikan ID contoh per parameter rute. */
    private function seedEverything(): array
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(AuditEngagementSeeder::class);
        $this->seed(IamAuditSeeder::class);

        $admin = User::role('Admin')->firstOrFail();
        $engagement = AuditEngagement::orderBy('id')->firstOrFail();
        $spt = Spt::firstOrFail();
        $engagement->update(['spt_id' => $spt->id]);

        $finding = Finding::firstOrFail();
        $finding->update(['audit_engagement_id' => $engagement->id, 'pic' => 'Ground Operation Group Head']);
        $recommendation = Recommendation::createFromFinding($finding);

        // Temuan yang melewati target, agar daftar overdue di dashboard terisi
        Finding::create([
            'audit_engagement_id' => $engagement->id, 'title' => 'Temuan lewat target', 'department_id' => $engagement->department_id,
            'severity' => 'HIGH', 'status' => 'DTS_ISSUED', 'target_selesai' => '2026-09-01', 'created_by' => $admin->id,
        ]);

        // Prosedur Audit Program (modul Audit Program menampilkan prosedur per engagement)
        $procedure = new AuditProcedure([
            'audit_engagement_id' => $engagement->id, 'area' => 'Account Payable', 'objective' => 'Memastikan pembayaran sah.',
            'method' => 'Substantive Testing', 'sample_type' => 'Sample', 'sample_size' => 50, 'auditor_id' => $admin->id,
        ]);
        $procedure->setRelation('engagement', $engagement);
        $procedure->save();

        $workingPaper = WorkingPaper::create([
            'wp_code' => 'KKP-2026-001', 'audit_engagement_id' => $engagement->id, 'title' => 'Pengujian Pembayaran Vendor',
            'area' => 'Account Payable', 'prepared_date' => '2026-02-01', 'prepared_by' => $admin->id, 'status' => 'Reviewed',
        ]);
        $attachment = $workingPaper->attachments()->create([
            'file_path' => UploadedFile::fake()->create('kkp.pdf', 20, 'application/pdf')->store('working-papers', 'local'),
            'file_name' => 'kkp.pdf', 'file_size' => 20480, 'uploaded_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('documents.store'), [
            'title' => 'Bukti Audit', 'category' => 'Audit Evidence', 'audit_engagement_id' => $engagement->id, 'version' => 'v1.0',
            'status' => 'Final', 'document_date' => '2026-02-15', 'file' => UploadedFile::fake()->create('bukti.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        // Dokumen Audit Bank SPT (file versi aktif)
        $bankDocument = BankDocument::create([
            'spt_id' => $spt->id, 'category_id' => BankDocumentCategory::where('code', 'SOP')->value('id'),
            'title' => 'SOP Pengadaan', 'created_by' => $admin->id,
        ]);
        $bankVersion = AuditBank::storeVersion($bankDocument, UploadedFile::fake()->create('kkp-final.pdf', 20, 'application/pdf'), $admin);

        $importLog = RiskImportLog::create([
            'file_name' => 'risiko.xlsx', 'total_rows' => 2, 'valid_rows' => 1, 'error_rows' => 1,
            'status' => RiskImportLog::STATUS_FAILED, 'uploaded_by' => $admin->id, 'uploaded_at' => now(),
        ]);
        $importLog->errors()->create(['row_number' => 3, 'field_name' => 'Divisi', 'error_type' => 'Invalid', 'error_message' => 'Divisi tidak ditemukan.']);

        AuditPlan::firstOrFail()->applyAssessment(['spt' => 100, 'audit_program' => 100, 'kkp' => 50]);

        $ids = [
            'spt' => $spt->id,
            'audit_engagement' => $engagement->id,
            'auditEngagement' => $engagement->id,
            'risk_assessment' => RiskAssessment::firstOrFail()->id,
            'working_paper' => $workingPaper->id,
            'workingPaper' => $workingPaper->id,
            'attachment' => $attachment->id,
            'audit_program' => $procedure->id,
            'auditProgram' => $procedure->id,
            'finding' => $finding->id,
            'recommendation' => $recommendation->id,
            'code' => Recommendation::groupCode($recommendation->rec_code), // detail seluruh rekomendasi satu audit
            'dataset' => 'users', // export Excel backend
            // Perubahan Format Surat (backend): cabang, jenis surat dengan draft, dan gambar format
            'group' => 'kkp',
            'type' => tap('kkp', fn ($type) => DocumentFormat::create(DocumentFormats::type($type)->starter() + ['type' => $type, 'name' => 'Draft uji'])),
            'name' => tap(str_repeat('a', 40).'.png', fn ($name) => Storage::disk('local')->put('format-images/'.$name, 'isi')),
            'document' => AuditDocument::firstOrFail()->id,
            // Revisi lama dokumen di menu Documents
            'revision' => tap(AuditDocument::firstOrFail(), fn ($doc) => Storage::disk('local')->put('audit-documents/revisi.pdf', 'isi'))->revisions()->create([
                'revision' => 1, 'file_path' => 'audit-documents/revisi.pdf', 'file_name' => 'revisi.pdf', 'file_size' => 3, 'saved_by' => $admin->id, 'saved_at' => now(),
            ])->id,
            'lhp' => Lhp::firstOrFail()->id,
            'exsum' => Exsum::create([
                'lhp_id' => Lhp::firstOrFail()->id, 'spt_id' => Lhp::firstOrFail()->spt_id, 'nomor' => 'CITILINK/JKTDA/SUM-900/2026',
                'tanggal' => now(), 'perihal' => 'EXSUM Contoh', 'status' => 'DRAFT', 'lesson_learned' => 'Pelajaran contoh.',
            ])->id,
            'file' => 'contoh.png',
            'batl' => Batl::create([
                'nomor_batl' => 'BATL/IA/2026/001', 'tanggal_batl' => now(), 'spt_id' => Lhp::firstOrFail()->spt_id, 'judul_batl' => 'BATL Contoh',
            ])->id,
            'department' => Department::firstOrFail()->id,
            'directorate' => Directorate::firstOrFail()->id,
            'division' => $engagement->department_id,
            'audit_plan' => AuditPlan::firstOrFail()->id,
            'user' => $admin->id,
            'log' => $importLog->id,
            'bankDocument' => $bankDocument->id,
            'version' => $bankVersion->id,
            'category' => BankDocumentCategory::firstOrFail()->id,
        ];

        return [$admin, $ids];
    }

    public function test_every_route_points_to_an_existing_controller_method(): void
    {
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getAction('controller');
            if (! is_string($action)) {
                continue;
            }

            [$class, $method] = array_pad(explode('@', $action), 2, '__invoke');
            if (! class_exists($class) || ! method_exists($class, $method)) {
                $missing[] = implode('|', $route->methods()).' '.$route->uri().' => '.class_basename($class).'@'.$method;
            }
        }

        $this->assertSame([], $missing, 'Rute berikut menunjuk ke fungsi yang tidak ada.');
    }

    public function test_every_page_opens_without_server_error(): void
    {
        [$admin, $ids] = $this->seedEverything();
        // User biasa (tanpa role akun); peran audit ditetapkan per SPT
        $auditor = User::where('email', 'agata.rangga@citilink.co.id')->firstOrFail();

        $failures = [];
        $opened = 0;

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! in_array('GET', $route->methods(), true) || ! $name || in_array($name, self::SKIPPED, true)) {
                continue;
            }

            // Laporan dibuka untuk setiap jenisnya; parameter lain memakai data contoh
            $variants = in_array('report', $route->parameterNames(), true)
                ? array_map(fn (string $report) => ['report' => $report] + $ids, array_keys(AuditReportBuilder::REPORTS))
                : [$ids];

            foreach ($variants as $parameters) {
                $bound = array_intersect_key($parameters, array_flip($route->parameterNames()));
                if (count($bound) !== count($route->parameterNames())) {
                    $failures[] = "{$name}: tidak ada data contoh untuk parameter rute";

                    continue;
                }

                foreach (['Admin' => $admin, 'Ketua Tim' => $auditor] as $label => $user) {
                    $response = $this->actingAs($user)->get(route($name, $bound));
                    $opened++;

                    $status = $response->getStatusCode();

                    if ($status >= 500) {
                        $failures[] = "{$name} [{$label}]: HTTP {$status} ".mb_substr((string) $response->exception?->getMessage(), 0, 160);
                    } elseif ($status === 404 && ! in_array($name, self::MAY_BE_MISSING, true)) {
                        // 404 berarti data contoh tidak cocok dengan rute, sehingga halamannya belum benar-benar teruji
                        $failures[] = "{$name} [{$label}]: HTTP 404";
                    }
                }
            }
        }

        $this->assertSame([], $failures, 'Halaman berikut gagal dibuka.');
        $this->assertGreaterThan(100, $opened);
    }

    public function test_main_pages_show_their_data_for_admin(): void
    {
        $this->seedEverything();
        // Dokumen audit hanya untuk nama di SPT; Super Admin melihat semuanya
        $admin = User::role(User::SUPER_ADMIN_ROLE)->first() ?? $this->superAdmin();

        // Halaman utama tiap modul terbuka (200) dan menampilkan data contoh yang baru dibuat
        $pages = [
            'dashboard' => 'Temuan lewat target',
            'risk-assessments.dashboard' => 'Ranking Risk per Group Divisi',
            'risk-assessments.index' => 'Risk Assessment List',
            'audit-plans.index' => 'AA-2026-001',
            'spt.index' => 'SPT/IA/09/2026/001',
            'audit-engagements.index' => 'AE-2026-001',
            'audit-programs.index' => 'Account Payable',
            'working-papers.index' => 'KKP-2026-001',
            'findings.index' => 'Keterlambatan Rekonsiliasi Dokumen Manifest Flight Ops',
            'findings.bank' => 'Keterlambatan Rekonsiliasi Dokumen Manifest Flight Ops',
            'audit-bank.index' => 'Audit Bank',
            'recommendations.index' => 'Memperketat monitoring harian',
            'tindak-lanjut.index' => 'Keterlambatan Rekonsiliasi Dokumen Manifest Flight Ops',
            'documents.index' => 'Bukti Audit',
            'reports.index' => 'Annual Audit Report',
            'lhps.index' => 'LHP/IA/2026/001',
            'notifications.index' => 'Notifikasi',
            'calendar.index' => '2026',
            'workdays.index' => 'Hari Kerja',
            'departments.index' => 'Group Divisi',
            'directorates.index' => 'Direktur Utama',
            'profile.edit' => 'Informasi Profil',
        ];

        $problems = [];
        foreach ($pages as $routeName => $expected) {
            $response = $this->actingAs($admin)->get(route($routeName));

            if ($response->getStatusCode() !== 200) {
                $problems[] = "{$routeName}: HTTP {$response->getStatusCode()}";
            } elseif (! str_contains($response->getContent(), e($expected))) {
                $problems[] = "{$routeName}: tidak menampilkan \"{$expected}\"";
            }
        }

        $this->assertSame([], $problems);
    }
}
