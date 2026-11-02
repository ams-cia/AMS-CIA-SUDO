<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Risk Level: rentang skor per tingkat risiko (bukan hard-code),
     * sehingga matriks risiko dapat disesuaikan dengan standar organisasi.
     */
    public function up(): void
    {
        Schema::create('risk_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique();
            $table->unsignedTinyInteger('min_score');
            $table->unsignedTinyInteger('max_score');
            $table->string('color', 20);                       // kunci warna di partials/palette
            $table->unsignedTinyInteger('sort_order');          // 1 = tingkat tertinggi
            $table->timestamps();
        });

        $now = now();
        DB::table('risk_levels')->insert([
            ['name' => 'Extreme', 'min_score' => 17, 'max_score' => 25, 'color' => 'red', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'High', 'min_score' => 10, 'max_score' => 16, 'color' => 'orange', 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Medium', 'min_score' => 5, 'max_score' => 9, 'color' => 'amber', 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Low', 'min_score' => 1, 'max_score' => 4, 'color' => 'green', 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_levels');
    }
};
