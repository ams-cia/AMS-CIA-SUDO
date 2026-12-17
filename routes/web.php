<?php

use App\Http\Controllers\AuditBankCategoryController;
use App\Http\Controllers\AuditBankController;
use App\Http\Controllers\AuditBankDocumentController;
use App\Http\Controllers\AuditDocumentController;
use App\Http\Controllers\AuditEngagementController;
use App\Http\Controllers\AuditPlanController;
use App\Http\Controllers\AuditProgramController;
use App\Http\Controllers\AuditProgramReviewController;
use App\Http\Controllers\AuditReportController;
use App\Http\Controllers\Backend\DocumentFormatController;
use App\Http\Controllers\Backend\ExportController;
use App\Http\Controllers\Backend\RoleController;
use App\Http\Controllers\Backend\UserController;
use App\Http\Controllers\BatlController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DirectorateController;
use App\Http\Controllers\DocumentEditorController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\ExsumController;
use App\Http\Controllers\FindingBankController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LhpController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PenanggungjawabController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\RiskAssessmentController;
use App\Http\Controllers\RiskDashboardController;
use App\Http\Controllers\RiskImportController;
use App\Http\Controllers\RiskSettingController;
use App\Http\Controllers\SptController;
use App\Http\Controllers\SptReviewController;
use App\Http\Controllers\StructureChangeController;
use App\Http\Controllers\TindakLanjutController;
use App\Http\Controllers\WorkCalendarController;
use App\Http\Controllers\WorkDayController;
use App\Http\Controllers\WorkingPaperController;
use App\Http\Controllers\WorkingPaperReviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/preferences', [ProfileController::class, 'updatePreferences'])->name('profile.preferences');
    Route::post('/profile/email-change-otp', [ProfileController::class, 'sendEmailChangeOtp'])->name('profile.email-change-otp.send');
    Route::post('/profile/email-change-otp/verify', [ProfileController::class, 'verifyEmailChangeOtp'])->name('profile.email-change-otp.verify');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/users/{user}/photo', [ProfileController::class, 'photo'])->name('users.photo');

    // Header: pencarian global & notifikasi
    Route::get('/search', GlobalSearchController::class)->name('search');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Kalender Kerja & Perhitungan Hari Kerja
    Route::get('/calendar', [WorkCalendarController::class, 'index'])->name('calendar.index');
    Route::middleware('role:Super Admin|Admin')->group(function () {
        Route::post('/calendar/generate', [WorkCalendarController::class, 'generate'])->name('calendar.generate');
        Route::post('/calendar/sync-holidays', [WorkCalendarController::class, 'syncHolidays'])->name('calendar.sync-holidays');
        Route::post('/calendar/holidays', [WorkCalendarController::class, 'storeHoliday'])->name('calendar.holidays.store');
        Route::put('/calendar/{workCalendar}', [WorkCalendarController::class, 'update'])->name('calendar.update');
        Route::patch('/calendar/{workCalendar}/reset', [WorkCalendarController::class, 'reset'])->name('calendar.reset');
    });
    Route::get('/workdays', [WorkDayController::class, 'index'])->name('workdays.index');
    Route::post('/workdays/calculate', [WorkDayController::class, 'calculate'])->name('workdays.calculate');
    Route::get('/workdays/end-date', [WorkDayController::class, 'endDate'])->name('workdays.end-date');
    Route::get('/workdays/count', [WorkDayController::class, 'count'])->name('workdays.count');
});

require __DIR__.'/auth.php';
// Portal Audit Khusus (Riksus), mode tersembunyi bertema merah
require __DIR__.'/riksus.php';

