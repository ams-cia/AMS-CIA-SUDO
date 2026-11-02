<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kalender kerja: satu baris per tanggal, menjadi sumber data perhitungan hari kerja.
     */
    public function up(): void
    {
        Schema::create('work_calendars', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->year('year')->index();
            $table->string('day_name', 20);
            $table->enum('status', ['WORKING', 'WEEKEND', 'HOLIDAY', 'COMPANY_HOLIDAY'])->default('WORKING');
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_calendars');
    }
};
