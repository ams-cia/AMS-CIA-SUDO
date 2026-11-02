<?php

namespace Tests\Feature;

use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\GroupDivisionChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Struktur organisasi fleksibel: master Direktorat di atas Group Divisi, kode lama tidak ditimpa,
 * dan Perubahan Struktur (ganti kode, pemekaran, peleburan, pindah direktorat, nonaktif, aktif kembali).
 */
class GroupDivisionStructureTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-27 03:00:00'); // 10:00 WIB
        $this->superAdmin = $this->superAdmin(['first_name' => 'Super', 'last_name' => 'Admin']);
    }

    private function group(string $code): Department
    {
        return Department::where('code', $code)->firstOrFail();
    }

    private function directorate(string $code): Directorate
    {
        return Directorate::where('code', $code)->firstOrFail();
    }

    /** @param  array<string, mixed>  $data */
    private function change(array $data)
    {
        return $this->actingAs($this->superAdmin)->post(route('backend.structure-changes.store'), $data + [
            'effective_date' => '2026-11-01', 'decree_number' => 'SK-012/2026', 'note' => 'Reorganisasi sesuai SK Direksi.',
        ]);
    }

    public function test_directorates_are_seeded_and_old_directorate_rows_become_inactive_groups(): void
    {
        $this->assertSame(['BOD', 'DZ', 'DN', 'DF', 'DI', 'DO', 'DE'], Directorate::ordered()->pluck('code')->all());
        $this->assertSame(['Direktur Utama', 'President & CEO'], [$this->directorate('DZ')->name, $this->directorate('DZ')->position]);

        // Baris "... Directorate" lama: nonaktif, tertaut ke direktoratnya, tidak lagi ditawarkan pada form
        $legacy = $this->group('JKTDFQG');
        $this->assertSame(['INACTIVE', 'DF'], [$legacy->status, $legacy->directorate->code]);
        $this->assertFalse(Department::options()->contains('id', $legacy->id));
        $this->assertSame(26, Department::active()->count());

        // Direktorat Group Divisi dari daftar kode Internal Audit; yang belum tercantum menunggu daftar lengkap
        $this->assertSame('DI', $this->group('JKTIXQG')->directorate->code);
        $this->assertSame('DF', $this->group('JKTWFQG')->directorate->code);
        $this->assertNull($this->group('JKTDAQG')->directorate_id);

        $this->actingAs(User::factory()->create())->get(route('directorates.index'))->assertOk()
            ->assertSee('Direktur Utama')->assertSee('Group Divisi aktif belum ditetapkan direktoratnya')->assertDontSee('Tambah Direktorat');
    }

    public function test_directorate_crud_requires_note_and_keeps_history(): void
    {
        foreach ([User::factory()->create(), $this->admin()] as $other) {
            $this->actingAs($other)->get(route('backend.directorates.create'))->assertForbidden();
            $this->actingAs($other)->get(route('backend.structure-changes.create'))->assertForbidden();
        }

        $this->actingAs($this->superAdmin)->post(route('backend.directorates.store'), ['code' => 'dp', 'name' => 'Direktur Produksi', 'status' => 'ACTIVE'])
            ->assertRedirect(route('backend.directorates.index'));
        $dp = $this->directorate('DP');

        $payload = ['code' => 'DP', 'name' => 'Direktur Produksi & Layanan', 'status' => 'ACTIVE'];
        $this->actingAs($this->superAdmin)->put(route('backend.directorates.update', $dp), $payload)->assertSessionHasErrors('catatan');
        $this->actingAs($this->superAdmin)->put(route('backend.directorates.update', $dp), $payload + ['catatan' => 'Penyesuaian nama.'])->assertRedirect();

        $history = $dp->fresh()->historyEntries();
        $this->assertSame(['Diubah', 'Dibuat'], array_column($history, 'action'));
        $this->assertSame([['field' => 'Direktorat', 'before' => 'Direktur Produksi', 'after' => 'Direktur Produksi & Layanan']], $history[0]['changes']);
        $this->assertSame(['Super Admin', '27 Okt 2026, 10:00 WIB', 'Penyesuaian nama.'], [$history[0]['user'], $history[0]['at'], $history[0]['note']]);

        // Direktorat yang membawahi Group Divisi aktif tidak dapat dinonaktifkan / dihapus
        $dz = $this->directorate('DZ');
        $this->actingAs($this->superAdmin)->put(route('backend.directorates.update', $dz), ['code' => 'DZ', 'name' => $dz->name, 'status' => 'INACTIVE', 'catatan' => 'x'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->superAdmin)->delete(route('backend.directorates.destroy', $dz))->assertSessionHas('error');
        $this->actingAs($this->superAdmin)->delete(route('backend.directorates.destroy', $dp))->assertSessionHas('success');
    }

    public function test_rename_keeps_old_code_for_old_data_and_links_successor(): void
    {
        $old = $this->group('JKTWFQG');
        $plan = AuditPlan::create(['nomor_pkpt' => 'AA-2019-001', 'title' => 'Audit Treasury 2019', 'type' => 'PKPT', 'division_id' => $old->id,
            'status' => 'Planned', 'fiscal_year' => 2019]);

        $this->actingAs($this->superAdmin)->get(route('backend.structure-changes.create', ['from' => $old->id]))->assertOk()
            ->assertSee('Ganti Kode')->assertSee('Pemekaran')->assertSee('Peleburan / Penyatuan')->assertSee('Pindah Direktorat')
            ->assertSee('Dihapus / Dinonaktifkan')->assertSee('Diaktifkan Kembali');

        // Catatan wajib; kode baru tidak boleh memakai kode yang sudah ada (termasuk kode lama)
        $this->change(['type' => 'rename', 'from_ids' => [$old->id], 'note' => '  ', 'targets' => [['mode' => 'new', 'code' => 'JKTWTQG', 'name' => 'Treasury']]])
            ->assertSessionHasErrors('note');
        $this->change(['type' => 'rename', 'from_ids' => [$old->id], 'targets' => [['mode' => 'new', 'code' => 'JKTWAQG', 'name' => 'Treasury']]])
            ->assertSessionHasErrors('targets.0.code');

        $this->change(['type' => 'rename', 'from_ids' => [$old->id], 'targets' => [['mode' => 'new', 'code' => 'jktwtqg', 'name' => 'Treasury Management Group', 'position' => 'Treasury Group Head']]])
            ->assertRedirect(route('backend.structure-changes.index'));

        $new = $this->group('JKTWTQG');
        $old->refresh();
        $this->assertSame(['INACTIVE', '2026-11-01'], [$old->status, $old->active_until->toDateString()]);
        $this->assertSame(['ACTIVE', '2026-11-01', 'DF'], [$new->status, $new->active_from->toDateString(), $new->directorate->code]);

        // Data lama tetap memakai kode lama
        $this->assertSame('JKTWFQG', $plan->fresh()->division->code);

        // Lineage: pendahulu / penerus
        $lineage = Department::lineageMap();
        $this->assertSame([$new->id], $lineage[$old->id]['successors']);
        $this->assertSame([$old->id], $lineage[$new->id]['predecessors']);

        // Riwayat kedua Group Divisi: jenis, No. SK, catatan, siapa
        $oldEntry = $old->historyEntries()[0];
        $this->assertSame(['Ganti Kode', 'Super Admin', 'Reorganisasi sesuai SK Direksi.'], [$oldEntry['action'], $oldEntry['user'], $oldEntry['note']]);
        $this->assertSame('No. SK SK-012/2026 · efektif 01 Nov 2026 · JKTWFQG → JKTWTQG', $oldEntry['meta']);
        $this->assertContains(['field' => 'Status', 'before' => 'Aktif', 'after' => 'Nonaktif'], $oldEntry['changes']);
        $this->assertSame('Ganti Kode', $new->historyEntries()[0]['action']);

        // Form baru hanya menawarkan Group Divisi aktif; data lama tetap dapat disimpan dengan kode lamanya
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('audit-plans.create'))->assertOk()->assertSee('JKTWTQG')->assertDontSee('(JKTWFQG)');
        $payload = ['title' => 'Audit Baru', 'type' => 'PKPT', 'risk_level' => 'HIGH', 'status' => 'Planned', 'fiscal_year' => 2026,
            'penanggungjawab_id' => $this->penanggungjawab()->id];
        $this->actingAs($admin)->post(route('audit-plans.store'), ['division_id' => $old->id] + $payload)->assertSessionHasErrors('division_id');
        $this->actingAs($admin)->post(route('audit-plans.store'), ['division_id' => $new->id] + $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->putJson(route('audit-plans.update', $plan), ['division_id' => $old->id, 'penanggungjawab_id' => $payload['penanggungjawab_id']] + $payload)
            ->assertOk();

        // Daftar Group Divisi: kode lama tampil "sekarang menjadi" penerusnya
        $row = collect($this->actingAs($this->superAdmin)->get(route('backend.departments.index'))->assertOk()->viewData('rows'))->firstWhere('code', 'JKTWFQG');
        $this->assertSame([['JKTWTQG'], ['JKTWTQG'], 'Nonaktif'], [$row['successors'], $row['current_successors'], $row['status_label']]);

        // Riwayat Perubahan Struktur (tabel dirender Alpine dari data halaman)
        $rows = $this->actingAs($this->superAdmin)->get(route('backend.structure-changes.index'))->assertOk()
            ->assertSee('Riwayat Perubahan Struktur')->viewData('rows');
        $this->assertSame(['Ganti Kode', 'SK-012/2026', '01 Nov 2026', 'JKTWFQG', 'JKTWTQG', 'Super Admin'], [
            $rows[0]['type_label'], $rows[0]['decree_number'], $rows[0]['effective_date'], $rows[0]['from'][0]['code'], $rows[0]['to'][0]['code'], $rows[0]['by'],
        ]);
    }

    public function test_split_merge_and_move_directorate(): void
    {
        // Pemekaran: JKTNDQG → JKTNDQG? tidak; asal nonaktif, dua tujuan baru
        $sales = $this->group('JKTNDQG');
        $this->change(['type' => 'split', 'from_ids' => [$sales->id], 'targets' => [['mode' => 'new', 'code' => 'JKTNSQG', 'name' => 'Sales Group']]])
            ->assertSessionHasErrors('targets');
        $this->change(['type' => 'split', 'from_ids' => [$sales->id], 'targets' => [
            ['mode' => 'new', 'code' => 'JKTNSQG', 'name' => 'Sales Group'],
            ['mode' => 'new', 'code' => 'JKTNTQG', 'name' => 'Distribution Group', 'directorate_id' => $this->directorate('DO')->id],
        ]])->assertRedirect();
        $this->assertSame('INACTIVE', $sales->fresh()->status);
        $this->assertSame(['DN', 'DO'], [$this->group('JKTNSQG')->directorate->code, $this->group('JKTNTQG')->directorate->code]);
        $this->assertEqualsCanonicalizing([$this->group('JKTNSQG')->id, $this->group('JKTNTQG')->id], Department::lineageMap()[$sales->id]['successors']);

        // Peleburan / penyatuan ke Group Divisi yang sudah ada
        $accounting = $this->group('JKTWAQG');
        $analysis = $this->group('JKTWLQG');
        $treasury = $this->group('JKTWFQG');
        $this->change(['type' => 'merge', 'from_ids' => [$accounting->id], 'targets' => [['mode' => 'existing', 'department_id' => $treasury->id]]])
            ->assertSessionHasErrors('from_ids');
        $this->change(['type' => 'merge', 'from_ids' => [$accounting->id, $analysis->id], 'targets' => [['mode' => 'existing', 'department_id' => $treasury->id]]])
            ->assertRedirect();
        $this->assertSame(['INACTIVE', 'INACTIVE', 'ACTIVE'], [$accounting->fresh()->status, $analysis->fresh()->status, $treasury->fresh()->status]);
        $this->assertEqualsCanonicalizing([$accounting->id, $analysis->id], Department::lineageMap()[$treasury->id]['predecessors']);

        // Asal harus aktif
        $this->change(['type' => 'deactivate', 'from_ids' => [$accounting->id]])->assertSessionHasErrors('from_ids');

        // Pindah direktorat: kode tetap, direktorat berubah, riwayat mencatat sebelum → sesudah
        $it = $this->group('JKTIXQG');
        $this->change(['type' => 'move', 'from_ids' => [$it->id], 'directorate_id' => $this->directorate('DI')->id])->assertSessionHasErrors('directorate_id');
        $this->change(['type' => 'move', 'from_ids' => [$it->id], 'directorate_id' => $this->directorate('DZ')->id])->assertRedirect();
        $it->refresh();
        $this->assertSame(['ACTIVE', 'DZ', 'JKTIXQG'], [$it->status, $it->directorate->code, $it->code]);
        $this->assertSame([['field' => 'Direktorat', 'before' => 'DI — Direktur Human Capital', 'after' => 'DZ — Direktur Utama']], $it->historyEntries()[0]['changes']);
        $this->assertSame('Pindah Direktorat', $it->historyEntries()[0]['action']);
    }

    public function test_deactivate_then_reactivate_same_code(): void
    {
        // JKTNNQG pindah ke induk perusahaan, lalu kembali ke anak perusahaan
        $network = $this->group('JKTNNQG');
        $this->change(['type' => 'deactivate', 'from_ids' => [$network->id], 'note' => 'Dipindah ke induk perusahaan.'])->assertRedirect();
        $this->assertSame('INACTIVE', $network->fresh()->status);
        $this->assertFalse(Department::options()->contains('id', $network->id));

        $this->change(['type' => 'reactivate', 'targets' => [['mode' => 'existing', 'department_id' => $this->group('JKTNGQG')->id]]])
            ->assertSessionHasErrors('targets.0.department_id'); // masih aktif

        $this->travelTo('2027-02-01 03:00:00');
        $this->change(['type' => 'reactivate', 'effective_date' => '2027-02-01', 'note' => 'Kembali ke anak perusahaan.',
            'directorate_id' => $this->directorate('DN')->id, 'targets' => [['mode' => 'existing', 'department_id' => $network->id]]])->assertRedirect();

        $network->refresh();
        $this->assertSame(['ACTIVE', '2027-02-01', null, 'DN'], [$network->status, $network->active_from->toDateString(), $network->active_until, $network->directorate->code]);
        $this->assertTrue(Department::options()->contains('id', $network->id));
        $this->assertSame(['Diaktifkan Kembali', 'Dihapus / Dinonaktifkan'], array_slice(array_column($network->historyEntries(), 'action'), 0, 2));
        $this->assertSame(2, GroupDivisionChange::count());
    }
}