// Backend (Super Admin): dashboard sistem, manajemen user, Group Divisi, Direktorat, Perubahan Struktur,
// role & hak akses (Gate manage-system). Administrator hanya memegang front end.
Route::middleware(['auth', 'can:manage-system'])->prefix('backend')->name('backend.')->group(function () {
    Route::get('/', App\Http\Controllers\Backend\DashboardController::class)->name('dashboard');
    Route::resource('users', UserController::class)->except(['show']);
    Route::patch('/users/{user}/restore', [UserController::class, 'restore'])->name('users.restore');
    Route::resource('divisi', DepartmentController::class)->parameters(['divisi' => 'department'])
        ->except(['show'])->names('departments');
    Route::resource('direktorat', DirectorateController::class)->parameters(['direktorat' => 'directorate'])
        ->except(['show'])->names('directorates');
    Route::resource('perubahan-struktur', StructureChangeController::class)
        ->only(['index', 'create', 'store'])->names('structure-changes');
    Route::get('/roles', RoleController::class)->name('roles.index');
    // Perubahan Format Surat: format kertas SPT, Audit Program, KKP, DTS, dan Laporan
    Route::controller(DocumentFormatController::class)->prefix('format-surat')->name('formats.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/menu/{group}', 'group')->name('group');
        Route::post('/{type}/draft', 'store')->name('store');
        Route::get('/{type}/edit', 'edit')->name('edit');
        Route::put('/{type}/draft', 'update')->name('update');
        Route::delete('/{type}/draft', 'destroy')->name('destroy');
        Route::post('/{type}/aktifkan', 'publish')->name('publish');
        Route::post('/{type}/pakai', 'activate')->name('activate');
        Route::get('/{type}/pratinjau', 'preview')->name('preview');
        Route::post('/{type}/import', 'import')->name('import');
        Route::post('/{type}/gambar', 'image')->name('image');
    });
    // Export Excel data backend: users, departments, directorates, structure-changes, roles, calendar, risk-levels, atau all
    Route::get('/export/{dataset}', ExportController::class)->where('dataset', '[a-z-]+')->name('export');
});

