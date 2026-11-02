<?php

namespace Database\Seeders;

use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;

class AuditPlanSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::first();

        // Unit kerja PT Citilink Indonesia (config/organization.php)
        $unit = fn (string $code) => Department::where('code', $code)->firstOrFail();
        $depts = [
            'Finance' => $unit('JKTWAQG'),       // Accounting Group
            'IT' => $unit('JKTIXQG'),            // Information Technology Group
            'FlightOps' => $unit('JKTOFQG'),     // Flight Operation Group
            'Procurement' => $unit('JKTIBQG'),   // Business Support Group
            'HR' => $unit('JKTIDQG'),            // Human Capital Management Group
            'Engineering' => $unit('JKTMEQG'),   // Aircraft Engineering Group
            'Commercial' => $unit('JKTNDQG'),    // Sales & Distribution Group
            'Safety' => $unit('JKTDVQG'),        // Corp Safety, Sec & Quality Group
            'GroundOps' => $unit('JKTOGQG'),     // Ground Operation Group
            'Inflight' => $unit('JKTNCQG'),      // Customer Care Group
        ];

        $plans = [
            [
                'nomor_pkpt' => 'AA-2026-001',
                'title' => 'Finance Department Audit Q1 2026',
                'type' => 'Financial',
                'division_id' => $depts['Finance']->id,
                'risk_level' => 'HIGH',
                'start_date' => '2026-01-15',
                'end_date' => '2026-02-15',
                'overall_progress' => 100,
                'status' => 'Completed',
                'fiscal_year' => 2026,
                'scope_description' => 'Audit atas transaksi keuangan, pengeluaran kas, dan rekonsiliasi bank triwulan I.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-002',
                'title' => 'IT Security & Cybersecurity Audit',
                'type' => 'IT Audit',
                'division_id' => $depts['IT']->id,
                'risk_level' => 'CRITICAL',
                'start_date' => '2026-02-01',
                'end_date' => '2026-03-15',
                'overall_progress' => 75,
                'status' => 'In Progress',
                'fiscal_year' => 2026,
                'scope_description' => 'Evaluasi arsitektur keamanan IT, akses pengguna, dan kepatuhan perlindungan data.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-003',
                'title' => 'Flight Operations Safety Compliance',
                'type' => 'Compliance',
                'division_id' => $depts['FlightOps']->id,
                'risk_level' => 'CRITICAL',
                'start_date' => '2026-03-01',
                'end_date' => '2026-04-15',
                'overall_progress' => 60,
                'status' => 'In Progress',
                'fiscal_year' => 2026,
                'scope_description' => 'Pengujian kepatuhan manual operasional penerbangan dan sertifikasi kru pesawat.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-004',
                'title' => 'Procurement Process Review',
                'type' => 'Operational',
                'division_id' => $depts['Procurement']->id,
                'risk_level' => 'HIGH',
                'start_date' => '2026-04-01',
                'end_date' => '2026-05-15',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Review pengadaan barang/jasa penerbangan dan kontrak mitra vendor.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-005',
                'title' => 'HR Payroll & Compensation Audit',
                'type' => 'Financial',
                'division_id' => $depts['HR']->id,
                'risk_level' => 'MEDIUM',
                'start_date' => '2026-04-15',
                'end_date' => '2026-05-30',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Audit sistem penggajian, tunjangan penerbangan, dan administrasi SDM.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-006',
                'title' => 'Engineering Maintenance Controls',
                'type' => 'Operational',
                'division_id' => $depts['Engineering']->id,
                'risk_level' => 'HIGH',
                'start_date' => '2026-05-01',
                'end_date' => '2026-06-15',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Pengawasan prosedur perawatan pesawat dan logistik suku cadang aircraft.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-007',
                'title' => 'Commercial Revenue Integrity Audit',
                'type' => 'Financial',
                'division_id' => $depts['Commercial']->id,
                'risk_level' => 'HIGH',
                'start_date' => '2026-06-01',
                'end_date' => '2026-07-15',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Pemeriksaan integritas pendapatan tiket penerbangan dan sistem reservasi.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-008',
                'title' => 'Safety Management System Review',
                'type' => 'Compliance',
                'division_id' => $depts['Safety']->id,
                'risk_level' => 'CRITICAL',
                'start_date' => '2026-07-01',
                'end_date' => '2026-08-15',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Evaluasi penerapan SMS (Safety Management System) dan mitigasi risiko penerbangan.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-009',
                'title' => 'Ground Handling Operations & Apron Security',
                'type' => 'Operational',
                'division_id' => $depts['GroundOps']->id,
                'risk_level' => 'MEDIUM',
                'start_date' => '2026-08-01',
                'end_date' => '2026-09-15',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Pengujian standar operasional ground handling di bandara utama.',
            ],
            [
                'nomor_pkpt' => 'AA-2026-010',
                'title' => 'Catering & Inflight Services Quality Audit',
                'type' => 'Operational',
                'division_id' => $depts['Inflight']->id,
                'risk_level' => 'LOW',
                'start_date' => '2026-09-01',
                'end_date' => '2026-10-15',
                'overall_progress' => 0,
                'status' => 'Planned',
                'fiscal_year' => 2026,
                'scope_description' => 'Pemeriksaan kualitas catering penerbangan dan standar pelayanan kabin.',
            ],
        ];

        foreach ($plans as $plan) {
            AuditPlan::updateOrCreate(
                ['nomor_pkpt' => $plan['nomor_pkpt']],
                array_merge($plan, [
                    'auditor_id' => $user->id ?? 1,
                    'penanggungjawab_id' => User::penanggungjawabAccounts()->value('id'),
                    'created_by' => $user->id ?? 1,
                ])
            );
        }
    }
}
