<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\AuditEngagement;
use App\Models\AuditPlan;
use App\Models\Department;
use App\Models\Finding;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AuditEngagement $engagement;

    private AuditPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        // Unggah, ubah, dan hapus dokumen hanya oleh Administrator
        $this->user = $this->admin(['first_name' => 'Sofyan', 'last_name' => 'Irawan']);
        $department = Department::create(['name' => 'Finance', 'code' => 'FIN']);
        $this->plan = AuditPlan::create([
            'nomor_pkpt' => 'AP-2026-001', 'title' => 'Finance Audit', 'type' => 'PKPT', 'division_id' => $department->id,
            'status' => 'Approved', 'fiscal_year' => 2026, 'created_by' => $this->user->id,
        ]);
        $spt = Spt::create([
            'nomor_surat' => 'CITILINK/JKTDZQG/ST-004/2026', 'perihal' => 'Finance Audit', 'tanggal_surat' => '2026-01-10', 'lokasi' => 'Tangerang',
            'department_id' => $department->id, 'penanggungjawab_id' => $this->user->id, 'audit_plan_id' => $this->plan->id,
            'menimbang' => '-', 'mengingat' => '-', 'memutuskan' => '-', 'status' => 'APPROVED', 'created_by' => $this->user->id,
        ]);
        $this->engagement = AuditEngagement::create([
            'title' => 'Finance Department Audit', 'department_id' => $department->id, 'spt_id' => $spt->id, 'audit_plan_id' => $this->plan->id,
            'lead_auditor_id' => $this->user->id, 'start_date' => '2026-01-16', 'end_date' => '2026-05-29', 'current_stage' => 'Audit Program',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Finance Audit Kertas Kerja Pemeriksaan - AP/AR Review',
            'category' => 'Audit Evidence',
            'audit_engagement_id' => $this->engagement->id,
            'version' => 'v1.0',
            'status' => 'Final',
            'document_date' => '2026-02-15',
            'file' => UploadedFile::fake()->create('ap-review.pdf', 120, 'application/pdf'),
        ];
    }

    public function test_index_combines_uploads_with_documents_from_other_modules(): void
    {
        WorkingPaper::create([
            'wp_code' => 'KKP-2026-001', 'audit_engagement_id' => $this->engagement->id, 'title' => 'Pengujian Pembayaran Vendor',
            'area' => 'Account Payable', 'prepared_date' => '2026-02-01', 'prepared_by' => $this->user->id, 'status' => 'Reviewed',
        ]);
        Finding::create([
            'audit_engagement_id' => $this->engagement->id, 'title' => 'Duplikasi Pembayaran', 'department_id' => $this->engagement->department_id,
            'severity' => 'HIGH', 'tanggapan_auditee' => 'Auditee setuju.', 'created_by' => $this->user->id,
        ]);
        $this->actingAs($this->user)->post(route('documents.store'), $this->payload());

        $response = $this->actingAs($this->user)->get(route('documents.index'));
        $response->assertOk()->assertSee('Upload Document')->assertSee('Search documents...')->assertSee('All Files')->assertSee('Recent Files')->assertSee('Starred')->assertSee('Trash');

        $docs = $response->viewData('documents')->keyBy('category');
        $this->assertSame('AP-2026-001', $docs['Annual Audit']['related']);
        $this->assertSame('AE-2026-001', $docs['Surat Tugas']['related']);
        $this->assertSame(route('spt.pdf', Spt::first()), $docs['Surat Tugas']['download']);
        $this->assertSame('Reviewed', $docs['Kertas Kerja Pemeriksaan']['status']);
        $this->assertSame('Draft', $docs['Draft Report']['status']);
        $this->assertSame('Tanggapan Manajemen — Duplikasi Pembayaran', $docs['Management Response']['title']);
        $this->assertSame(['DOC-2026-001', 'AE-2026-001', 'Sofyan Irawan', 'v1.0', 'Final', 'PDF'],
            [$docs['Audit Evidence']['code'], $docs['Audit Evidence']['related'], $docs['Audit Evidence']['by'], $docs['Audit Evidence']['version'], $docs['Audit Evidence']['status'], $docs['Audit Evidence']['file']]);
        $this->assertSame(1, $response->viewData('categoryCounts')['Kertas Kerja Pemeriksaan']);
    }

    public function test_upload_validates_links_and_stores_file(): void
    {
        $this->actingAs($this->user)->get(route('documents.create'))->assertOk()->assertSee('Upload Document')->assertSee('Follow Up Evidence');

        $this->actingAs($this->user)->post(route('documents.store'), $this->payload(['audit_engagement_id' => null, 'file' => UploadedFile::fake()->create('x.exe', 5)]))
            ->assertSessionHasErrors(['audit_engagement_id', 'file']);
        $this->actingAs($this->user)->post(route('documents.store'), $this->payload(['category' => 'Follow Up Evidence']))
            ->assertSessionHasErrors('recommendation_id');

        $this->actingAs($this->user)->post(route('documents.store'), $this->payload())->assertRedirect();
        $document = AuditDocument::sole();
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame('ap-review.pdf', $document->file_name);

        $this->actingAs($this->user)->get(route('documents.show', $document))->assertOk()->assertSee('DOC-2026-001')->assertSee('Riwayat Versi');
        $this->actingAs($this->user)->get(route('documents.download', $document))->assertOk()->assertDownload('ap-review.pdf');
        $this->actingAs($this->user)->get(route('documents.preview', $document))->assertOk();
    }

    public function test_new_version_supersedes_previous_and_delete_restores_it(): void
    {
        $this->actingAs($this->user)->post(route('documents.store'), $this->payload());
        $first = AuditDocument::sole();

        $this->actingAs($this->user)->get(route('documents.create', ['replaces' => $first->id]))->assertOk()->assertSee('Upload Versi Baru')->assertSee('v1.1', false);
        $this->actingAs($this->user)->post(route('documents.store'), $this->payload(['version' => 'v1.1', 'replaces_id' => $first->id]));

        $second = AuditDocument::latest('id')->first();
        $this->assertNotNull($first->fresh()->superseded_at);
        $this->assertSame($first->id, $second->replaces_id);
        $this->assertSame(['v1.1'], collect($this->actingAs($this->user)->get(route('documents.index'))->viewData('documents'))
            ->where('source', 'Upload')->pluck('version')->all());

        $other = User::factory()->create();
        $this->actingAs($other)->delete(route('documents.destroy', $second))->assertForbidden();
        // Semua user boleh membuat & mengunggah; mengganti versi milik orang lain tidak
        $this->actingAs($other)->get(route('documents.create'))->assertOk();
        $this->actingAs($other)->get(route('documents.create', ['replaces' => $second->id]))->assertForbidden();
        $this->actingAs($this->user)->delete(route('documents.destroy', $second))->assertRedirect(route('documents.index'));
        $this->assertNull($first->fresh()->superseded_at);
    }

    public function test_follow_up_evidence_appears_on_recommendation(): void
    {
        $finding = Finding::create([
            'audit_engagement_id' => $this->engagement->id, 'title' => 'Duplikasi Pembayaran', 'department_id' => $this->engagement->department_id,
            'severity' => 'HIGH', 'rekomendasi' => 'Aktifkan kontrol.', 'created_by' => $this->user->id,
        ]);
        $recommendation = Recommendation::createFromFinding($finding);

        $this->actingAs($this->user)->get(route('documents.create', ['category' => 'Follow Up Evidence', 'recommendation' => $recommendation->id]))->assertOk();
        $this->actingAs($this->user)->post(route('documents.store'), $this->payload([
            'title' => 'Screenshot kontrol ERP aktif', 'category' => 'Follow Up Evidence', 'recommendation_id' => $recommendation->id,
        ]));

        $this->actingAs($this->user)->get(route('recommendations.show', $recommendation))
            ->assertOk()->assertSee('Bukti Tindak Lanjut')->assertSee('Screenshot kontrol ERP aktif');
        $this->actingAs($this->user)->get(route('findings.show', $finding))->assertOk()->assertSee('Dokumen Terkait');
    }
}
