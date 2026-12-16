<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Notifications\AuditActivity;
use App\Support\AuditAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Audit Program, KKP, DTS, dan Laporan Audit hanya tampil & dapat dibuka oleh nama yang ada di SPT-nya dan Super Admin. */
class AuditAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $team;

    /** @var array<string, User> user yang namanya tidak ada di SPT */
    private array $outsiders;

    private Spt $spt;

    private AuditEngagement $engagement;

    private AuditProcedure $procedure;

    private WorkingPaper $paper;

    private Finding $finding;

    private Lhp $lhp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->team = collect(['pj', 'penyelia', 'ketua', 'anggota'])->mapWithKeys(fn ($role) => [$role => User::factory()->create()])->all();
        $this->outsiders = ['user' => User::factory()->create(), 'administrator' => $this->admin(), 'penanggungjawab lain' => $this->penanggungjawab()];

        [$this->spt, $this->engagement, $this->procedure, $this->paper, $this->finding, $this->lhp] = $this->audit('RAHASIA', $this->team);
    }

    /** Satu audit lengkap: SPT, engagement, Audit Program, KKP, DTS, dan Laporan. */
    private function audit(string $name, array $team): array
    {
        $department = Department::firstOrCreate(['code' => 'FIN'], ['name' => 'Finance']);
        $spt = Spt::create([
            'nomor_surat' => "CITILINK/{$name}/2026", 'perihal' => "Audit {$name}", 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang', 'department_id' => $department->id,
            'penanggungjawab_id' => $team['pj']->id, 'penyelia_id' => $team['penyelia']->id, 'ketua_tim_id' => $team['ketua']->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED', 'created_by' => $this->outsiders['user']->id,
        ]);
        $spt->anggotaTim()->attach($team['anggota']->id);
        $engagement = AuditEngagement::create([
            'title' => "Engagement {$name}", 'department_id' => $department->id, 'spt_id' => $spt->id, 'lead_auditor_id' => $team['ketua']->id,
            'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'DTS',
        ]);
        $procedure = new AuditProcedure(['audit_engagement_id' => $engagement->id, 'area' => "Sasaran {$name}", 'objective' => 'x', 'method' => 'Observation', 'sample_type' => 'Population', 'auditor_id' => $team['anggota']->id]);
        $procedure->setRelation('engagement', $engagement);
        $procedure->save();
        $paper = $this->kkp($engagement, 'KKP-'.$name);
        $finding = $this->kkpFinding($engagement, ['title' => "Temuan {$name}", 'severity' => 'HIGH', 'status' => 'DTS_ISSUED', 'target_selesai' => '2026-02-01', 'rekomendasi' => 'Perbaiki.']);
        $lhp = Lhp::create(['nomor_lhp' => "LHP-{$name}", 'tanggal_lhp' => '2026-06-01', 'spt_id' => $spt->id, 'judul_lhp' => "Laporan {$name}", 'status' => 'DRAFT', 'created_by' => $this->outsiders['user']->id]);

        return [$spt, $engagement, $procedure, $paper, $finding, $lhp];
    }

    public function test_lists_show_only_documents_of_spts_that_name_the_user(): void
    {
        $rows = fn (User $user, string $route) => collect($this->actingAs($user)->get(route($route))->assertOk()->viewData($route === 'lhps.index' ? 'lhps' : 'rows'))->count();
        $menus = ['audit-programs.index', 'working-papers.index', 'findings.index', 'findings.bank', 'lhps.index'];

        // Audit kedua dengan tim lain: masing-masing tim hanya melihat auditnya
        $second = collect($this->team)->map(fn () => User::factory()->create())->all();
        $this->audit('KEDUA', $second);
        foreach ($menus as $menu) {
            foreach ([...$this->team, ...array_values($second)] as $role => $user) {
                $this->assertSame(1, $rows($user, $menu), "{$menu} {$role}");
            }
            foreach ($this->outsiders as $label => $user) {
                $this->assertSame(0, $rows($user, $menu), "{$menu} {$label}"); // termasuk pembuat SPT & Administrator
            }
            $this->assertSame(2, $rows($this->superAdmin(), $menu), "{$menu} Super Admin");
        }
        $this->actingAs($this->team['anggota'])->get(route('audit-programs.index'))->assertSee('RAHASIA')->assertDontSee('KEDUA');

        // Tidak lagi di SPT = langsung tidak melihat
        $this->spt->anggotaTim()->detach($this->team['anggota']->id);
        $this->assertSame(0, $rows($this->team['anggota'], 'audit-programs.index'));
        $this->actingAs($this->team['anggota'])->get(route('audit-programs.show', $this->procedure))->assertForbidden()->assertSee('hanya dapat dibuka oleh nama yang ada di SPT-nya');
    }

    public function test_every_route_of_a_document_is_closed_for_names_outside_the_spt(): void
    {
        $values = [
            'audit_program' => $this->procedure->id, 'auditProgram' => $this->procedure->id, 'working_paper' => $this->paper->id, 'workingPaper' => $this->paper->id,
            'finding' => $this->finding->id, 'lhp' => $this->lhp->id,
        ];
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $bound = array_intersect_key($values, array_flip($route->parameterNames()));
            // Follow Up (MTL) tetap terbuka bagi semua user
            if ($bound === [] || str_starts_with((string) $route->getName(), 'tindak-lanjut.')) {
                continue;
            }
            $url = route($route->getName(), $bound + array_fill_keys($route->parameterNames(), 1));
            $method = collect($route->methods())->reject(fn ($name) => $name === 'HEAD')->first();
            foreach ($this->outsiders as $label => $user) {
                $status = $this->actingAs($user)->json($method, $url)->getStatusCode();
                // 404: sub-data contoh (komentar, lampiran) tidak ada; yang penting tidak pernah terbuka
                $this->assertContains($status, [403, 404], "{$method} {$route->getName()} [{$label}]: {$status}");
                $checked++;
            }
        }
        $this->assertGreaterThan(100, $checked);

        foreach ([...array_values($this->team), $this->superAdmin()] as $user) {
            foreach ([['audit-programs', $this->procedure], ['working-papers', $this->paper], ['findings', $this->finding], ['lhps', $this->lhp]] as [$name, $model]) {
                $this->actingAs($user)->get(route("{$name}.show", $model))->assertOk();
                $this->actingAs($user)->get(route("{$name}.print", $model))->assertOk();
            }
        }
    }

    public function test_search_documents_reports_and_dashboard_do_not_leak_titles(): void
    {
        // Bukti & lampiran dokumen audit di menu Documents
        $attachment = AuditDocument::storeContents('a,b', 'csv', ['title' => 'Lampiran RAHASIA', 'file_name' => 'lampiran.csv', 'category' => 'Audit Evidence',
            'audit_engagement_id' => $this->engagement->id, 'audit_procedure_id' => $this->procedure->id, 'uploaded_by' => $this->outsiders['user']->id]);
        $report = AuditDocument::storeContents('a,b', 'csv', ['title' => 'Draf RAHASIA', 'file_name' => 'draf.csv', 'category' => 'Final Report', 'audit_engagement_id' => $this->engagement->id, 'uploaded_by' => $this->team['ketua']->id]);
        $general = AuditDocument::storeContents('a,b', 'csv', ['title' => 'Umum', 'file_name' => 'umum.csv', 'uploaded_by' => $this->team['ketua']->id]);

        $leaks = function (User $user) {
            $groups = collect($this->actingAs($user)->getJson(route('search', ['q' => 'RAHASIA']))->json('groups'))->pluck('key')
                ->intersect(['pka', 'wp', 'finding', 'lhp', 'document'])->sort()->values()->all();
            $sources = collect($this->actingAs($user)->get(route('documents.index'))->viewData('documents'))
                ->whereIn('source', ['Kertas Kerja Pemeriksaan', 'Daftar Temuan Sementara', 'Reports (LHP)'])->count();
            $reports = collect(['findings', 'high-risk', 'overdue'])->sum(fn ($key) => count($this->actingAs($user)->get(route('reports.show', [$key, 'year' => 2026]))->viewData('report')['sections'][0]['rows']));
            // Dashboard: daftar overdue & angka temuan hanya dari SPT user
            $dashboard = $this->actingAs($user)->get(route('dashboard'));
            $overdue = [$dashboard->viewData('overdueList')->count(), $dashboard->viewData('totalFindings')];

            return [$groups, $sources, $reports, $overdue];
        };
        $this->travelTo('2026-06-15 09:00:00');
        foreach ($this->outsiders as $label => $user) {
            $this->assertSame([[], 0, 0, [0, 0]], $leaks($user), $label);
            $this->actingAs($user)->get(route('documents.open', $report))->assertForbidden();
            $this->actingAs($user)->get(route('documents.download', $attachment))->assertForbidden();
            $this->actingAs($user)->get(route('documents.open', $general))->assertOk();
            $this->actingAs($user)->postJson(route('documents.trash'), ['ids' => [$report->id]])->assertNotFound();
            // Form unggah tidak memuat judul temuan audit lain
            $this->actingAs($user)->get(route('documents.create'))->assertOk()->assertDontSee('Temuan RAHASIA');
            $this->actingAs($user)->get(route('audit-engagements.show', $this->engagement))->assertOk()->assertDontSee('Buka Audit Program')->assertDontSee('Buka Laporan Audit');
            $this->actingAs($user)->get(route('spt.show', $this->spt))->assertOk()->assertDontSee('Audit Program (1)');
        }
        foreach ([$this->team['anggota'], $this->superAdmin()] as $user) {
            [$groups, $sources, $reports, $overdue] = $leaks($user);
            $this->assertSame(['document', 'finding', 'lhp', 'pka', 'wp'], $groups);
            $this->assertSame([3, 3, [1, 1]], [$sources, $reports, $overdue]);
            $this->actingAs($user)->get(route('documents.open', $report))->assertOk();
            $this->actingAs($user)->get(route('documents.download', $attachment))->assertOk();
        }
        // Pengunggah tetap melihat unggahannya sendiri, kecuali lampiran modul
        $this->spt->update(['ketua_tim_id' => $this->team['pj']->id]);
        $this->assertTrue($report->isVisibleTo($this->team['ketua']));
        $this->assertFalse($attachment->isVisibleTo($this->outsiders['user']));
    }

    public function test_follow_up_and_recommendations_stay_open_without_links_to_the_documents(): void
    {
        $this->actingAs($this->outsiders['user'])->get(route('tindak-lanjut.index'))->assertOk()->assertSee('Temuan RAHASIA')
            ->assertDontSee(route('findings.show', $this->finding));
        $this->actingAs($this->team['anggota'])->get(route('tindak-lanjut.index'))->assertSee(route('findings.show', $this->finding));
        $this->actingAs($this->outsiders['user'])->get(route('recommendations.index'))->assertOk();
        $this->actingAs($this->outsiders['user'])->get(route('batls.index'))->assertOk();
    }

    public function test_notifications_are_not_sent_to_or_readable_by_names_outside_the_spt(): void
    {
        $url = route('findings.show', $this->finding);
        (new AuditActivity('finding', 'Temuan RAHASIA', 'isi', $url))->sendTo($this->team['anggota'], ...array_values($this->outsiders));
        $this->assertSame(1, $this->team['anggota']->notifications()->count());
        $this->assertSame([0, 0, 0], collect($this->outsiders)->map(fn (User $user) => $user->notifications()->count())->values()->all());
        $this->actingAs($this->team['anggota'])->getJson(route('notifications.feed'))->assertSee('Temuan RAHASIA');

        // Dikeluarkan dari SPT: notifikasi lama disamarkan
        $this->spt->anggotaTim()->detach($this->team['anggota']->id);
        $this->actingAs($this->team['anggota'])->getJson(route('notifications.feed'))->assertDontSee('Temuan RAHASIA')->assertSee('Dokumen audit terbatas');
        $this->actingAs($this->team['anggota'])->get(route('notifications.index'))->assertOk()->assertDontSee('Temuan RAHASIA');
        // Notifikasi lain (mis. SPT) tetap dikirim & terbaca
        (new AuditActivity('spt', 'SPT disetujui', 'isi', route('spt.show', $this->spt)))->sendTo($this->outsiders['user']);
        $this->actingAs($this->outsiders['user'])->getJson(route('notifications.feed'))->assertSee('SPT disetujui');
    }

    public function test_report_images_and_engagements_without_spt(): void
    {
        Storage::disk(Lhp::IMAGE_DISK)->put(Lhp::IMAGE_DIR.'/gambar.png', 'isi');
        $image = route('lhps.images.show', 'gambar.png');
        $this->actingAs($this->outsiders['user'])->get($image)->assertOk(); // belum dimuat Laporan mana pun
        $this->lhp->update(['kesimpulan' => '<p><img src="/lhp-images/gambar.png"></p>']);
        $this->actingAs($this->outsiders['user'])->get($image)->assertForbidden();
        $this->actingAs($this->team['anggota'])->get($image)->assertOk();

        // Engagement lama tanpa SPT: hanya Lead Auditor-nya
        $this->engagement->update(['spt_id' => null]);
        $this->assertSame([true, false, false], [
            $this->procedure->fresh()->isVisibleTo($this->team['ketua']), $this->procedure->fresh()->isVisibleTo($this->team['pj']), AuditAccess::canOpenEngagement(null, $this->team['ketua']),
        ]);
    }

    public function test_review_pages_have_back_button_left_of_actions(): void
    {
        $pages = [
            [route('audit-programs.show', $this->procedure), route('audit-programs.index', ['engagement' => $this->engagement->id]), 'Cetak Audit Program'],
            [route('working-papers.show', $this->paper), route('working-papers.index', ['engagement' => $this->engagement->id]), 'Cetak KKP'],
            [route('findings.show', $this->finding), route('findings.index'), 'Cetak Temuan'],
            [route('findings.show', [$this->finding, 'scope' => 'dts']), route('findings.index'), 'Cetak DTS'],
            [route('lhps.show', $this->lhp), route('lhps.index'), 'Cetak / Save LHP PDF'],
        ];
        foreach ($pages as [$url, $back, $print]) {
            $this->actingAs($this->team['penyelia'])->get($url)->assertOk()
                ->assertSeeInOrder(['data-rvw-back', 'Kembali', $print], false)
                ->assertSee('<a href="'.e($back).'" class="rvw-btn" data-rvw-back>', false);
        }
    }
}
