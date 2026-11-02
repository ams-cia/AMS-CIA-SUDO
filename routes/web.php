<?php

use App\Http\Controllers\AuditBankController;
use App\Http\Controllers\AuditDocumentController;
use App\Http\Controllers\AuditEngagementController;
use App\Http\Controllers\AuditPlanController;
use App\Http\Controllers\AuditProgramController;
use App\Http\Controllers\AuditProgramReviewController;
use App\Http\Controllers\AuditReportController;
use App\Http\Controllers\Backend\RoleController;
use App\Http\Controllers\Backend\UserController;
use App\Http\Controllers\BatlController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DirectorateController;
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
});

Route::middleware('auth')->group(function () {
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
        Route::resource('documents', AuditDocumentController::class)->parameters(['documents' => 'document'])->only($write);
        Route::resource('lhps', LhpController::class)->only(['destroy']);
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
    Route::patch('/audit-engagements/{auditEngagement}/stage', [AuditEngagementController::class, 'updateStage'])->name('audit-engagements.stage');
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
    Route::patch('/working-papers/{workingPaper}/status', [WorkingPaperController::class, 'updateStatus'])->name('working-papers.status');
    // Reviu KKP oleh Ketua Tim (komentar ala Google Docs, sama seperti review draft SPT)
    Route::get('/working-papers/{workingPaper}/comments', [WorkingPaperReviewController::class, 'index'])->name('working-papers.comments.index');
    Route::post('/working-papers/{workingPaper}/comments', [WorkingPaperReviewController::class, 'store'])->name('working-papers.comments.store');
    Route::patch('/working-papers/{workingPaper}/comments/{comment}/resolve', [WorkingPaperReviewController::class, 'resolve'])->name('working-papers.comments.resolve');
    Route::delete('/working-papers/{workingPaper}/comments/{comment}', [WorkingPaperReviewController::class, 'destroy'])->name('working-papers.comments.destroy');
    Route::get('/working-papers/{workingPaper}/print', [WorkingPaperController::class, 'print'])->name('working-papers.print');
    // Ringkasan otomatis satu bagian KKP (tombol di form)
    Route::post('/working-papers/{workingPaper}/sections/{section}/summary', [WorkingPaperController::class, 'summarize'])->name('working-papers.sections.summary');
    // Lampiran KKP: pratinjau di popup (inline) atau unduh (?download=1)
    Route::get('/working-papers/{workingPaper}/attachments/{attachment}', [WorkingPaperController::class, 'attachment'])->name('working-papers.attachments.show');
    // Audit Program dibuat oleh Ketua Tim SPT engagement, diubah oleh Ketua Tim / Administrator (cek di AuditProgramController); hapus tetap Administrator
    Route::resource('audit-programs', AuditProgramController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/audit-programs/{auditProgram}/documents', [AuditProgramController::class, 'uploadDocuments'])->name('audit-programs.documents');
    Route::post('/audit-programs/{auditProgram}/signed', [AuditProgramController::class, 'uploadSigned'])->name('audit-programs.signed.store');
    Route::get('/audit-programs/{auditProgram}/signed', [AuditProgramController::class, 'signed'])->name('audit-programs.signed');
    Route::get('/audit-programs/{auditProgram}/print', [AuditProgramController::class, 'print'])->name('audit-programs.print');
    Route::get('/audit-programs/{auditProgram}/comments', [AuditProgramReviewController::class, 'index'])->name('audit-programs.comments.index');
    Route::post('/audit-programs/{auditProgram}/comments', [AuditProgramReviewController::class, 'store'])->name('audit-programs.comments.store');
    Route::patch('/audit-programs/{auditProgram}/comments/{comment}/resolve', [AuditProgramReviewController::class, 'resolve'])->name('audit-programs.comments.resolve');
    Route::delete('/audit-programs/{auditProgram}/comments/{comment}', [AuditProgramReviewController::class, 'destroy'])->name('audit-programs.comments.destroy');
    Route::patch('/audit-programs/{auditProgram}/status', [AuditProgramController::class, 'updateStatus'])->name('audit-programs.status');
    // DTS diubah oleh Ketua Tim & Anggota Tim (cek di FindingController); catat & hapus tetap Administrator
    // Draft DTS disusun Anggota Tim / Ketua Tim SPT (dicek di controller)
    Route::resource('findings', FindingController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/findings/{finding}/workflow', [FindingController::class, 'workflow'])->name('findings.workflow');
    Route::get('/findings/{finding}/print', [FindingController::class, 'print'])->name('findings.print');
    Route::get('/audit-bank', [AuditBankController::class, 'index'])->name('audit-bank.index');
    // MTL (rekomendasi) disusun Penyelia SPT bersama Draft LHP (dicek di controller)
    Route::resource('recommendations', RecommendationController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/recommendations/{recommendation}/status', [RecommendationController::class, 'updateStatus'])->name('recommendations.status');
    Route::resource('documents', AuditDocumentController::class)->parameters(['documents' => 'document'])->only(['index', 'show']);
    Route::get('/documents/{document}/download', [AuditDocumentController::class, 'download'])->name('documents.download');
    Route::get('/documents/{document}/preview', [AuditDocumentController::class, 'preview'])->name('documents.preview');
    Route::get('/reports', [AuditReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [AuditReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/pdf', [AuditReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/reports/{report}/excel', [AuditReportController::class, 'excel'])->name('reports.excel');
    // Draft LHP disusun Penyelia SPT, disetujui Penanggungjawab SPT (dicek di controller)
    Route::resource('lhps', LhpController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    // Draft BATL disusun Penyelia SPT, disetujui Penanggungjawab SPT (dicek di controller)
    Route::resource('batls', BatlController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/batls/{batl}/workflow', [BatlController::class, 'workflow'])->name('batls.workflow');
    Route::post('/lhp-images', [LhpController::class, 'uploadImage'])->name('lhps.images.store');
    Route::get('/lhp-images/{file}', [LhpController::class, 'image'])->where('file', '[A-Za-z0-9._-]+')->name('lhps.images.show');
    Route::get('/lhps/{lhp}/print', [LhpController::class, 'print'])->name('lhps.print');
    Route::get('/lhps/{lhp}/surat-kuasa', [LhpController::class, 'suratKuasa'])->name('lhps.surat-kuasa');
    Route::patch('/lhps/{lhp}/workflow', [LhpController::class, 'workflow'])->name('lhps.workflow');
    Route::get('/tindak-lanjut', [TindakLanjutController::class, 'index'])->name('tindak-lanjut.index');
    Route::patch('/tindak-lanjut/{finding}', [TindakLanjutController::class, 'updateStatus'])->name('tindak-lanjut.update');

    // Daftar Group Divisi & Direktorat (baca); tambah, ubah, hapus, perubahan struktur di backend oleh Super Admin
    Route::resource('departments', DepartmentController::class)->only(['index']);
    Route::resource('directorates', DirectorateController::class)->only(['index']);
    // Annual Audit dibuat oleh Administrator & daftar Penanggungjawab; diubah (menetapkan Penyelia) oleh Administrator
    // & Penanggungjawab Annual Audit itu (Gate manage-annual-audit); hapus tetap Administrator
    Route::resource('audit-plans', AuditPlanController::class)->only(['create', 'store'])->middleware('can:manage-annual-audit');
    Route::resource('audit-plans', AuditPlanController::class)->only(['edit', 'update'])->middleware('can:manage-annual-audit,audit_plan');
    // Daftar Penanggungjawab: diatur Administrator di front end (Super Admin juga lewat Manajemen User)
    Route::get('/penanggungjawab', [PenanggungjawabController::class, 'index'])->middleware('can:manage-data')->name('penanggungjawab.index');
    Route::patch('/penanggungjawab/{user}', [PenanggungjawabController::class, 'update'])->middleware('can:manage-data')->name('penanggungjawab.update');
    Route::resource('audit-plans', AuditPlanController::class)->only(['index', 'show']);
    Route::patch('/audit-plans/{audit_plan}/assessment', [AuditPlanController::class, 'updateAssessment'])->name('audit-plans.assessment');
});
