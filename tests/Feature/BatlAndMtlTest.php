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
            'uraian' => 'Seluruh rekomendasi telah ditindaklanjuti.', 'kesimpulan' => 'Tindak lanjut memadai.',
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

        $this->actingAs($this->penyelia)->get(route('batls.index'))->assertSee('Buat Draft BATL');
        $this->actingAs($this->penyelia)->get(route('batls.create'))->assertOk()->assertSee('Simpan Draft BATL');
        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload(['judul_batl' => '']))->assertSessionHasErrors('judul_batl');
        $this->actingAs($this->penyelia)->post(route('batls.store'), $this->batlPayload())->assertRedirect();
        $batl = Batl::sole();
        $this->assertSame(['BATL/IA/'.date('Y').'/001', 'DRAFT', $this->penyelia->id], [$batl->nomor_batl, $batl->status, $batl->created_by]);

        // Dokumen memuat rekomendasi SPT beserta statusnya
        Recommendation::createFromFinding($this->finding->load('department'));
        $this->actingAs($this->anggota)->get(route('batls.show', $batl))->assertOk()
            ->assertSeeInOrder(['BERITA ACARA TINDAK LANJUT', 'BATL Audit Keuangan', 'Pembayaran Ganda', 'Aktifkan kontrol duplikasi.', 'Controller', 'Open', '(belum disetujui)'])
            ->assertDontSee('Ajukan untuk Persetujuan');

        // Draft: hanya Penyelia mengubah & mengajukan
        $this->actingAs($this->ketua)->put(route('batls.update', $batl), $this->batlPayload())->assertForbidden();
        $this->actingAs($this->penyelia)->put(route('batls.update', $batl), $this->batlPayload(['judul_batl' => 'BATL Revisi']))->assertRedirect(route('batls.show', $batl));
        $this->act($this->pj, 'batls.workflow', $batl, 'approve')->assertForbidden();
        $this->act($this->ketua, 'batls.workflow', $batl, 'submit')->assertForbidden();
        $this->act($this->penyelia, 'batls.workflow', $batl, 'submit');
        $this->assertSame('PENDING_APPROVAL', $batl->fresh()->status);
        $this->assertContains('BATL menunggu persetujuan', $this->pj->notifications()->pluck('data')->pluck('title')->all());
        $this->actingAs($this->penyelia)->get(route('batls.edit', $batl))->assertForbidden();

        // Persetujuan hanya Penanggungjawab; pengembalian wajib catatan
        foreach ([$this->penyelia, $this->ketua, $this->admin()] as $user) {
            $this->act($user, 'batls.workflow', $batl, 'approve')->assertForbidden();
        }
        $this->actingAs($this->pj)->get(route('batls.show', $batl))->assertSee('Setujui BATL')->assertSee('Kembalikan untuk Perbaikan');
        $this->act($this->pj, 'batls.workflow', $batl, 'return')->assertSessionHasErrors('note');
        $this->act($this->pj, 'batls.workflow', $batl, 'return', 'Lengkapi uraian.');
        $this->assertSame(['DRAFT', 'Lengkapi uraian.'], [$batl->fresh()->status, $batl->fresh()->approval_note]);
        $this->act($this->penyelia, 'batls.workflow', $batl, 'submit');
        $this->act($this->pj, 'batls.workflow', $batl, 'approve');
        $batl->refresh();
        $this->assertSame(['APPROVED', $this->pj->id], [$batl->status, $batl->approved_by]);
        $this->assertContains('BATL disetujui', $this->penyelia->notifications()->pluck('data')->pluck('title')->all());
        $this->actingAs($this->penyelia)->get(route('batls.show', $batl))->assertSee('Disetujui')->assertDontSee('(belum disetujui)');

        // Hapus tetap Administrator
        $this->actingAs($this->penyelia)->delete(route('batls.destroy', $batl))->assertForbidden();
        $this->actingAs($this->admin())->delete(route('batls.destroy', $batl))->assertRedirect(route('batls.index'));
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

        // Draft LHP memuat Matriks Tindak Lanjut (lampiran)
        $this->actingAs($this->penyelia)->post(route('lhps.store'), [
            'spt_id' => $this->spt->id, 'judul_lhp' => 'LHP Audit Keuangan', 'tanggal_lhp' => '2026-06-01', 'ringkasan_eksekutif' => 'x', 'kesimpulan' => 'y',
        ]);
        $lhp = Lhp::sole();
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertOk()
            ->assertSee('Kelola rekomendasi (MTL)')
            ->assertSeeInOrder(['MATRIKS TINDAK LANJUT', 'REF. CITILINK/JKTDZQG/ST-001/2026', 'Temuan', 'Rekomendasi', 'UIC', 'Direktorat', 'Status Tindak Lanjut', 'Keterangan Tindak Lanjut', 'Target Waktu',
                'Aktifkan kontrol duplikasi pembayaran.', 'VP Finance', 'Open', '31 Des 2026']);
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
