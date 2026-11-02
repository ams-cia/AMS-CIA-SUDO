<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recommendations — rekomendasi audit per temuan (DTS) dan pemantauan tindak lanjutnya.
     * Department & Risk tidak disimpan ulang: selalu mengikuti temuan terkait.
     */
    public function up(): void
    {
        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->string('rec_code', 20)->unique();                          // REC-2026-001
            $table->foreignId('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->text('recommendation');                                     // isi rekomendasi
            $table->string('priority', 10)->index();                            // Critical / High / Medium / Low
            $table->string('pic');                                              // PIC auditee (jabatan)
            $table->date('target_date');
            $table->string('status', 20)->default('Open')->index();            // Open / In Progress / Closed (Overdue = turunan)
            $table->text('action_plan')->nullable();                            // rencana aksi / tanggapan manajemen
            $table->text('progress_note')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closure_note')->nullable();                           // bukti / hasil verifikasi penyelesaian
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Rekomendasi dari temuan yang sudah ada
        $priority = ['CRITICAL' => 'Critical', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'];
        $counter = [];
        foreach (DB::table('findings')->whereNotNull('rekomendasi')->where('rekomendasi', '!=', '')->orderBy('id')->get() as $finding) {
            $year = substr((string) ($finding->created_at ?? now()), 0, 4);
            $counter[$year] = ($counter[$year] ?? 0) + 1;
            $department = DB::table('departments')->where('id', $finding->department_id)->value('name');
            DB::table('recommendations')->insert([
                'rec_code' => sprintf('REC-%s-%03d', $year, $counter[$year]),
                'finding_id' => $finding->id,
                'recommendation' => $finding->rekomendasi,
                'priority' => $priority[$finding->severity] ?? 'Medium',
                'pic' => 'Pimpinan '.($department ?? 'Auditee'),
                'target_date' => $finding->target_selesai ?? now()->addDays(30)->toDateString(),
                'status' => $finding->status === 'CLOSED' ? 'Closed' : 'Open',
                'closed_at' => $finding->status === 'CLOSED' ? ($finding->closed_date ?? now()) : null,
                'created_by' => $finding->created_by,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendations');
    }
};
