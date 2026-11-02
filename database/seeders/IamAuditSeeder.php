<?php

namespace Database\Seeders;

use App\Models\AuditProgram;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Database\Seeder;

class IamAuditSeeder extends Seeder
{
    public function run(): void
    {
        try {
            $user = User::first();
            $dept = Department::first();

            if (! $user || ! $dept) {
                return;
            }

            $spt = Spt::firstOrCreate(
                ['nomor_surat' => 'SPT/IA/09/2026/001'],
                [
                    'perihal' => 'Audit Kepatuhan Operasional & Safety Flight',
                    'tanggal_surat' => now(),
                    'tanggal_mulai' => now(),
                    'tanggal_selesai' => now()->addDays(14),
                    'lokasi' => 'Terminal 3 & Hanggar Maintenance CGK',
                    'department_id' => $dept->id,
                    'penanggungjawab_id' => $user->id,
                    'penyelia_id' => $user->id,
                    'ketua_tim_id' => $user->id,
                    'menimbang' => "a. Bahwa untuk memastikan efektivitas sistem pengendalian internal.\nb. Bahwa untuk melaksanakan PKPT Tahun 2026.",
                    'mengingat' => "1. Internal Audit Manual (IAM) PT Citilink Indonesia Edisi 2023.\n2. Piagam Internal Audit.",
                    'memutuskan' => "1. Melakukan pengujian kepatuhan operasional.\n2. Menyusun KKP dan Daftar Temuan Sementara (DTS).",
                    'status' => 'APPROVED',
                    'created_by' => $user->id,
                ]
            );

            $pka = AuditProgram::firstOrCreate(
                ['judul_program' => 'Program Kerja Pengujian SOP Ground Handling & Ramp'],
                [
                    'spt_id' => $spt->id,
                    'tujuan_audit' => 'Memastikan kepatuhan SOP penanganan penumpang & kargo.',
                    'ruang_lingkup' => 'Prosedur penerimaan kargo dan penanganan apron.',
                    'alokasi_hari' => 5,
                    'auditor_id' => $user->id,
                    'status' => 'IN_PROGRESS',
                ]
            );

            if ($pka->procedures()->count() === 0) {
                $pka->procedures()->createMany([
                    [
                        'langkah_kerja' => 'Lakukan pengujian sampel dokumen manifest kargo penerbangan.',
                        'ref_sop' => 'SOP/OPS/2023/012',
                        'pelaksana_id' => $user->id,
                        'status' => 'PROSES',
                    ],
                    [
                        'langkah_kerja' => 'Lakukan wawancara dengan supervisor Ramp Handling.',
                        'ref_sop' => 'SOP/RAMP/2023/005',
                        'pelaksana_id' => $user->id,
                        'status' => 'BELUM',
                    ],
                ]);
            }

            Finding::firstOrCreate(
                ['nomor_dts' => 'DTS/2026/001'],
                [
                    'spt_id' => $spt->id,
                    'department_id' => $dept->id,
                    'title' => 'Keterlambatan Rekonsiliasi Dokumen Manifest Flight Ops',
                    'description' => 'Ringkasan temuan pengujian kargo penerbangan.',
                    'kondisi' => 'Terdapat 15 dokumen manifest yang belum direkonsiliasi hingga tanggal pengujian.',
                    'kriteria' => 'SOP/OPS/2023/012 Pasal 4 Ayat 2 (Wajib rekonsiliasi maksimal 1x24 jam).',
                    'sebab' => 'Kurangnya pengawasan berlapis supervisor area.',
                    'akibat' => 'Potensi keterlambatan klaim tagihan mitra penerbangan.',
                    'rekomendasi' => 'Memperketat monitoring harian serah terima dokumen kargo.',
                    'tanggapan_auditee' => 'Manajemen menyetujui temuan dan berkomitmen memperbaiki per 1 Oktober 2026.',
                    'severity' => 'HIGH',
                    'status' => 'DTS_ISSUED',
                    'target_selesai' => now()->addDays(30),
                    'created_by' => $user->id,
                ]
            );

            Lhp::firstOrCreate(
                ['nomor_lhp' => 'LHP/IA/2026/001'],
                [
                    'spt_id' => $spt->id,
                    'judul_lhp' => 'Laporan Hasil Pemeriksaan Operational & Safety Flight 2026',
                    'tanggal_lhp' => now(),
                    'ringkasan_eksekutif' => 'Secara umum pengendalian internal operasional berada pada tingkat memadai.',
                    'kesimpulan' => 'Diperlukan akselerasi pelaksanaan tindak lanjut atas rekomendasi audit.',
                    'status' => 'FINAL',
                    'created_by' => $user->id,
                ]
            );
        } catch (\Throwable $e) {
            echo 'ERROR: '.$e->getMessage();
        }
    }
}
