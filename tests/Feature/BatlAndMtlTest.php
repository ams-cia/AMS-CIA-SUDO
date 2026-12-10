<?php

namespace Tests\Feature;

use App\Models\AuditEngagement;
use App\Models\Batl;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Draft BATL dan MTL (rekomendasi) disusun Penyelia SPT; persetujuan oleh Penanggungjawab SPT. */
class BatlAndMtlTest extends TestCase
{
    use RefreshDatabase;

    private User $pj;

    private User $penyelia;

    private User $ketua;

    private User $anggota;

    private Spt $spt;

    private Finding $finding;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pj = User::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Djusin']);
        $this->penyelia = User::factory()->create(['first_name' => 'Triksy', 'last_name' => 'Penyelia']);
        $this->ketua = User::factory()->create();
        $this->anggota = User::factory()->create();
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $this->spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-001/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $this->spt->anggotaTim()->attach($this->anggota->id);
        $engagement = AuditEngagement::create([
            'title' => 'Finance Audit', 'department_id' => $department->id, 'spt_id' => $this->spt->id, 'lead_auditor_id' => $this->ketua->id,
            'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'LHA',
        ]);
        $this->finding = Finding::create([
            'audit_engagement_id' => $engagement->id, 'spt_id' => $this->spt->id, 'department_id' => $department->id, 'title' => 'Pembayaran Ganda',
            'severity' => 'HIGH', 'pic' => 'Controller', 'kondisi' => 'a', 'kriteria' => 'b', 'sebab' => 'c', 'akibat' => 'd',
            'rekomendasi' => 'Aktifkan kontrol duplikasi.', 'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan', 'created_by' => $this->anggota->id,
        ]);
    }

    private function batlPayload(array $overrides = []): array
    {
        return $overrides + [
            'spt_id' => $this->spt->id, 'judul_batl' => 'BATL Audit Keuangan', 'tanggal_batl' => '2026-09-01',
            'auditee_nama' => 'Krisna Wahyu Pradipta', 'auditee_jabatan' => 'Finance Group Head',
            'diajukan_nama' => 'Triksy Penyelia', 'diajukan_jabatan' => 'Operation, Org. & Fin Audit Div Head', 'ia_nama' => 'Rudi Djusin',
        ];
    }

    private function recPayload(array $overrides = []): array
    {
        return $overrides + [
            'finding_id' => $this->finding->id, 'recommendation' => 'Aktifkan kontrol duplikasi pembayaran.', 'priority' => 'High',
            'pic' => 'Controller - Finance', 'target_date' => '2026-12-31', 'status' => 'Open',
        ];
    }

    private function act(User $user, string $route, $model, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->patch(route($route, $model), array_filter(['action' => $action, 'note' => $note]));
    }

    public function test_penyelia_drafts_batl_and_penanggungjawab_approves(): void
    {
        foreach ([$this->pj, $this->ketua, $this->anggota, User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('batls.index'))->assertOk()->assertDontSee('Buat Draft BATL');
            $this->actingAs($user)->get(route('batls.create'))->assertForbidden();
            $this->actingAs($user)->post(route('batls.store'), $this->batlPayload())->assertForbidden();
        }

        // Sumber Matriks Tindak Lanjut: temuan DTS disetujui Penyelia + rekomendasi LHP; LHP rujukan untuk kalimat pembuka
        $this->finding->update(['penyelia_approved_at' => now()]);
        $pending = Finding::create([
            'audit_engagement_id' => $this->finding->audit_engagement_id, 'spt_id' => $this->spt->id, 'department_id' => $this->finding->department_id,
            'title' => 'Temuan Belum Disetujui', 'kondisi' => 'Belum final.', 'status' => 'DTS_ISSUED', 'dts_stage' => 'DTS',
        ]);
        Lhp::create(['nomor_lhp' => 'CITILINK/JKTDAQG/LHE-006/2025', 'tanggal_lhp' => '2025-10-20', 'spt_id' => $this->spt->id, 'judul_lhp' => 'Audit', 'status' => 'APPROVED']);

        $this->actingAs($this->penyelia)->get(route('batls.index'))->assertSee('Buat Draft BATL')->assertSee('data-batl-stats', false)->assertSee('Belum ada Berita Acara Tindak Lanjut');
        $form = $this->actingAs($this->penyelia)->get(route('batls.create'))->assertOk()
            ->assertSee('Simpan Draft BATL')->assertSee('data-batl-actionbar', false)
            ->assertSee('CITILINK/JKTDAQG/LHE-006/2025')->assertSee('Aktifkan kontrol duplikasi.')
            ->assertSee('name="rows['.$this->finding->id.'][status]"', false)
            ->assertDontSee('Temuan Belum Disetujui');
        $draft = $form->viewData('batl');
        $this->assertSame(['JKTDA/BA/00001/'.date('Y'), 'Finance', 'FIN', 'Triksy Penyelia', 'Rudi Djusin', 'Internal Audit Group', 'JKTDA'],
            [$draft->nomor_batl, $draft->pihak_auditee, $draft->kode_auditee, $draft->diajukan_nama, $draft->ia_nama, $draft->pihak_ia, $draft->kode_ia]);

        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload(['judul_batl' => '']))->assertSessionHasErrors('judul_batl');
        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload(['rows' => [$this->finding->id => ['status' => 'Selesai']]]))->assertSessionHasErrors('rows.'.$this->finding->id.'.status');
        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload([
            'pihak_auditee' => 'Finance Group', 'kode_auditee' => 'JKTDF', 'pihak_ia' => 'Internal Audit Group', 'kode_ia' => 'JKTDA',
            'rows' => [$this->finding->id => ['status' => 'Closed', 'keterangan' => ''], $pending->id => ['status' => 'Open', 'keterangan' => 'x']],
        ]))->assertRedirect();
        $batl = Batl::sole();
        $this->assertSame(['JKTDA/BA/00001/'.date('Y'), 'DRAFT', $this->penyelia->id], [$batl->nomor_batl, $batl->status, $batl->created_by]);
        $this->assertSame([$this->finding->id], $batl->items->pluck('finding_id')->all()); // temuan belum disetujui diabaikan
        $this->assertSame(['Closed', null, 'Aktifkan kontrol duplikasi.'], [$batl->items[0]->status, $batl->items[0]->keterangan, $batl->items[0]->rekomendasi]);

        // Dokumen format resmi
        foreach (['batls.show', 'batls.print'] as $route) {
            $this->actingAs($this->anggota)->get(route($route, $batl))->assertOk()->assertSeeInOrder([
                'BERITA ACARA', 'TINDAK LANJUT', 'BATL AUDIT KEUANGAN', 'ANTARA', 'FINANCE GROUP', 'DENGAN', 'INTERNAL AUDIT GROUP', 'Nomor: JKTDA/BA/00001/'.date('Y'),
                'Pada hari Selasa, Tanggal 01 September 2026 (01-09-2026) bertempat di PT Citilink Indonesia Head Office',
                'laporan nomor: CITILINK/JKTDAQG/LHE-006/2025 tanggal 20 Oktober 2025', 'Finance Group (JKTDF) dan Internal Audit Group (JKTDA)',
                'Temuan', 'Rekomendasi', 'UIC', 'Direktorat', 'Status Tindak Lanjut', 'Keterangan Tindak Lanjut', 'Aktifkan kontrol duplikasi.', 'Closed',
                'Demikian Berita Acara Tindak Lanjut ini dibuat dan ditandatangani pada Selasa, Tanggal 01 September 2026',
                'Diajukan Oleh,', 'Operation, Org. &amp; Fin Audit Div Head', 'Triksy Penyelia', 'Disetujui Oleh,', 'Internal Audit Group Head', 'Rudi Djusin', 'Finance Group Head', 'Krisna Wahyu Pradipta',
            ], false)->assertDontSee('Temuan Belum Disetujui');
        }
        $this->actingAs($this->anggota)->get(route('batls.show', $batl))->assertDontSee('Ajukan untuk Persetujuan');
        $this->actingAs($this->anggota)->get(route('batls.index'))->assertOk()
            ->assertSee('data-status="DRAFT"', false)->assertSee('1/1 Closed')->assertSee('CITILINK/JKTDAQG/LHE-006/2025');

        // Draft: hanya Penyelia mengubah & mengajukan; baris wajib lengkap sebelum diajukan
        $this->actingAs($this->ketua)->put(route('batls.update', $batl), $this->batlPayload())->assertForbidden();
        $this->act($this->penyelia, 'batls.workflow', $batl, 'submit')->assertSessionHasErrors('action');
        $this->assertSame('DRAFT', $batl->fresh()->status);
        $this->actingAs($this->penyelia)->put(route('batls.update', $batl), $this->batlPayload([
            'judul_batl' => 'BATL Revisi', 'rows' => [$this->finding->id => ['status' => 'Closed', 'keterangan' => 'Bukti kontrol duplikasi aktif diterima.']],
        ]))->assertRedirect(route('batls.show', $batl));
        $this->act($this->pj, 'batls.workflow', $batl, 'approve')->assertForbidden();
        $this->act($this->ketua, 'batls.workflow', $batl, 'submit')->assertForbidden();
        $this->act($this->penyelia, 'batls.workflow', $batl, 'submit')->assertSessionHasNoErrors();
        $this->assertSame('PENDING_APPROVAL', $batl->fresh()->status);
        $this->assertContains('BATL menunggu persetujuan', $this->pj->notifications()->pluck('data')->pluck('title')->all());
        $this->actingAs($this->penyelia)->get(route('batls.edit', $batl))->assertForbidden();

        // Persetujuan hanya Penanggungjawab; pengembalian wajib catatan
        foreach ([$this->penyelia, $this->ketua, $this->admin()] as $user) {
            $this->act($user, 'batls.workflow', $batl, 'approve')->assertForbidden();
        }
        $this->actingAs($this->pj)->get(route('batls.show', $batl))->assertSee('Setujui BATL')->assertSee('Kembalikan untuk Perbaikan');
        $this->act($this->pj, 'batls.workflow', $batl, 'return')->assertSessionHasErrors('note');
        $this->act($this->pj, 'batls.workflow', $batl, 'return', 'Lengkapi keterangan.');
        $this->assertSame(['DRAFT', 'Lengkapi keterangan.'], [$batl->fresh()->status, $batl->fresh()->approval_note]);
        $this->act($this->penyelia, 'batls.workflow', $batl, 'submit');
        $this->act($this->pj, 'batls.workflow', $batl, 'approve');
        $batl->refresh();
        $this->assertSame(['APPROVED', $this->pj->id], [$batl->status, $batl->approved_by]);
        $this->assertContains('BATL disetujui', $this->penyelia->notifications()->pluck('data')->pluck('title')->all());

        // MTL mengikuti BATL: rekomendasi Follow Up dibuat dari DTS lalu Closed dengan keterangan BATL
        $recommendation = Recommendation::where('finding_id', $this->finding->id)->sole();
        $this->assertSame(['Closed', 'Bukti kontrol duplikasi aktif diterima.', $this->pj->id], [$recommendation->status, $recommendation->closure_note, $recommendation->closed_by]);
        $this->actingAs($this->penyelia)->get(route('batls.show', $batl))->assertSee('Follow Up (MTL)');

        // Hapus tetap Administrator
        $this->actingAs($this->penyelia)->delete(route('batls.destroy', $batl))->assertForbidden();
        $this->actingAs($this->admin())->delete(route('batls.destroy', $batl))->assertRedirect(route('batls.index'));
    }

    public function test_batl_spt_choices_only_list_audits_with_an_approved_report(): void
    {
        $other = $this->spt->replicate()->fill(['nomor_surat' => 'CITILINK/JKTDZQG/ST-002/2026', 'perihal' => 'Audit Draft Laporan']);
        $other->save();
        Lhp::create(['nomor_lhp' => 'LHP-DRAFT', 'tanggal_lhp' => '2026-09-01', 'spt_id' => $other->id, 'judul_lhp' => 'Draft', 'status' => 'PENDING_APPROVAL']);

        // Belum ada Laporan disetujui: tombol & form BATL tertutup
        $this->actingAs($this->penyelia)->get(route('batls.index'))->assertDontSee('Buat Draft BATL');
        $this->actingAs($this->penyelia)->get(route('batls.create'))->assertForbidden();
        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload(['spt_id' => $other->id]))->assertForbidden();

        Lhp::create(['nomor_lhp' => 'CITILINK/JKTDAQG/LHP-001/2026', 'tanggal_lhp' => '2026-09-10', 'spt_id' => $this->spt->id, 'judul_lhp' => 'Audit',
            'status' => 'APPROVED', 'approved_at' => '2026-09-12 10:00:00']);
        $form = $this->actingAs($this->penyelia)->get(route('batls.create'))->assertOk()->assertSee('data-batl-spt-picker', false);
        $this->assertSame([[
            'id' => $this->spt->id, 'nomor' => 'CITILINK/JKTDZQG/ST-001/2026', 'judul' => 'Audit', 'divisi' => 'Finance', 'kode' => 'FIN',
            'lhp' => 'CITILINK/JKTDAQG/LHP-001/2026', 'disetujui' => '12 Sep 2026', 'batl' => 0,
        ]], $form->viewData('sptOptions'));
        $this->actingAs($this->penyelia)->get(route('batls.create', ['spt' => $other->id]))->assertOk()
            ->assertViewHas('batl', fn (Batl $batl) => $batl->spt_id === $this->spt->id);
        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload(['spt_id' => $other->id]))->assertForbidden();
    }

    public function test_penyelia_drafts_mtl_with_lhp_until_lhp_is_approved(): void
    {
        // Selain Penyelia SPT (dan Administrator) tidak menyusun MTL
        foreach ([$this->pj, $this->ketua, $this->anggota] as $user) {
            $this->actingAs($user)->get(route('recommendations.index'))->assertOk()->assertDontSee('New Recommendation');
            $this->actingAs($user)->get(route('recommendations.create'))->assertForbidden();
            $this->actingAs($user)->post(route('recommendations.store'), $this->recPayload())->assertForbidden();
        }

        $this->actingAs($this->penyelia)->get(route('recommendations.index'))->assertSee('New Recommendation');
        $this->actingAs($this->penyelia)->get(route('recommendations.create'))->assertOk();
        $this->actingAs($this->penyelia)->post(route('recommendations.store'), $this->recPayload())->assertRedirect();
        $recommendation = Recommendation::sole();
        $this->actingAs($this->penyelia)->get(route('recommendations.show', $recommendation))->assertOk()->assertSee('Edit');
        $this->actingAs($this->penyelia)->put(route('recommendations.update', $recommendation), $this->recPayload(['pic' => 'VP Finance']))->assertRedirect();
        $this->assertSame('VP Finance', $recommendation->fresh()->pic);
        $this->actingAs($this->ketua)->put(route('recommendations.update', $recommendation), $this->recPayload(['pic' => 'Lain']))->assertForbidden();

        // Draft LHP memuat Matriks Tindak Lanjut (lampiran); LHP disusun setelah temuan DTS disetujui Penyelia
        // MTL diisi dari Kesimpulan temuan di DTS (atau form Laporan), bukan dari rekomendasi yang sudah ada
        $this->finding->update(['penyelia_approved_at' => now(), 'kesimpulan_rekomendasi' => 'Aktifkan kontrol duplikasi pembayaran.']);
        $this->actingAs($this->penyelia)->post(route('lhps.store'), [
            'spt_id' => $this->spt->id, 'judul_lhp' => 'LHP Audit Keuangan', 'tanggal_lhp' => '2026-06-01', 'ringkasan_eksekutif' => 'x', 'kesimpulan' => 'y',
        ]);
        $lhp = Lhp::sole();
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertOk()
            ->assertSee('Kelola rekomendasi (MTL)')
            // Format MTL per temuan: No | Temuan | Rekomendasi, lalu UIC | Direktorat | Status Tindak Lanjut | Keterangan | Target Waktu
            ->assertSeeInOrder(['MATRIKS TINDAK LANJUT', 'REF. CITILINK/JKTDZQG/ST-001/2026', 'No', 'Temuan', 'Rekomendasi',
                'Aktifkan kontrol duplikasi pembayaran.', 'UIC', 'Direktorat', 'Status Tindak Lanjut', 'Keterangan', 'Target Waktu', 'FIN', 'Open', '31 Des 2026']);
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertSee('MATRIKS TINDAK LANJUT')->assertDontSee('Kelola rekomendasi (MTL)');

        // LHP disetujui Penanggungjawab → MTL ikut disetujui dan terkunci bagi Penyelia
        $this->act($this->penyelia, 'lhps.workflow', $lhp, 'submit');
        $this->act($this->pj, 'lhps.workflow', $lhp, 'approve');
        $this->actingAs($this->penyelia)->get(route('recommendations.index'))->assertDontSee('New Recommendation');
        $this->actingAs($this->penyelia)->get(route('recommendations.edit', $recommendation))->assertForbidden();
        $this->actingAs($this->penyelia)->put(route('recommendations.update', $recommendation), $this->recPayload(['pic' => 'Diubah']))->assertForbidden();
        $this->actingAs($this->penyelia)->post(route('recommendations.store'), $this->recPayload())->assertForbidden();
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertDontSee('Kelola rekomendasi (MTL)');
        $this->actingAs($this->admin())->get(route('recommendations.edit', $recommendation))->assertOk();
    }
}
