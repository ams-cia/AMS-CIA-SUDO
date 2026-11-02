<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh register risiko (20 risiko) — sebaran heatmap sama dengan desain referensi:
 * 1 Extreme, 16 High, 3 Medium. Risiko baru hanya dibuat bila tabel masih kosong; bila sudah
 * berisi, data contoh yang belum punya divisi dilengkapi divisi dan prosesnya.
 */
class RiskAssessmentSeeder extends Seeder
{
    /** Divisi pemilik (kode unit kerja) dan aktivitas/proses tiap risiko contoh, urut sesuai daftar di run(). */
    private const OWNERS = [
        ['JKTIXQG', 'Pengelolaan hak akses aplikasi keuangan'],
        ['JKTIDQG', 'Pemrosesan payroll'],
        ['JKTNDQG', 'Proses refund dan reschedule tiket'],
        ['JKTMMQG', 'Pencatatan perawatan pesawat'],
        ['JKTIXQG', 'Keamanan sistem reservasi dan DCS'],
        ['JKTIGQG', 'Pelaporan regulasi'],
        ['JKTIBQG', 'Pengadaan barang dan jasa'],
        ['JKTWLQG', 'Pengelolaan biaya bahan bakar'],
        ['JKTIXQG', 'Pelindungan data pribadi penumpang'],
        ['JKTNLQG', 'Penetapan harga ancillary'],
        ['JKTOGQG', 'Pengelolaan ground handling pihak ketiga'],
        ['JKTMMQG', 'Pengelolaan gudang suku cadang'],
        ['JKTWFQG', 'Pembayaran treasury'],
        ['JKTOFQG', 'Penjadwalan awak pesawat'],
        ['JKTDAQG', 'Tindak lanjut rekomendasi audit'],
        ['JKTIXQG', 'Kelangsungan layanan TI'],
        ['JKTWFQG', 'Pengelolaan eksposur valuta asing'],
        ['JKTIGQG', 'Transaksi pihak berelasi'],
        ['JKTNCQG', 'Penanganan keterlambatan penerbangan'],
        ['JKTWAQG', 'Akuntansi sewa pesawat'],
    ];

