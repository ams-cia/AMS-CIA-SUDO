<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Struktur organisasi fleksibel: master Direktorat di atas Group Divisi (tabel departments).
 * - Group Divisi: satu baris per kode; status Aktif/Nonaktif + periode aktif. Kode lama tidak ditimpa.
 * - Perubahan struktur (ganti kode, pemekaran, peleburan, pindah direktorat, nonaktif, aktif kembali)
 *   dicatat sebagai peristiwa dengan asal → tujuan (lineage).
 * - Baris "... Directorate" lama di departments dinonaktifkan dan diwakili master Direktorat;
 *   Direktorat pada temuan (findings.directorate_id) dipindah ke master Direktorat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directorates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();           // BOD, DZ, DN, DF, DI, DO, ...
            $table->string('name');                          // Direktur Utama, Direktur Niaga, ...
            $table->string('position')->nullable();          // pejabat, mis. President & CEO
            $table->string('status', 20)->default('ACTIVE')->index();
            $table->unsignedSmallInteger('sort_order')->default(999)->index();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('directorate_id')->nullable()->after('code')->constrained('directorates')->nullOnDelete();
            $table->string('status', 20)->default('ACTIVE')->after('directorate_id')->index();
            $table->date('active_from')->nullable()->after('status');
            $table->date('active_until')->nullable()->after('active_from');
        });

        Schema::create('group_division_changes', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);                      // rename, split, merge, move, deactivate, reactivate
            $table->date('effective_date');
            $table->string('decree_number', 150)->nullable(); // No. SK
            $table->text('note');                            // Catatan (wajib)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('group_division_change_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_division_change_id')->constrained('group_division_changes')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('role', 10);                      // from (asal) / to (tujuan)
            $table->json('before')->nullable();              // nilai sebelum peristiwa
            $table->json('after')->nullable();               // nilai sesudah peristiwa
            $table->index(['department_id', 'role']);
        });

        $this->seedDirectorates();

        // Direktorat pada temuan: dari baris "... Directorate" di departments ke master Direktorat
        $legacyToDirectorate = DB::table('directorates')->join('departments', 'departments.directorate_id', '=', 'directorates.id')
            ->where('departments.status', 'INACTIVE')->pluck('directorates.id', 'departments.id');
        $findingDirectorates = DB::table('findings')->whereNotNull('directorate_id')->pluck('directorate_id', 'id');

        Schema::table('findings', function (Blueprint $table) {
            $table->dropForeign(['directorate_id']);
        });
        DB::table('findings')->update(['directorate_id' => null]);
        Schema::table('findings', function (Blueprint $table) {
            $table->foreign('directorate_id')->references('id')->on('directorates')->nullOnDelete();
        });
        foreach ($findingDirectorates as $findingId => $departmentId) {
            if ($directorateId = $legacyToDirectorate[$departmentId] ?? null) {
                DB::table('findings')->where('id', $findingId)->update(['directorate_id' => $directorateId]);
            }
        }
    }

    /** Master Direktorat + direktorat tiap Group Divisi dari config/organization.php. */
    private function seedDirectorates(): void
    {
        $config = require config_path('organization.php');
        $now = now();

        foreach ($config['directorates'] ?? [] as $directorate) {
            $legacy = $directorate['legacy_unit'] ? DB::table('departments')->where('code', $directorate['legacy_unit'])->first() : null;

            $id = DB::table('directorates')->insertGetId([
                'code' => $directorate['code'],
                'name' => $directorate['name'],
                'position' => $legacy?->position,
                'status' => 'ACTIVE',
                'sort_order' => $directorate['no'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Baris "... Directorate" lama: bukan Group Divisi lagi, data lama yang menunjuk ke sana tetap utuh
            if ($legacy) {
                DB::table('departments')->where('id', $legacy->id)->update([
                    'directorate_id' => $id,
                    'status' => 'INACTIVE',
                    'updated_at' => $now,
                ]);
            }
        }

        $directorateIds = DB::table('directorates')->pluck('id', 'code');
        foreach ($config['unit_directorates'] ?? [] as $unitCode => $directorateCode) {
            if ($directorateId = $directorateIds[$directorateCode] ?? null) {
                DB::table('departments')->where('code', $unitCode)->update(['directorate_id' => $directorateId]);
            }
        }
    }

    public function down(): void
    {
        $legacyByDirectorate = DB::table('departments')->whereNotNull('directorate_id')->where('status', 'INACTIVE')
            ->pluck('id', 'directorate_id');
        $findingDirectorates = DB::table('findings')->whereNotNull('directorate_id')->pluck('directorate_id', 'id');

        Schema::table('findings', function (Blueprint $table) {
            $table->dropForeign(['directorate_id']);
        });
        DB::table('findings')->update(['directorate_id' => null]);
        Schema::table('findings', function (Blueprint $table) {
            $table->foreign('directorate_id')->references('id')->on('departments')->nullOnDelete();
        });
        foreach ($findingDirectorates as $findingId => $directorateId) {
            if ($departmentId = $legacyByDirectorate[$directorateId] ?? null) {
                DB::table('findings')->where('id', $findingId)->update(['directorate_id' => $departmentId]);
            }
        }

        Schema::dropIfExists('group_division_change_items');
        Schema::dropIfExists('group_division_changes');
        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('directorate_id');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'active_from', 'active_until']);
        });
        Schema::dropIfExists('directorates');
    }
};
