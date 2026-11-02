<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Jabatan (job_title) pegawai sesuai struktur organisasi Internal Audit Citilink.
 * Hanya memperbarui kolom job_title; role, password, dan data lain tidak diubah.
 */
class OrganizationStructureSeeder extends Seeder
{
    /** email => jabatan */
    public const JOB_TITLES = [
        // Head / Group Head Internal Audit
        'rudi.djusin@citilink.co.id' => 'Head / Group Head Internal Audit',

        // Division 1: DAC — Commercial Technology and IT Audit Division
        'dirk.barus@citilink.co.id' => 'Division Head — Commercial Technology and IT Audit Division (DAC)',
        'sofyan.irawan@citilink.co.id' => 'Department Head — Commercial Audit Department (DAC)',
        'nikiyatul.adawiyah@citilink.co.id' => 'Senior Auditor — Commercial Audit Department (DAC)',

        // Division 2: DAP — Planning and Special Audit Division
        'agata.rangga@citilink.co.id' => 'Division Head — Planning and Special Audit Division (DAP)',
        'ayu.suparto@citilink.co.id' => 'Department Head — Special Audit Department (DAP)',
        'fenny.probowati@citilink.co.id' => 'Senior Auditor — Special Audit Department (DAP)',

        // Division 3: DAO — Operation Organization and Financial Audit Division
        'triksy.rishen@citilink.co.id' => 'Division Head — Operation Organization and Financial Audit Division (DAO)',
        'wulan.falentina@citilink.co.id' => 'Department Head — Financial Audit Department (DAO)',
        'lidya.laksmi@citilink.co.id' => 'Auditor — Financial Audit Department (DAO)',
    ];

    public function run(): void
    {
        foreach (self::JOB_TITLES as $email => $jobTitle) {
            User::where('email', $email)->update(['job_title' => $jobTitle]);
        }
    }
}
