<?php

namespace Tests\Feature;

use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_citilink_units_are_available_in_official_order(): void
    {
        $units = Department::ordered()->where('sort_order', '<', 999)->get();

        $this->assertCount(32, $units);
        $this->assertSame(['JKTDZQG', 'President & CEO'], [$units[0]->code, $units[0]->position]);
        $this->assertSame(['JKTWRQG', 'Enterprise Risk Management Group Head'], [$units[31]->code, $units[31]->position]);

        $audit = Department::where('code', 'JKTDAQG')->first();
        $this->assertSame('Internal Audit Group', $audit->name);
        $this->assertSame('Internal Audit Group (JKTDAQG)', $audit->label);
        $this->assertSame('Soft Copy', $audit->manual_type);

        $this->actingAs(User::factory()->create())->get(route('departments.index'))
            ->assertOk()->assertSee('JKTDAQG')->assertSee('Internal Audit Group Head')->assertSee('Manual Type')->assertDontSee('Tambah Group Divisi');
    }

    public function test_create_update_and_delete_protection(): void
    {
        // Tambah, ubah, hapus divisi hanya di backend oleh Super Admin (Administrator pun tidak)
        foreach ([User::factory()->create(), $this->admin()] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)->get(route('backend.departments.create'))->assertForbidden();
            $this->actingAs($nonSuperAdmin)->post(route('backend.departments.store'), ['code' => 'JKTABQG', 'name' => 'X', 'position' => 'Y', 'manual_type' => 'Soft Copy'])->assertForbidden();
            $this->actingAs($nonSuperAdmin)->get(route('departments.index'))->assertOk()->assertDontSee('Tambah Group Divisi');
        }

        $user = $this->superAdmin();
        $this->actingAs($user)->get(route('backend.departments.index'))->assertOk()->assertSee('Tambah Group Divisi')->assertSee('Manajemen Group Divisi');

        $this->actingAs($user)->post(route('backend.departments.store'), ['code' => 'JKTDAQG', 'name' => 'X', 'position' => 'Y', 'manual_type' => 'Soft Copy'])
            ->assertSessionHasErrors('code');

        $this->actingAs($user)->post(route('backend.departments.store'), [
            'code' => 'jktxyqg', 'name' => 'Digital Transformation Group', 'position' => 'Digital Transformation Group Head',
            'manual_type' => 'Hard Copy', 'sort_order' => 33,
        ])->assertRedirect(route('backend.departments.index'));
        $unit = Department::where('code', 'JKTXYQG')->firstOrFail();
        $this->assertSame(33, $unit->sort_order);

        $this->actingAs($user)->put(route('backend.departments.update', $unit), [
            'code' => 'JKTXYQG', 'name' => 'Digital Group', 'position' => 'Digital Group Head', 'manual_type' => 'Soft Copy',
            'catatan' => 'Penyesuaian nama sesuai struktur organisasi baru.',
        ])->assertRedirect();
        $this->assertSame('Digital Group', $unit->fresh()->name);

        // Unit yang dipakai modul audit tidak dapat dihapus
        AuditPlan::create(['nomor_pkpt' => 'AP-2026-009', 'title' => 'Audit Digital', 'type' => 'PKPT', 'division_id' => $unit->id, 'status' => 'Planned', 'fiscal_year' => 2026]);
        $this->actingAs($user)->delete(route('backend.departments.destroy', $unit))->assertSessionHas('error');
        $this->assertNotNull($unit->fresh());

        AuditPlan::query()->delete();
        $this->actingAs($user)->delete(route('backend.departments.destroy', $unit))->assertSessionHas('success');
        $this->assertSoftDeleted($unit);
    }

    public function test_edit_requires_note_and_records_who_when_and_what_changed(): void
    {
        $this->travelTo('2026-10-26 07:30:00'); // UTC = 14:30 WIB
        $superAdmin = $this->superAdmin(['first_name' => 'Super', 'last_name' => 'Admin']);
        // Group Divisi aktif di bawah DZ (contoh ganti kode koreksi)
        $unit = Department::where('code', 'JKTDBQG')->firstOrFail();
        $payload = ['code' => 'JKTDPQG', 'name' => $unit->name, 'position' => $unit->position, 'manual_type' => $unit->manual_type,
            'sort_order' => $unit->sort_order, 'directorate_id' => $unit->directorate_id];

        // Form edit memuat Catatan Perubahan (wajib) dan Riwayat Perubahan
        $this->actingAs($superAdmin)->get(route('backend.departments.edit', $unit))->assertOk()
            ->assertSee('name="catatan"', false)->assertSee('Catatan Perubahan')->assertSee('Riwayat Perubahan')
            ->assertSee('Belum ada riwayat perubahan.');
        // Form tambah tidak memerlukan catatan
        $this->actingAs($superAdmin)->get(route('backend.departments.create'))->assertOk()->assertDontSee('name="catatan"', false);

        // Catatan wajib; tanpa catatan data tidak berubah
        $this->actingAs($superAdmin)->put(route('backend.departments.update', $unit), $payload)->assertSessionHasErrors('catatan');
        $this->actingAs($superAdmin)->put(route('backend.departments.update', $unit), ['catatan' => '   '] + $payload)->assertSessionHasErrors('catatan');
        $this->assertSame('JKTDBQG', $unit->fresh()->code);

        // Simpan tanpa perubahan data ditolak (riwayat hanya untuk perubahan nyata)
        $this->actingAs($superAdmin)->put(route('backend.departments.update', $unit), ['code' => 'JKTDBQG', 'catatan' => 'Tidak ada'] + $payload)
            ->assertSessionHasErrors('form');
        $this->assertSame(0, $unit->auditLogs()->count());

        // Ubah kode: tercatat siapa, kapan (WIB), sebelum → sesudah, dan catatannya
        $this->actingAs($superAdmin)->put(route('backend.departments.update', $unit), ['catatan' => 'Perubahan kode sesuai SK Direksi.'] + $payload)
            ->assertRedirect(route('backend.departments.index'));
        $this->assertSame('JKTDPQG', $unit->fresh()->code);

        $this->assertSame([[
            'action' => 'Diubah',
            'user' => 'Super Admin',
            'at' => '26 Okt 2026, 14:30 WIB',
            'changes' => [['field' => 'Code', 'before' => 'JKTDBQG', 'after' => 'JKTDPQG']],
            'note' => 'Perubahan kode sesuai SK Direksi.',
            'meta' => null,
        ]], $unit->fresh()->historyEntries());

        // Perubahan berikutnya tampil paling atas; hanya field yang berubah yang dicatat
        $this->travelTo('2026-10-27 02:00:00');
        $this->actingAs($superAdmin)->put(route('backend.departments.update', $unit), ['position' => 'Strategy Group Head', 'description' => 'Strategi korporat', 'catatan' => 'Penyesuaian jabatan.'] + $payload)
            ->assertRedirect();
        $history = $unit->fresh()->historyEntries();
        $this->assertSame(['27 Okt 2026, 09:00 WIB', '26 Okt 2026, 14:30 WIB'], array_column($history, 'at'));
        $this->assertSame([
            ['field' => 'Position (Pejabat)', 'before' => 'Corporate Strategy Group Head', 'after' => 'Strategy Group Head'],
            ['field' => 'Keterangan', 'before' => null, 'after' => 'Strategi korporat'],
        ], $history[0]['changes']);

        // Halaman edit menampilkan riwayat
        $this->actingAs($superAdmin)->get(route('backend.departments.edit', $unit))->assertOk()
            ->assertSeeInOrder(['Riwayat Perubahan', 'Diubah', 'Super Admin', '27 Okt 2026, 09:00 WIB', 'Penyesuaian jabatan.', 'JKTDBQG', 'JKTDPQG', 'Perubahan kode sesuai SK Direksi.']);

        // Daftar divisi: tombol View (semua user) membuka panel detail berisi riwayat; Edit hanya Super Admin
        $viewer = User::factory()->create();
        $response = $this->actingAs($viewer)->get(route('departments.index'))->assertOk()
            ->assertSee('Detail Group Divisi')->assertSee('Riwayat Perubahan')->assertSee('@click="show(row)"', false)->assertDontSee('Edit Group Divisi');
        $row = collect($response->viewData('rows'))->firstWhere('id', $unit->id);
        $this->assertSame(['JKTDPQG', 2, 'Super Admin'], [$row['code'], count($row['history']), $row['history'][1]['user']]);
        $this->actingAs($superAdmin)->get(route('backend.departments.index'))->assertOk()->assertSee('Edit Group Divisi');

        // Tambah & hapus juga tercatat
        $this->actingAs($superAdmin)->post(route('backend.departments.store'), ['code' => 'JKTXYQG', 'name' => 'Digital Group', 'position' => 'Digital Group Head', 'manual_type' => 'Soft Copy'])
            ->assertRedirect();
        $new = Department::where('code', 'JKTXYQG')->firstOrFail();
        $this->assertSame(['Dibuat', null, 'JKTXYQG'], [$new->historyEntries()[0]['action'], $new->historyEntries()[0]['note'], collect($new->historyEntries()[0]['changes'])->firstWhere('field', 'Code')['after']]);
        $this->actingAs($superAdmin)->delete(route('backend.departments.destroy', $new))->assertSessionHas('success');
        $this->assertSame(['Dihapus', 'Dibuat'], array_column($new->fresh()->historyEntries(), 'action'));

        // Administrator & user biasa tidak dapat mengubah
        $this->actingAs($this->admin())->put(route('backend.departments.update', $unit), ['catatan' => 'x', 'code' => 'JKTZZQG'] + $payload)->assertForbidden();
    }

    public function test_unit_position_becomes_default_pic(): void
    {
        $unit = Department::where('code', 'JKTWAQG')->firstOrFail();
        $finding = Finding::create(['title' => 'Selisih jurnal', 'department_id' => $unit->id, 'severity' => 'HIGH', 'rekomendasi' => 'Rekonsiliasi bulanan.']);

        $this->assertSame('Accounting Group Head', Recommendation::createFromFinding($finding)->pic);
    }
}