    public function run(): void
    {
        $alreadySeeded = RiskAssessment::exists();

        $createdBy = User::where('email', 'admin@ams.com')->value('id');

        // [judul, kategori, divisi, likelihood, impact, kontrol, efektivitas, keterangan]
        $risks = [
            ['Unauthorized access to financial systems', 'IT Risk', 'DAC', 3, 5,
                'Role-based access control dan review hak akses per kuartal.', 'Partially Effective',
                'Hak akses aplikasi keuangan (ERP & payment gateway) belum sepenuhnya dicabut untuk pegawai mutasi/resign sehingga berpotensi disalahgunakan untuk transaksi tidak sah.'],
            ['Inaccurate payroll processing leading to financial loss', 'Financial Risk', 'DAO', 2, 4,
                'Dual approval for payroll runs dan rekonsiliasi payroll bulanan.', 'Effective',
                'Kesalahan input komponen gaji, tunjangan terbang, dan lembur dapat menyebabkan kelebihan/kekurangan pembayaran kepada pegawai.'],
            ['Revenue leakage from ticket refund processing', 'Financial Risk', 'DAC', 3, 4,
                'Validasi refund otomatis pada reservation system.', 'Partially Effective',
                'Proses refund dan reschedule tiket belum sepenuhnya terotomasi sehingga membuka peluang refund ganda atau refund tanpa dasar.'],
            ['Incomplete aircraft maintenance records', 'Safety Risk', 'DAO', 2, 5,
                'Maintenance tracking system dengan sign-off Quality Assurance.', 'Effective',
                'Dokumen perawatan pesawat (task card, CRS) yang tidak lengkap berisiko temuan regulator dan grounding pesawat.'],
            ['Ransomware attack on reservation and departure control systems', 'IT Risk', 'DAC', 4, 5,
                'Endpoint protection dan backup harian offline.', 'Partially Effective',
                'Serangan ransomware terhadap sistem reservasi dan DCS dapat menghentikan operasional penerbangan dan penjualan tiket.'],
            ['Non-compliance with DGCA / CASR regulatory reporting', 'Compliance Risk', 'DAP', 2, 5,
                'Kalender pelaporan regulasi dan reviu legal & compliance.', 'Effective',
                'Keterlambatan atau ketidaklengkapan laporan wajib kepada DKPPU/DGCA berisiko sanksi administratif hingga pembekuan izin.'],
            ['Procurement fraud in vendor selection', 'Fraud Risk', 'DAP', 3, 4,
                'Evaluasi vendor oleh panitia dan e-procurement.', 'Partially Effective',
                'Potensi kolusi dan mark-up harga dalam pengadaan barang/jasa bernilai besar, termasuk penunjukan langsung tanpa justifikasi memadai.'],
            ['Fuel price volatility impacting operating cost', 'Financial Risk', 'DAO', 3, 4,
                'Monitoring harga avtur dan fuel surcharge.', 'Partially Effective',
                'Fluktuasi harga avtur yang tidak diantisipasi berdampak langsung pada biaya operasi dan margin rute.'],
            ['Data privacy breach of passenger personal data (UU PDP)', 'Compliance Risk', 'DAC', 3, 5,
                'Enkripsi database pelanggan dan data masking.', 'Partially Effective',
                'Kebocoran data pribadi penumpang melanggar UU Pelindungan Data Pribadi dan berisiko denda serta kerusakan reputasi.'],
            ['Ineffective ancillary revenue pricing strategy', 'Strategic Risk', 'DAC', 4, 3,
                'Reviu harga ancillary per kuartal oleh Commercial.', 'Not Assessed',
                'Penetapan harga bagasi, kursi, dan layanan tambahan yang tidak berbasis data berpotensi kehilangan pendapatan.'],
            ['Ground handling SLA non-performance by third parties', 'Operational Risk', 'DAO', 3, 4,
                'Monitoring SLA dan penalti kontrak ground handling.', 'Partially Effective',
                'Kinerja ground handling pihak ketiga di bawah SLA menyebabkan keterlambatan penerbangan dan keluhan pelanggan.'],
            ['Inventory discrepancies in spare parts warehouse', 'Operational Risk', 'DAO', 4, 2,
                'Stock opname berkala dan sistem barcode.', 'Effective',
                'Selisih stok suku cadang antara sistem dan fisik berisiko kehilangan aset dan keterlambatan perawatan.'],
            ['Weak segregation of duties in treasury payments', 'Fraud Risk', 'DAP', 2, 5,
                'Pemisahan fungsi maker–checker–approver pada internet banking.', 'Partially Effective',
                'Rangkap fungsi dalam proses pembayaran treasury membuka peluang pembayaran fiktif.'],
            ['Crew fatigue management and duty-time breaches', 'Safety Risk', 'DAO', 2, 5,
                'Crew scheduling system dengan batas flight duty time.', 'Effective',
                'Pelanggaran batas waktu kerja awak pesawat berisiko terhadap keselamatan penerbangan dan kepatuhan CASR.'],
            ['Delayed follow-up of prior audit recommendations', 'Compliance Risk', 'DAP', 3, 3,
                'Monitoring tindak lanjut rekomendasi di AMS.', 'Partially Effective',
                'Rekomendasi audit yang tidak ditindaklanjuti tepat waktu menyebabkan risiko yang sama berulang.'],
            ['Inadequate business continuity plan for IT outages', 'IT Risk', 'DAC', 2, 5,
                'Disaster recovery plan dan uji failover tahunan.', 'Ineffective',
                'Belum adanya uji DRP yang memadai menyebabkan waktu pemulihan sistem kritikal melebihi toleransi bisnis.'],
            ['Foreign exchange exposure on USD-denominated leases', 'Financial Risk', 'DAO', 3, 4,
                'Kebijakan natural hedging dan monitoring kurs.', 'Partially Effective',
                'Sebagian besar kewajiban sewa pesawat dalam USD sementara pendapatan dalam Rupiah sehingga rentan terhadap pelemahan kurs.'],
            ['Conflict of interest in related-party transactions', 'Fraud Risk', 'DAP', 2, 5,
                'Deklarasi benturan kepentingan tahunan.', 'Not Assessed',
                'Transaksi dengan pihak berelasi tanpa pengungkapan dan persetujuan yang memadai berisiko merugikan perusahaan.'],
            ['Negative publicity from flight delay handling', 'Reputational Risk', 'DAP', 3, 4,
                'SOP penanganan delay dan kompensasi penumpang.', 'Partially Effective',
                'Penanganan keterlambatan yang tidak sesuai ketentuan menimbulkan keluhan publik dan pemberitaan negatif.'],
            ['Misstatement in aircraft lease accounting (PSAK 73)', 'Financial Risk', 'DAO', 2, 5,
                'Reviu perhitungan right-of-use asset oleh Accounting.', 'Effective',
                'Kesalahan perhitungan aset hak guna dan liabilitas sewa berisiko salah saji material pada laporan keuangan.'],
        ];

        $departments = Department::pluck('id', 'code');

        foreach ($risks as $index => [$title, $category, $division, $likelihood, $impact, $control, $effectiveness, $description]) {
            [$unitCode, $process] = self::OWNERS[$index];
            $ownership = ['department_id' => $departments[$unitCode] ?? null, 'process' => $process];

            // Data contoh lama (sebelum risiko dicatat per divisi) cukup dilengkapi divisi & prosesnya
            if ($alreadySeeded) {
                RiskAssessment::where('title', $title)->whereNull('department_id')->update($ownership);

                continue;
            }

            RiskAssessment::create($ownership + [
                'risk_code' => sprintf('RA-%03d', $index + 1),
                'year' => now()->year,
                'title' => $title,
                'description' => $description,
                'category' => $category,
                'division_code' => $division,
                'likelihood' => $likelihood,
                'impact' => $impact,
                // Diisi langsung: saat dijalankan dari DatabaseSeeder, event model (penghitung skor) dimatikan
                'risk_score' => $likelihood * $impact,
                'risk_level' => RiskAssessment::levelForScore($likelihood * $impact),
                'status' => RiskAssessment::STATUSES[0],
                'control_description' => $control,
                'control_effectiveness' => $effectiveness,
                'created_by' => $createdBy,
            ]);
        }
    }
}
