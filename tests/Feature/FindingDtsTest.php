<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FindingDtsTest extends TestCase
{
    use RefreshDatabase;

    private User $anggota;

    private User $ketua;

    private User $penyelia;

    private User $pj;

    private User $admin;

    private Department $department;

    private AuditEngagement $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-25 09:00:00');

        $this->anggota = User::factory()->create(['first_name' => 'Lidya', 'last_name' => 'Laksmi']);
        $this->ketua = User::factory()->create(['first_name' => 'Agata', 'last_name' => 'Pamungkas']);
        $this->penyelia = User::factory()->create(['first_name' => 'Dirk', 'last_name' => 'Barus']);
        $this->pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $this->admin = $this->admin(); // hapus temuan hanya oleh Administrator
        $this->department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-004/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $this->department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $spt->anggotaTim()->attach($this->anggota->id);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $this->department->id, 'spt_id' => $spt->id,
            'lead_auditor_id' => $this->ketua->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'DTS',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'audit_engagement_id' => $this->engagement->id,
            'department_id' => $this->department->id,
            'title' => 'Duplikasi Pembayaran Vendor',
            'classification' => 'Kerugian Perusahaan',
            'severity' => 'HIGH',
            'pic' => 'Controller - Finance',
            'assigned_to' => $this->anggota->id,
            'kondisi' => 'Terdapat 3 pembayaran ganda.',
            'kriteria' => 'SOP Pembayaran Vendor.',
            'sebab' => 'Tidak ada kontrol duplikasi.',
            'akibat' => 'Kerugian Rp120 juta.',
            'rekomendasi' => 'Aktifkan kontrol duplikasi pembayaran di ERP.',
        ];
    }

    private function act(User $user, Finding $finding, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->patch(route('findings.workflow', $finding), array_filter(['action' => $action, 'note' => $note]));
    }

    public function test_store_creates_draft_dts_and_index_lists_synced_columns(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload(['kondisi' => '', 'pic' => '']))
            ->assertSessionHasErrors(['kondisi', 'pic']);

        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload())->assertRedirect();
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload(['title' => 'Budget Variance', 'severity' => 'CRITICAL', 'target_selesai' => '2026-09-01']));

        [$first, $second] = Finding::orderBy('id')->get();
        $this->assertSame('FND-2026-001', $first->nomor_dts);
        $this->assertSame('FND-2026-002', $second->nomor_dts);
        $this->assertSame('Draft DTS', $first->dts_stage);
        $this->assertSame('DTS_DRAFT', $first->status);
        $this->assertSame($this->engagement->spt_id, $first->spt_id);
        $this->assertSame(0, Recommendation::count());

        $this->actingAs($this->penyelia)->post(route('findings.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->get(route('findings.index'))->assertSee('Catat Temuan Baru');

        $response = $this->actingAs($this->penyelia)->get(route('findings.index'));
        $response->assertOk()->assertSee('Search findings...')->assertDontSee('Catat Temuan Baru')
            ->assertSee('Daftar Temuan Sementara')->assertDontSee('Audit Findings');
        $rows = $response->viewData('rows');
        $this->assertSame(['FND-2026-001', 'AE-2026-001', 'Finance', 'Kerugian Perusahaan', 'High', 'Controller - Finance', 'Open', 'Draft DTS'],
            [$rows[0]['code'], $rows[0]['engagement'], $rows[0]['department'], $rows[0]['classification'], $rows[0]['risk'], $rows[0]['pic'], $rows[0]['status'], $rows[0]['stage']]);
        $this->assertSame('Overdue', $rows[1]['status']);
        $this->assertSame(1, $response->viewData('critical'));
    }

    public function test_create_form_and_dts_document_follow_template(): void
    {
        $this->actingAs($this->admin)->get(route('findings.create', ['engagement' => $this->engagement->id]))
            ->assertOk()->assertSee('Catat Temuan Baru')->assertSee('KOMENTAR PEJABAT')
            ->assertSee('Uraian TANGGAPAN AUDITEE saat EXIT MEETING')->assertSee('(Kesepakatan Target Waktu Penyelesaian Rekomendasi saat Exit Meeting)');

        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload(['tanggapan_auditee' => 'Auditee setuju.', 'target_selesai' => '2026-12-31']));
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload(['title' => 'Temuan Kedua']));
        $finding = Finding::first();

        $this->actingAs($this->anggota)->get(route('findings.show', $finding))
            ->assertOk()
            ->assertSeeInOrder([
                'DAFTAR TEMUAN SEMENTARA', 'Finance Department Audit', 'Ref. :', 'CITILINK/JKTDZQG/ST-004/2026',
                'NO', 'T E M U A N', 'KOMENTAR PEJABAT', 'TARGET WAKTU',
                'Duplikasi Pembayaran Vendor', 'Uraian KONDISI', 'Terdapat 3 pembayaran ganda.', 'Uraian KRITERIA', 'Uraian SEBAB', 'Uraian AKIBAT', 'REKOMENDASI',
                'Uraian TANGGAPAN AUDITEE saat EXIT MEETING', 'Auditee setuju.', '31 Desember 2026',
                'Temuan Kedua', 'PT. CITILINK  - Page 1 of 1',
            ]);

        $this->actingAs($this->anggota)->get(route('findings.print', $finding))->assertOk()->assertSee('DAFTAR TEMUAN SEMENTARA');
    }

    public function test_anggota_and_ketua_tim_draft_dts_and_supervisors_are_notified(): void
    {
        $titles = fn (User $user) => $user->notifications()->get()->sortBy('created_at')->pluck('data.title')->values()->all();
        $outsider = User::factory()->create();

        // Penyelia, Penanggungjawab, dan luar tim tidak menyusun Draft DTS (tetap dapat melihat)
        foreach ([$this->penyelia, $this->pj, $outsider] as $user) {
            $this->actingAs($user)->get(route('findings.index'))->assertOk()->assertDontSee('Catat Temuan Baru');
            $this->actingAs($user)->get(route('findings.create'))->assertForbidden();
            $this->actingAs($user)->post(route('findings.store'), $this->payload())->assertForbidden();
        }
        $this->assertSame(0, Finding::count());

        // Anggota Tim dan Ketua Tim menyusun Draft DTS untuk engagement timnya
        foreach ([$this->anggota, $this->ketua] as $user) {
            $this->actingAs($user)->get(route('findings.index'))->assertSee('Catat Temuan Baru');
            $form = $this->actingAs($user)->get(route('findings.create', ['engagement' => $this->engagement->id]))->assertOk();
            $this->assertSame([$this->engagement->id], $form->viewData('engagements')->pluck('id')->all());
            $this->actingAs($user)->get(route('audit-engagements.show', $this->engagement))->assertSee('+ Catat Temuan');
        }
        $this->actingAs($this->penyelia)->get(route('audit-engagements.show', $this->engagement))->assertDontSee('+ Catat Temuan');

        // Engagement lain (bukan timnya) tidak dapat dipilih
        $other = AuditEngagement::create([
            'title' => 'Audit Lain', 'department_id' => $this->department->id, 'lead_auditor_id' => $this->penyelia->id,
            'start_date' => '2026-03-01', 'end_date' => '2026-06-30', 'current_stage' => 'DTS',
        ]);
        $this->actingAs($this->anggota)->post(route('findings.store'), $this->payload(['audit_engagement_id' => $other->id]))->assertForbidden();

        $this->actingAs($this->anggota)->post(route('findings.store'), $this->payload())->assertRedirect();
        $this->actingAs($this->ketua)->post(route('findings.store'), $this->payload(['title' => 'Temuan Ketua Tim']))->assertRedirect();
        [$first, $second] = Finding::orderBy('id')->get();
        $this->assertSame([$this->anggota->id, $this->ketua->id], [$first->created_by, $second->created_by]);
        $this->assertSame(['Draft DTS', 'Draft DTS'], [$first->dts_stage, $second->dts_stage]);

        // Penyelia menerima notifikasi yang sama dengan Penanggungjawab dan dapat membuka DTS
        $this->assertSame(['Draft DTS baru (High)', 'Draft DTS baru (High)'], $titles($this->pj));
        $this->assertSame($titles($this->pj), $titles($this->penyelia));
        $this->actingAs($this->penyelia)->get(route('findings.show', $first))->assertOk()->assertDontSee('Edit DTS');

        // Setiap langkah berikutnya: ubah isi, naik ke DTS, validasi, pengajuan, persetujuan
        $this->actingAs($this->ketua)->put(route('findings.update', $first), $this->payload(['target_selesai' => '2026-12-31']))->assertRedirect();
        $this->act($this->ketua, $first, 'to_dts');
        $this->act($this->ketua, $first, 'validate');
        $this->act($this->penyelia, $first, 'submit_approval');
        $this->act($this->penyelia, $first, 'approve_penyelia');
        $this->assertSame($titles($this->pj), [...$titles($this->penyelia), 'DTS menunggu persetujuan', 'DTS direkomendasikan Penyelia — menunggu persetujuan akhir']); // pelaku tidak menerima notifikasinya sendiri
        $this->assertContains('DTS diperbarui', $titles($this->penyelia));
        $this->assertContains('DTS telah divalidasi Ketua Tim — menunggu review lanjutan', $titles($this->pj));

        // Persetujuan akhir tetap hanya oleh Penanggungjawab
        $this->act($this->penyelia, $first, 'approve_final')->assertForbidden();
        $this->act($this->ketua, $first, 'approve_final')->assertForbidden();
        $this->act($this->pj, $first, 'approve_final');
        $this->assertSame('Persetujuan', $first->fresh()->dts_stage);
        $this->assertContains('DTS disetujui — rekomendasi masuk pemantauan', $titles($this->penyelia));
    }

    public function test_workflow_follows_dts_stages_and_roles(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload());
        $finding = Finding::sole();

        // Draft DTS â†’ DTS: review awal Ketua Tim
        $this->act($this->anggota, $finding, 'to_dts')->assertForbidden();
        $this->act($this->ketua, $finding, 'to_dts');
        $this->assertSame('DTS', $finding->fresh()->dts_stage);

        // DTS: validasi Ketua Tim, lalu review lanjutan Penyelia (butuh target waktu)
        $this->act($this->penyelia, $finding, 'submit_approval')->assertSessionHasErrors('action');
        $this->act($this->ketua, $finding, 'validate');
        $this->act($this->penyelia, $finding, 'submit_approval')->assertSessionHasErrors('action');
        // DTS diubah oleh Anggota Tim & Ketua Tim; ACC tetap pada alurnya (Penyelia / luar tim tidak mengubah isi)
        $this->actingAs($this->anggota)->get(route('findings.show', $finding))->assertSee('Edit DTS')->assertDontSee('Hapus temuan ini');
        $this->actingAs($this->anggota)->get(route('findings.edit', $finding))->assertOk();
        $this->actingAs($this->anggota)->put(route('findings.update', $finding), $this->payload(['target_selesai' => '2026-12-31', 'tanggapan_auditee' => 'Setuju.']))
            ->assertRedirect(route('findings.show', $finding));
        $this->actingAs($this->ketua)->put(route('findings.update', $finding), $this->payload(['target_selesai' => '2026-12-31', 'tanggapan_auditee' => 'Setuju.', 'akibat' => 'Kerugian Rp150 juta.']))
            ->assertRedirect(route('findings.show', $finding));
        $this->assertSame('Kerugian Rp150 juta.', $finding->fresh()->akibat);
        $this->assertSame('Setuju.', $finding->fresh()->tanggapan_auditee);
        $this->assertNotNull($finding->fresh()->ketua_validated_at);
        foreach ([$this->penyelia, $this->pj, User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('findings.show', $finding))->assertDontSee('Edit DTS');
            $this->actingAs($user)->get(route('findings.edit', $finding))->assertForbidden();
            $this->actingAs($user)->put(route('findings.update', $finding), $this->payload(['akibat' => 'Diubah.']))->assertForbidden();
        }
        $this->actingAs($this->anggota)->delete(route('findings.destroy', $finding))->assertForbidden();
        $this->act($this->penyelia, $finding, 'submit_approval');
        $this->assertSame('Persetujuan DTS', $finding->fresh()->dts_stage);

        // Persetujuan DTS: terkunci dari edit, Penyelia menyetujui, Penanggungjawab persetujuan akhir
        $this->actingAs($this->anggota)->get(route('findings.edit', $finding))->assertForbidden();
        $this->actingAs($this->ketua)->put(route('findings.update', $finding), $this->payload(['akibat' => 'Diubah.']))->assertForbidden();
        $this->actingAs($this->admin)->get(route('findings.edit', $finding))->assertOk();
        $this->act($this->pj, $finding, 'approve_final')->assertSessionHasErrors('action');
        $this->act($this->penyelia, $finding, 'approve_penyelia');
        $this->act($this->pj, $finding, 'approve_final');

        $finding->refresh();
        $this->assertSame('Persetujuan', $finding->dts_stage);
        $this->assertSame('DTS_ISSUED', $finding->status);
        $this->assertSame($this->pj->id, $finding->final_approved_by);

        $recommendation = Recommendation::sole();
        $this->assertSame('Controller - Finance', $recommendation->pic);
        $this->assertSame('High', $recommendation->priority);
        $this->assertSame('2026-12-31', $recommendation->target_date->toDateString());
        $this->assertGreaterThanOrEqual(6, count($finding->dts_history));
    }

    public function test_return_requires_note_and_resets_signoffs(): void
    {
        $this->actingAs($this->admin)->post(route('findings.store'), $this->payload());
        $finding = Finding::sole();
        $this->act($this->ketua, $finding, 'to_dts');
        $this->act($this->ketua, $finding, 'validate');

        $this->act($this->penyelia, $finding, 'return')->assertSessionHasErrors('note');
        $this->act($this->anggota, $finding, 'return', 'Perbaiki')->assertForbidden();
        $this->act($this->penyelia, $finding, 'return', 'Lengkapi bukti kriteria.');

        $finding->refresh();
        $this->assertSame('Draft DTS', $finding->dts_stage);
        $this->assertNull($finding->ketua_validated_at);
        $this->assertSame('Lengkapi bukti kriteria.', last($finding->dts_history)['note']);
    }

    public function test_follow_up_status_reflects_recommendations(): void
    {
        $finding = Finding::create($this->payload() + ['status' => 'DTS_ISSUED', 'target_selesai' => '2026-12-31']);
        $this->assertSame('Open', $finding->follow_up_status);

        $recommendation = Recommendation::createFromFinding($finding);
        $recommendation->update(['status' => 'In Progress']);
        $this->assertSame('In Progress', $finding->fresh()->follow_up_status);

        $recommendation->update(['status' => 'Closed']);
        $this->assertSame('Closed', $finding->fresh()->follow_up_status);
    }
}
