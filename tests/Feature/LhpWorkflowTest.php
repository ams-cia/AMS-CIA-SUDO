<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Draft LHP disusun Penyelia SPT; persetujuan oleh Penanggungjawab SPT. */
class LhpWorkflowTest extends TestCase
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
        $this->ketua = User::factory()->create(['first_name' => 'Lidya', 'last_name' => 'Laksmi']);
        $this->anggota = User::factory()->create();
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $this->spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-001/2026', 'perihal' => 'Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->pj->id, 'penyelia_id' => $this->penyelia->id,
            'ketua_tim_id' => $this->ketua->id, 'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED',
        ]);
        $this->spt->anggotaTim()->attach($this->anggota->id);
        // SPT sudah sampai tahap DTS: temuan disetujui Penyelia
        $this->finding = Finding::create([
            'spt_id' => $this->spt->id, 'department_id' => $department->id, 'title' => 'Pembayaran Ganda', 'kondisi' => 'a',
            'status' => 'DTS_ISSUED', 'dts_stage' => 'Persetujuan', 'penyelia_approved_at' => now(),
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'spt_id' => $this->spt->id, 'judul_lhp' => 'LHP Audit Keuangan', 'tanggal_lhp' => '2026-06-01',
            'ringkasan_eksekutif' => 'Ringkasan hasil audit.', 'kesimpulan' => 'Pengendalian perlu diperkuat.',
        ];
    }

    private function act(User $user, Lhp $lhp, string $action, ?string $note = null)
    {
        return $this->actingAs($user)->patch(route('lhps.workflow', $lhp), array_filter(['action' => $action, 'note' => $note]));
    }

    public function test_only_penyelia_of_the_spt_drafts_lhp(): void
    {
        // Penanggungjawab, Ketua Tim, Anggota Tim, dan luar tim tidak menyusun Draft LHP (tetap dapat melihat daftar)
        foreach ([$this->pj, $this->ketua, $this->anggota, User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('lhps.index'))->assertOk()->assertDontSee('Buat Draft LHP');
            $this->actingAs($user)->get(route('lhps.create'))->assertForbidden();
            $this->actingAs($user)->post(route('lhps.store'), $this->payload())->assertForbidden();
        }

        // Administrator pun tidak menyusun Draft LHP (hanya Penyelia SPT terkait)
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('lhps.index'))->assertDontSee('Buat Draft LHP');
        $this->actingAs($admin)->get(route('lhps.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('lhps.store'), $this->payload())->assertForbidden();

        // SPT belum disetujui: Penyelia pun belum dapat
        $this->spt->update(['status' => 'REVIEW']);
        $this->actingAs($this->penyelia)->get(route('lhps.create'))->assertForbidden();
        $this->spt->update(['status' => 'APPROVED']);

        // SPT belum sampai DTS (belum ada temuan disetujui Penyelia): Penyelia belum dapat
        $this->finding->update(['penyelia_approved_at' => null]);
        $this->actingAs($this->penyelia)->get(route('lhps.index'))->assertDontSee('Buat Draft LHP');
        $this->actingAs($this->penyelia)->get(route('lhps.create'))->assertForbidden();
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $this->payload())->assertForbidden();
        $this->finding->update(['penyelia_approved_at' => now()]);

        $this->actingAs($this->penyelia)->get(route('lhps.index'))->assertSee('Buat Draft LHP');
        $form = $this->actingAs($this->penyelia)->get(route('lhps.create'))->assertOk()->assertSee('Simpan Draft LHP');
        $this->assertSame([$this->spt->id], $form->viewData('spts')->pluck('id')->all());

        $this->actingAs($this->penyelia)->post(route('lhps.store'), $this->payload())->assertRedirect();
        $lhp = Lhp::sole();
        $this->assertSame(['DRAFT', $this->penyelia->id, null], [$lhp->status, $lhp->created_by, $lhp->approved_by]);
        $this->assertSame(['Draft LHP disusun'], $this->pj->notifications()->pluck('data')->pluck('title')->all());

        // Draft: hanya Penyelia yang mengubah
        $this->actingAs($this->penyelia)->put(route('lhps.update', $lhp), $this->payload(['judul_lhp' => 'LHP Revisi']))->assertRedirect(route('lhps.show', $lhp));
        $this->assertSame('LHP Revisi', $lhp->fresh()->judul_lhp);
        foreach ([$this->pj, $this->ketua] as $user) {
            $this->actingAs($user)->get(route('lhps.edit', $lhp))->assertForbidden();
            $this->actingAs($user)->put(route('lhps.update', $lhp), $this->payload(['judul_lhp' => 'Diubah']))->assertForbidden();
        }
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertOk()->assertSee('Draft LHP')->assertDontSee('Setujui LHP &amp; MTL', false);
        $this->actingAs($this->pj)->get(route('lhps.index'))->assertSee('Draft')->assertSee('Triksy Penyelia');
    }

    public function test_penanggungjawab_approves_or_returns_lhp(): void
    {
        $this->actingAs($this->penyelia)->post(route('lhps.store'), $this->payload());
        $lhp = Lhp::sole();

        // Belum diajukan: Penanggungjawab belum dapat menyetujui; pengajuan hanya oleh Penyelia
        $this->act($this->pj, $lhp, 'approve')->assertForbidden();
        $this->act($this->ketua, $lhp, 'submit')->assertForbidden();
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertSee('Ajukan untuk Persetujuan');
        $this->act($this->penyelia, $lhp, 'submit')->assertRedirect(route('lhps.show', $lhp));
        $this->assertSame('PENDING_APPROVAL', $lhp->fresh()->status);
        $this->assertContains('LHP menunggu persetujuan', $this->pj->notifications()->pluck('data')->pluck('title')->all());

        // Menunggu persetujuan: isi terkunci; hanya Penanggungjawab yang memutuskan
        $this->actingAs($this->penyelia)->get(route('lhps.edit', $lhp))->assertForbidden();
        foreach ([$this->penyelia, $this->ketua, $this->admin()] as $user) {
            $this->act($user, $lhp, 'approve')->assertForbidden();
        }
        $this->actingAs($this->pj)->get(route('lhps.show', $lhp))->assertSee('Setujui LHP &amp; MTL', false)->assertSee('Kembalikan untuk Perbaikan');

        // Dikembalikan: wajib catatan, kembali ke Draft untuk diperbaiki Penyelia
        $this->act($this->pj, $lhp, 'return')->assertSessionHasErrors('note');
        $this->act($this->pj, $lhp, 'return', 'Lengkapi kesimpulan.');
        $this->assertSame(['DRAFT', 'Lengkapi kesimpulan.'], [$lhp->fresh()->status, $lhp->fresh()->approval_note]);
        $this->assertContains('LHP dikembalikan untuk perbaikan', $this->penyelia->notifications()->pluck('data')->pluck('title')->all());
        $this->actingAs($this->penyelia)->get(route('lhps.show', $lhp))->assertSee('Lengkapi kesimpulan.');
        $this->actingAs($this->penyelia)->put(route('lhps.update', $lhp), $this->payload(['kesimpulan' => 'Kesimpulan lengkap.']))->assertRedirect();

        // Diajukan ulang lalu disetujui Penanggungjawab
        $this->act($this->penyelia, $lhp, 'submit');
        $this->act($this->pj, $lhp, 'approve');
        $lhp->refresh();
        $this->assertSame(['APPROVED', $this->pj->id], [$lhp->status, $lhp->approved_by]);
        $this->assertNotNull($lhp->approved_at);
        foreach ([$this->penyelia, $this->ketua, $this->anggota] as $user) {
            $this->assertContains('LHP disetujui', $user->notifications()->pluck('data')->pluck('title')->all());
        }
        $this->actingAs($this->penyelia)->get(route('lhps.edit', $lhp))->assertForbidden();
        $this->actingAs($this->anggota)->get(route('lhps.show', $lhp))->assertOk()->assertSee('Disetujui');
    }
}
