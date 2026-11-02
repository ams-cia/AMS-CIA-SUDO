<?php

namespace Database\Seeders;

use App\Models\AuditCriteria;
use App\Models\AuditType;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkCalendar;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Roles: hanya jenis akun. User lain tidak terikat role — Penyelia, Ketua Tim, dan Anggota Tim
        //    ditetapkan per audit (Annual Audit → SPT); Penanggungjawab = daftar Penanggungjawab.
        $roles = [
            'Super Admin',
            'Admin',
            'Penanggungjawab',
        ];

        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

        // 2. Departments
        // Unit kerja PT Citilink Indonesia (config/organization.php)
        foreach (config('organization.units') as $unit) {
            Department::updateOrCreate(['code' => $unit['code']], [
                'name' => $unit['name'],
                'position' => $unit['position'],
                'manual_type' => $unit['manual_type'],
                'sort_order' => $unit['no'],
            ]);
        }

        $iaDept = Department::where('code', 'JKTDAQG')->first();

        // 3. Audit Types
        $auditTypes = [
            ['name' => 'Operational Safety Audit', 'description' => 'Standard safety compliance check'],
            ['name' => 'Quality Assurance Audit', 'description' => 'Maintenance quality verification'],
        ];
        foreach ($auditTypes as $type) {
            AuditType::firstOrCreate(['name' => $type['name']], $type);
        }

        // 4. Criteria
        $criterias = [
            ['name' => 'IOSA Standard', 'version' => 'Ed 16'],
            ['name' => 'EASA Part 145', 'version' => '2023'],
        ];
        foreach ($criterias as $crit) {
            AuditCriteria::firstOrCreate(['name' => $crit['name']], $crit);
        }

        // 5. Seed 12 Users with exact Employee Codes and Dummy Passwords
        $usersData = [
            [
                // Super Admin: backend (manajemen user, divisi, role) + seluruh kontrol front end; tidak dapat dihapus
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'employee_code' => null,
                'email' => 'superadmin@ams.com',
                'role' => 'Super Admin',
                'job_title' => User::SUPER_ADMIN_JOB_TITLE,
            ],
            [
                // Administrator: kontrol penuh front end
                'first_name' => 'Administrator',
                'last_name' => '',
                'employee_code' => '000000',
                'email' => 'admin@ams.com',
                'role' => 'Admin',
                'job_title' => 'Administrator',
            ],
            [
                'first_name' => 'Rudi Suphardhan',
                'last_name' => 'Djusin',
                'employee_code' => '300674',
                'email' => 'rudi.djusin@citilink.co.id',
                'role' => 'Penanggungjawab',
                'job_title' => 'VP Internal Audit',
            ],
            [
                'first_name' => 'Dirk Boden Powell',
                'last_name' => 'Barus',
                'employee_code' => '302796',
                'email' => 'dirk.barus@citilink.co.id',
                'role' => 'Penyelia',
                'job_title' => 'Audit Supervisor',
            ],
            [
                'first_name' => 'Agata Rangga',
                'last_name' => 'Pamungkas',
                'employee_code' => '301878',
                'email' => 'agata.rangga@citilink.co.id',
                'role' => 'Ketua Tim',
                'job_title' => 'Lead Auditor',
            ],
            [
                'first_name' => 'Triksy Widhyastuti',
                'last_name' => 'Rishen',
                'employee_code' => '302023',
                'email' => 'triksy.rishen@citilink.co.id',
                'role' => 'Anggota Tim',
                'job_title' => 'Auditor',
            ],
            [
                'first_name' => 'Sofyan',
                'last_name' => 'Irawan',
                'employee_code' => '302604',
                'email' => 'sofyan.irawan@citilink.co.id',
                'role' => 'Anggota Tim',
                'job_title' => 'Senior Auditor',
            ],
            [
                'first_name' => 'Nikiyatul',
                'last_name' => 'Adawiyah',
                'employee_code' => '300966',
                'email' => 'nikiyatul.adawiyah@citilink.co.id',
                'role' => 'Anggota Tim',
                'job_title' => 'Auditor',
            ],
            [
                'first_name' => 'Ayu Mastuti Wijayanti',
                'last_name' => 'Suparto',
                'employee_code' => '303249',
                'email' => 'ayu.suparto@citilink.co.id',
                'role' => 'Anggota Tim',
                'job_title' => 'Auditor',
            ],
            [
                'first_name' => 'Fenny',
                'last_name' => 'Probowati',
                'employee_code' => '303970',
                'email' => 'fenny.probowati@citilink.co.id',
                'role' => 'Quality Assurance',
                'job_title' => 'QA Auditor',
            ],
            [
                'first_name' => 'Wulan Suci',
                'last_name' => 'Falentina',
                'employee_code' => '303077',
                'email' => 'wulan.falentina@citilink.co.id',
                'role' => 'Audit Manager',
                'job_title' => 'Audit Manager',
            ],
            [
                'first_name' => 'Lidya Dewintha',
                'last_name' => 'Laksmi',
                'employee_code' => '303124',
                'email' => 'lidya.laksmi@citilink.co.id',
                'role' => 'Anggota Tim',
                'job_title' => 'Auditor',
            ],
        ];

        foreach ($usersData as $data) {
            $user = User::firstOrCreate(['email' => $data['email']], [
                // Super Admin & Administrator: akun Microsoft khusus; user lain: akun Microsoft dummy (diganti di Manajemen User)
                'microsoft_email' => match ($data['role']) {
                    User::SUPER_ADMIN_ROLE => User::SUPER_ADMIN_MICROSOFT_ACCOUNT,
                    User::ADMIN_ROLE => User::ADMIN_MICROSOFT_ACCOUNT,
                    default => Str::before($data['email'], '@').'@'.User::DUMMY_MICROSOFT_DOMAIN,
                },
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'employee_code' => $data['employee_code'],
                'password' => bcrypt('password'),
                'department_id' => $iaDept ? $iaDept->id : null,
                'job_title' => $data['job_title'],
                'is_auditor' => true,
            ]);

            // Role audit lama (Penyelia, Ketua Tim, dst.) tidak lagi menjadi role akun
            $user->syncRoles(array_intersect([$data['role']], $roles));
        }

        // Jabatan sesuai struktur organisasi Internal Audit
        $this->call(OrganizationStructureSeeder::class);

        // Kalender kerja tahun berjalan & 2 tahun berikutnya + libur nasional/cuti bersama resmi (SKB 3 Menteri)
        foreach (range(now()->year, now()->year + 2) as $year) {
            WorkCalendar::generateYear($year);
            WorkCalendar::syncNationalHolidays($year);
        }

        // Contoh register risiko (hanya bila tabel risk_assessments masih kosong)
        $this->call(RiskAssessmentSeeder::class);
    }
}
