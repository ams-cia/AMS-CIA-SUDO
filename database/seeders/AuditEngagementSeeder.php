<?php

namespace Database\Seeders;

use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkCalendar;
use App\Services\WorkDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Contoh Annual Audit + Audit Engagement (3 penugasan dengan tahap berbeda seperti desain referensi).
 * Untuk demo di database kosong saja: php artisan db:seed --class=AuditEngagementSeeder
 * Tidak dijalankan bila sudah ada Annual Audit atau Audit Engagement.
 */
class AuditEngagementSeeder extends Seeder
{
    public function run(): void
    {
        if (AuditEngagement::exists() || AuditPlan::exists()) {
            return;
        }

        WorkCalendar::generateYear(2026);
        $calculator = app(WorkDayCalculator::class);
        $admin = User::where('email', 'admin@ams.com')->value('id');
        $stages = AuditEngagement::stageOptions();

        // [nomor PKPT, judul, kode departemen, email lead, mulai, tahap saat ini, ruang lingkup, penilaian tahapan]
        $samples = [
            ['AA-2026-001', 'Ground Handling Service Level Audit Q1 2026', 'JKTOGQG', 'wulan.falentina@citilink.co.id', '2026-01-16', 'Closed',
                'Pemeriksaan pemenuhan SLA ground handling pihak ketiga, penerapan penalti kontrak, dan penanganan keluhan penumpang periode Q4 2025.',
                ['spt' => 100, 'audit_program' => 100, 'kkp' => 100, 'dts' => 100, 'lhp' => 100, 'executive_summary' => 100, 'batl' => 100]],
            ['AA-2026-002', 'Maintenance Records & Spare Parts Audit', 'JKTMMQG', 'ayu.suparto@citilink.co.id', '2026-02-03', 'DTS',
                'Pengujian kelengkapan dokumen perawatan pesawat (task card, CRS) dan akurasi stok suku cadang di gudang Maintenance.',
                ['spt' => 100, 'audit_program' => 100, 'kkp' => 100, 'dts' => 40]],
            ['AA-2026-003', 'Flight Operations Safety Compliance', 'JKTOFQG', 'sofyan.irawan@citilink.co.id', '2026-03-02', 'KKP',
                'Pemeriksaan kepatuhan manual operasi penerbangan, flight duty time awak pesawat, dan pelaporan keselamatan kepada regulator.',
                ['spt' => 100, 'audit_program' => 100, 'kkp' => 50]],
        ];

        foreach ($samples as [$nomor, $title, $deptCode, $leadEmail, $start, $stage, $scope, $scores]) {
            $department = Department::where('code', $deptCode)->first();
            $leadId = User::where('email', $leadEmail)->value('id');
            $end = $calculator->endDate($start, AuditPlan::DURATION_WORK_DAYS)->toDateString();

            $plan = AuditPlan::firstOrCreate(['nomor_pkpt' => $nomor], [
                'title' => $title,
                'type' => 'PKPT',
                'division_id' => $department?->id,
                'risk_level' => 'HIGH',
                'auditor_id' => $leadId,
                // Penanggungjawab Annual Audit: akun pertama di daftar Penanggungjawab
                'penanggungjawab_id' => User::penanggungjawabAccounts()->value('id'),
                'start_date' => $start,
                'end_date' => $end,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => $scope,
                'created_by' => $admin,
            ]);

            // Riwayat tahap: setiap tahap dicapai ±1 minggu setelah tahap sebelumnya
            $reached = array_slice($stages, 0, array_search($stage, $stages, true) + 1);
            $history = array_map(fn ($name, $i) => [
                'stage' => $name,
                'at' => CarbonImmutable::parse($start)->addWeeks($i)->setTime(9, 0)->toDateTimeString(),
                'by' => 'Administrator',
            ], $reached, array_keys($reached));

            $engagement = new AuditEngagement([
                'audit_plan_id' => $plan->id,
                'title' => $title,
                'department_id' => $department?->id,
                'lead_auditor_id' => $leadId,
                'start_date' => $start,
                'end_date' => $end,
                'current_stage' => $stage,
                'objective' => $scope,
                'created_by' => $admin,
            ]);
            $engagement->engagement_code = AuditEngagement::nextCode(2026);
            $engagement->stage_history = $history;
            $engagement->saveQuietly();

            // Progress Keseluruhan contoh: bobot × penilaian tahapan (status ikut disesuaikan)
            $plan->applyAssessment($scores);
        }
    }
}