Route::middleware('auth')->group(function () {
    // Gambar (logo / kop) pada format hasil menu Perubahan Format Surat
    Route::get('/format-surat/gambar/{name}', [DocumentFormatController::class, 'showImage'])->name('formats.image');

    // Tambah, ubah, dan hapus data hanya oleh Administrator (Gate manage-data, AppServiceProvider).
    // Didaftarkan sebelum rute baca agar URL .../create tidak tertangkap rute .../{id}.
    // Aksi alur kerja (approve & review SPT, tahap engagement, status prosedur/WP/temuan/rekomendasi,
    // tindak lanjut) tetap mengikuti peran masing-masing di bawah.
    $write = ['create', 'store', 'edit', 'update', 'destroy'];
    Route::middleware('can:manage-data')->group(function () use ($write) {
        Route::resource('audit-plans', AuditPlanController::class)->only(['destroy']);
        Route::post('/audit-plans/{id}/generate-spt', [AuditPlanController::class, 'generateSpt'])->name('audit-plans.generate-spt');
        Route::resource('spt', SptController::class)->only(['destroy']);
        Route::resource('audit-engagements', AuditEngagementController::class)->only($write);
        Route::resource('audit-programs', AuditProgramController::class)->only(['destroy']);
        Route::resource('working-papers', WorkingPaperController::class)->only(['destroy']);
        Route::resource('findings', FindingController::class)->only(['destroy']);
        Route::resource('recommendations', RecommendationController::class)->only(['destroy']);
        Route::resource('batls', BatlController::class)->only(['destroy']);
        Route::resource('lhps', LhpController::class)->only(['destroy']);
        Route::resource('exsums', ExsumController::class)->only(['destroy']);
    });

    Route::get('/spt/{spt}/pdf', [SptController::class, 'exportPdf'])->name('spt.pdf');
    Route::post('/spt/{spt}/signed', [SptController::class, 'uploadSigned'])->name('spt.signed.store');
    Route::get('/spt/{spt}/signed', [SptController::class, 'signed'])->name('spt.signed');
    Route::post('/spt/{spt}/approve', [SptController::class, 'approve'])->name('spt.approve');

    // Review draft SPT (komentar ala Google Docs)
    Route::get('/spt/{spt}/comments', [SptReviewController::class, 'index'])->name('spt.comments.index');
    Route::post('/spt/{spt}/comments', [SptReviewController::class, 'store'])->name('spt.comments.store');
    Route::patch('/spt/{spt}/comments/{comment}/resolve', [SptReviewController::class, 'resolve'])->name('spt.comments.resolve');
    Route::delete('/spt/{spt}/comments/{comment}', [SptReviewController::class, 'destroy'])->name('spt.comments.destroy');
    Route::patch('/spt/{spt}/section', [SptReviewController::class, 'updateSection'])->name('spt.section.update');
    Route::resource('audit-engagements', AuditEngagementController::class)->only(['index', 'show']);
    // Risk Assessment: dashboard, import, template, export, audit trail, master level (hak akses di config/risk.php)
    Route::prefix('risk-assessments')->name('risk-assessments.')->group(function () {
        Route::get('/dashboard', [RiskDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/division/{division}', [RiskDashboardController::class, 'division'])->name('dashboard.division');
        Route::get('/template', [RiskImportController::class, 'template'])->name('template');
        Route::get('/import', [RiskImportController::class, 'create'])->name('import.create');
        Route::post('/import', [RiskImportController::class, 'store'])->name('import.store');
        Route::get('/import/{log}', [RiskImportController::class, 'show'])->name('import.show');
        Route::post('/import/{log}/confirm', [RiskImportController::class, 'confirm'])->name('import.confirm');
        Route::delete('/import/{log}', [RiskImportController::class, 'destroy'])->name('import.destroy');
        Route::get('/export', [RiskAssessmentController::class, 'export'])->name('export');
        Route::get('/audit-trail', [RiskSettingController::class, 'auditTrail'])->name('audit-trail');
        Route::get('/levels', [RiskSettingController::class, 'levels'])->name('levels');
        Route::put('/levels', [RiskSettingController::class, 'updateLevels'])->name('levels.update');
    });
    Route::resource('risk-assessments', RiskAssessmentController::class);
    // Draft SPT dari Annual Audit ("Add Draft Annual Audit") dapat dibuat semua role; SPT tanpa Annual Audit,
    // ubah, dan hapus tetap Administrator (cek di SptController)
    // Ubah SPT: Administrator, atau Penyelia selama SPT masih REVIEW (cek di SptController)
    Route::resource('spt', SptController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    // KKP dibuat & diisi oleh Ketua Tim, Penyelia, Anggota Tim (cek di WorkingPaperController); hapus tetap Administrator
    Route::resource('working-papers', WorkingPaperController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    // Persetujuan per Judul KKP (temuan): penyusun mengajukan, Ketua Tim menyetujui / mengembalikan
    Route::patch('/working-papers/{workingPaper}/sections/{section}/review', [WorkingPaperController::class, 'reviewSection'])->name('working-papers.sections.review');
    // Tinjauan KKP oleh Ketua Tim (komentar ala Google Docs, sama seperti review draft SPT)
    Route::get('/working-papers/{workingPaper}/comments', [WorkingPaperReviewController::class, 'index'])->name('working-papers.comments.index');
    Route::post('/working-papers/{workingPaper}/comments', [WorkingPaperReviewController::class, 'store'])->name('working-papers.comments.store');
    Route::patch('/working-papers/{workingPaper}/comments/{comment}/resolve', [WorkingPaperReviewController::class, 'resolve'])->name('working-papers.comments.resolve');
    Route::delete('/working-papers/{workingPaper}/comments/{comment}', [WorkingPaperReviewController::class, 'destroy'])->name('working-papers.comments.destroy');
    Route::get('/working-papers/{workingPaper}/print', [WorkingPaperController::class, 'print'])->name('working-papers.print');
    // Edit isi HASIL ANALISIS langsung di review KKP (Ketua Tim; Judul KKP belum disetujui — dicek di controller)
    Route::patch('/working-papers/{workingPaper}/inline', [WorkingPaperController::class, 'inlineUpdate'])->name('working-papers.inline');
    // Lampiran KKP: pratinjau di popup (inline) atau unduh (?download=1)
    Route::get('/working-papers/{workingPaper}/attachments/{attachment}', [WorkingPaperController::class, 'attachment'])->name('working-papers.attachments.show');
    // Audit Program dibuat oleh Ketua Tim SPT engagement, diubah oleh Ketua Tim / Administrator (cek di AuditProgramController); hapus tetap Administrator
    Route::resource('audit-programs', AuditProgramController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    // Pratinjau kertas DA-004AP di samping form tambah / ubah Audit Program (tanpa menyimpan)
    Route::post('/audit-programs/preview', [AuditProgramController::class, 'preview'])->name('audit-programs.preview');
    Route::post('/audit-programs/{auditProgram}/documents', [AuditProgramController::class, 'uploadDocuments'])->name('audit-programs.documents');
    Route::post('/audit-programs/{auditProgram}/signed', [AuditProgramController::class, 'uploadSigned'])->name('audit-programs.signed.store');
    Route::get('/audit-programs/{auditProgram}/signed', [AuditProgramController::class, 'signed'])->name('audit-programs.signed');
    Route::get('/audit-programs/{auditProgram}/print', [AuditProgramController::class, 'print'])->name('audit-programs.print');
    Route::get('/audit-programs/{auditProgram}/comments', [AuditProgramReviewController::class, 'index'])->name('audit-programs.comments.index');
    Route::post('/audit-programs/{auditProgram}/comments', [AuditProgramReviewController::class, 'store'])->name('audit-programs.comments.store');
    Route::patch('/audit-programs/{auditProgram}/comments/{comment}/resolve', [AuditProgramReviewController::class, 'resolve'])->name('audit-programs.comments.resolve');
    Route::delete('/audit-programs/{auditProgram}/comments/{comment}', [AuditProgramReviewController::class, 'destroy'])->name('audit-programs.comments.destroy');
    Route::patch('/audit-programs/{auditProgram}/status', [AuditProgramController::class, 'updateStatus'])->name('audit-programs.status');
    // DTS terbentuk otomatis dari KKP (tidak ada pencatatan manual); diubah Ketua Tim & Anggota Tim
    // (cek di FindingController); hapus tetap Administrator
    // Bank Temuan (tab pada menu DTS); didaftarkan sebelum findings/{finding}
    Route::get('/findings/bank', FindingBankController::class)->name('findings.bank');
    Route::resource('findings', FindingController::class)->only(['index', 'show', 'edit', 'update']);
    Route::patch('/findings/{finding}/workflow', [FindingController::class, 'workflow'])->name('findings.workflow');
    Route::get('/findings/{finding}/print', [FindingController::class, 'print'])->name('findings.print');
    // Gambar / chart yang ditempel di editor form DTS
    Route::post('/findings/{finding}/images', [FindingController::class, 'uploadImage'])->name('findings.images.store');
    // Audit Bank: repositori dokumen audit per SPT. Lihat & unduh: semua user login; upload/ganti/arsip dokumen:
    // Administrator + tim SPT (dicek di controller); deskripsi/arsip SPT & kategori: Administrator
    Route::prefix('audit-bank')->name('audit-bank.')->group(function () {
        Route::get('/', [AuditBankController::class, 'index'])->name('index');
        Route::middleware('can:manage-data')->group(function () {
            Route::get('/categories', [AuditBankCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [AuditBankCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [AuditBankCategoryController::class, 'update'])->name('categories.update');
        });
        Route::get('/spt/{spt}', [AuditBankController::class, 'show'])->name('show');
        Route::patch('/spt/{spt}', [AuditBankController::class, 'update'])->name('update');
        Route::patch('/spt/{spt}/archive', [AuditBankController::class, 'archive'])->name('archive');
        Route::patch('/spt/{spt}/restore', [AuditBankController::class, 'restore'])->name('restore');
        Route::post('/spt/{spt}/documents', [AuditBankDocumentController::class, 'store'])->name('documents.store');
        Route::patch('/documents/{bankDocument}', [AuditBankDocumentController::class, 'update'])->name('documents.update');
        Route::post('/documents/{bankDocument}/versions', [AuditBankDocumentController::class, 'storeVersion'])->name('documents.versions.store');
        Route::patch('/documents/{bankDocument}/versions/{version}/activate', [AuditBankDocumentController::class, 'activateVersion'])->name('documents.versions.activate');
        Route::patch('/documents/{bankDocument}/move', [AuditBankDocumentController::class, 'move'])->name('documents.move');
        Route::patch('/documents/{bankDocument}/archive', [AuditBankDocumentController::class, 'archive'])->name('documents.archive');
        Route::patch('/documents/{bankDocument}/restore', [AuditBankDocumentController::class, 'restore'])->name('documents.restore');
        Route::get('/files/{version}', [AuditBankDocumentController::class, 'file'])->name('files.show');
    });
    // MTL (rekomendasi) disusun Penyelia SPT bersama Draft LHP (dicek di controller)
    // Detail seluruh rekomendasi satu audit (REC-YYYY-NNN → REC-YYYY-NNN-01, -02, ...)
    Route::get('/recommendations/audit/{code}', [RecommendationController::class, 'audit'])->where('code', 'REC-[0-9]{4}-[0-9]{3}')->name('recommendations.audit');
    Route::resource('recommendations', RecommendationController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/recommendations/{recommendation}/status', [RecommendationController::class, 'updateStatus'])->name('recommendations.status');
    // Menu Documents: ruang file (semua user membuat & mengunggah; ubah: pengunggah / Administrator — dicek di controller)
    Route::post('/documents/new', [DocumentFileController::class, 'create'])->name('documents.new');
    Route::post('/documents/upload', [DocumentFileController::class, 'upload'])->name('documents.upload');
    Route::post('/documents/move', [DocumentFileController::class, 'move'])->name('documents.move');
    Route::post('/documents/trash', [DocumentFileController::class, 'trash'])->name('documents.trash');
    Route::post('/documents/restore', [DocumentFileController::class, 'restore'])->name('documents.restore');
    Route::post('/documents/purge', [DocumentFileController::class, 'purge'])->name('documents.purge');
    Route::post('/documents/star', [DocumentFileController::class, 'star'])->name('documents.star');
    Route::post('/documents/opened', [DocumentFileController::class, 'opened'])->name('documents.opened');
    Route::post('/documents/folders', [DocumentFileController::class, 'storeFolder'])->name('documents.folders.store');
    Route::patch('/documents/folders/{folder}', [DocumentFileController::class, 'updateFolder'])->name('documents.folders.update');
    Route::delete('/documents/folders/{folder}', [DocumentFileController::class, 'destroyFolder'])->name('documents.folders.destroy');
    Route::get('/documents/compare', [DocumentEditorController::class, 'compare'])->name('documents.compare');
    Route::resource('documents', AuditDocumentController::class)->parameters(['documents' => 'document']);
    Route::get('/documents/{document}/open', [DocumentEditorController::class, 'open'])->name('documents.open');
    Route::get('/documents/{document}/content', [DocumentEditorController::class, 'content'])->name('documents.content');
    Route::post('/documents/{document}/content', [DocumentEditorController::class, 'save'])->name('documents.content.store');
    Route::post('/documents/{document}/lock', [DocumentEditorController::class, 'lock'])->name('documents.lock');
    Route::post('/documents/{document}/unlock', [DocumentEditorController::class, 'unlock'])->name('documents.unlock');
    Route::patch('/documents/{document}/rename', [DocumentFileController::class, 'rename'])->name('documents.rename');
    Route::get('/documents/{document}/revisions', [DocumentEditorController::class, 'revisions'])->name('documents.revisions');
    Route::get('/documents/{document}/revisions/{revision}/download', [DocumentEditorController::class, 'downloadRevision'])->name('documents.revisions.download');
    Route::post('/documents/{document}/revisions/{revision}/restore', [DocumentEditorController::class, 'restoreRevision'])->name('documents.revisions.restore');
    Route::get('/documents/{document}/download', [AuditDocumentController::class, 'download'])->name('documents.download');
    Route::get('/documents/{document}/preview', [AuditDocumentController::class, 'preview'])->name('documents.preview');
    Route::get('/reports', [AuditReportController::class, 'index'])->name('reports.index');
    // Flowchart alur audit & tampilan grafik: halaman di menu Reports (tanpa menu baru)
    Route::get('/reports/flowchart', [AuditReportController::class, 'flowchart'])->name('reports.flowchart');
    Route::get('/reports/{report}/visual', [AuditReportController::class, 'visual'])->name('reports.visual');
    Route::get('/reports/{report}', [AuditReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/pdf', [AuditReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/reports/{report}/excel', [AuditReportController::class, 'excel'])->name('reports.excel');
    // Draft LHP disusun Penyelia SPT, disetujui Penanggungjawab SPT (dicek di controller)
    Route::resource('lhps', LhpController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    // Draft BATL disusun Penyelia SPT, disetujui Penanggungjawab SPT (dicek di controller)
    Route::resource('batls', BatlController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/batls/{batl}/workflow', [BatlController::class, 'workflow'])->name('batls.workflow');
    Route::get('/batls/{batl}/print', [BatlController::class, 'print'])->name('batls.print');
    Route::post('/lhp-images', [LhpController::class, 'uploadImage'])->name('lhps.images.store');
    Route::get('/lhp-images/{file}', [LhpController::class, 'image'])->where('file', '[A-Za-z0-9._-]+')->name('lhps.images.show');
    Route::get('/lhps/{lhp}/print', [LhpController::class, 'print'])->name('lhps.print');
    Route::get('/lhps/{lhp}/surat-kuasa', [LhpController::class, 'suratKuasa'])->name('lhps.surat-kuasa');
    // Laporan bertanda tangan basah (Penyelia / Administrator setelah disetujui) → isi MTL masuk menu Recommendations
    Route::post('/lhps/{lhp}/signed', [LhpController::class, 'uploadSigned'])->name('lhps.signed.store');
    Route::get('/lhps/{lhp}/signed', [LhpController::class, 'signed'])->name('lhps.signed');
    Route::patch('/lhps/{lhp}/workflow', [LhpController::class, 'workflow'])->name('lhps.workflow');
    // Edit isi Laporan langsung di mode review (Penyelia SPT, Draft; dicek di controller)
    Route::patch('/lhps/{lhp}/inline', [LhpController::class, 'inlineUpdate'])->name('lhps.inline');
    // Executive Summary (EXSUM): Laporan PKPT yang sudah disetujui, disusun & difinalkan Penanggungjawab SPT (dicek di controller)
    Route::resource('exsums', ExsumController::class)->only(['create', 'store', 'show', 'edit', 'update']);
    Route::get('/exsums/{exsum}/print', [ExsumController::class, 'print'])->name('exsums.print');
    Route::patch('/exsums/{exsum}/finalize', [ExsumController::class, 'finalize'])->name('exsums.finalize');
    Route::post('/exsums/{exsum}/signed', [ExsumController::class, 'uploadSigned'])->name('exsums.signed.store');
    Route::get('/exsums/{exsum}/signed', [ExsumController::class, 'signed'])->name('exsums.signed');
    Route::get('/tindak-lanjut', [TindakLanjutController::class, 'index'])->name('tindak-lanjut.index');
    Route::patch('/tindak-lanjut/{finding}', [TindakLanjutController::class, 'updateStatus'])->name('tindak-lanjut.update');

    // Daftar Group Divisi & Direktorat (baca); tambah, ubah, hapus, perubahan struktur di backend oleh Super Admin
    Route::resource('departments', DepartmentController::class)->only(['index']);
    Route::resource('directorates', DirectorateController::class)->only(['index']);
    // Annual Audit dibuat oleh Administrator & daftar Penanggungjawab; diubah (menetapkan Penyelia) oleh Administrator
    // & Penanggungjawab Annual Audit itu (Gate manage-annual-audit); hapus tetap Administrator
    // Progress Audit (timeline) — sebelum rute {audit_plan} agar 'charter' tidak terbaca sebagai ID
    Route::get('/audit-plans/charter', [AuditPlanController::class, 'charter'])->name('audit-plans.charter');
    Route::resource('audit-plans', AuditPlanController::class)->only(['create', 'store'])->middleware('can:manage-annual-audit');
    Route::resource('audit-plans', AuditPlanController::class)->only(['edit', 'update'])->middleware('can:manage-annual-audit,audit_plan');
    // Daftar Penanggungjawab: diatur Administrator di front end (Super Admin juga lewat Manajemen User)
    Route::get('/penanggungjawab', [PenanggungjawabController::class, 'index'])->middleware('can:manage-data')->name('penanggungjawab.index');
    Route::patch('/penanggungjawab/{user}', [PenanggungjawabController::class, 'update'])->middleware('can:manage-data')->name('penanggungjawab.update');
    Route::resource('audit-plans', AuditPlanController::class)->only(['index', 'show']);
    Route::patch('/audit-plans/{audit_plan}/assessment', [AuditPlanController::class, 'updateAssessment'])->name('audit-plans.assessment');
});
