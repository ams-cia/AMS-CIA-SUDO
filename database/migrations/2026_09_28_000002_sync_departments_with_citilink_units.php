<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Departemen = unit kerja PT Citilink Indonesia (kode organisasi, pejabat, manual type).
     * Departemen lama dipetakan ke unit baru (id tetap) sehingga Audit Plan, SPT,
     * Engagement, Temuan, dan User yang sudah ada tetap tertaut.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('position')->nullable()->after('code');              // pejabat / pimpinan unit
            $table->string('manual_type', 30)->nullable()->after('position');   // Soft Copy / Hard Copy
            $table->unsignedSmallInteger('sort_order')->default(999)->after('manual_type')->index();
        });

        $config = require config_path('organization.php');
        $units = collect($config['units'])->keyBy('code');

        // 1) Departemen lama → unit Citilink (update di tempat)
        foreach (DB::table('departments')->get() as $department) {
            $target = $config['legacy_codes'][$department->code] ?? null;
            if (! $target || ! $units->has($target)) {
                continue;
            }
            if (DB::table('departments')->where('code', $target)->where('id', '!=', $department->id)->exists()) {
                continue; // unit sudah ada — biarkan departemen lama apa adanya
            }
            $unit = $units[$target];
            DB::table('departments')->where('id', $department->id)->update([
                'code' => $unit['code'],
                'name' => $unit['name'],
                'position' => $unit['position'],
                'manual_type' => $unit['manual_type'],
                'sort_order' => $unit['no'],
                'description' => $department->description ?: null,
                'deleted_at' => null,
                'updated_at' => now(),
            ]);
        }

        // 2) Tambahkan / perbarui seluruh unit Citilink
        foreach ($units as $unit) {
            $data = [
                'name' => $unit['name'],
                'position' => $unit['position'],
                'manual_type' => $unit['manual_type'],
                'sort_order' => $unit['no'],
                'deleted_at' => null,
                'updated_at' => now(),
            ];
            if (DB::table('departments')->where('code', $unit['code'])->exists()) {
                DB::table('departments')->where('code', $unit['code'])->update($data);
            } else {
                DB::table('departments')->insert($data + ['code' => $unit['code'], 'created_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropIndex(['sort_order']);
            $table->dropColumn(['position', 'manual_type', 'sort_order']);
        });
    }
};
