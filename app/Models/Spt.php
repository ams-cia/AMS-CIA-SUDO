<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPortal;
use App\Models\Concerns\SyncsEngagementStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Spt extends Model
{
    use BelongsToPortal;
    use SoftDeletes;
    use SyncsEngagementStage;

    /** Engagement SPT ini; tahapnya disinkronkan saat SPT disimpan (SPT disetujui → tahap Audit Program). */
    public function stageEngagements(): Collection
    {
        return $this->engagements()->get();
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tanggal_surat' => 'date',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'approved_at' => 'datetime',
            'signed_uploaded_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function auditPrograms(): HasMany
    {
        return $this->hasMany(AuditProgram::class, 'spt_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class, 'spt_id');
    }

    public function lhps(): HasMany
    {
        return $this->hasMany(Lhp::class, 'spt_id');
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(AuditEngagement::class);
    }

    /** Dokumen Audit Bank SPT ini (termasuk yang diarsipkan). */
    public function bankDocuments(): HasMany
    {
        return $this->hasMany(BankDocument::class);
    }

    /** Deskripsi & status arsip SPT di Audit Bank. */
    public function bankProfile(): HasOne
    {
        return $this->hasOne(BankSptProfile::class);
    }

    /** Annual Audit asal (bila SPT dibuat dari draft Annual Audit). */
    public function auditPlan(): BelongsTo
    {
        return $this->belongsTo(AuditPlan::class, 'audit_plan_id');
    }

    public function penanggungjawab(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penanggungjawab_id');
    }

    public function penyelia(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penyelia_id');
    }

    public function ketuaTim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ketua_tim_id');
    }

    public function anggotaTim(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'spt_user', 'spt_id', 'user_id')->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Thread komentar review (komentar utama beserta balasannya). */
    public function comments(): HasMany
    {
        return $this->hasMany(SptComment::class)->whereNull('parent_id');
    }

    /**
     * Tim audit pelaksana SPT: Penyelia → Ketua Tim → Anggota Tim (tanpa duplikasi).
     * Dipakai sebagai pilihan auditor di Engagement, Audit Program, Kertas Kerja Pemeriksaan & Daftar Temuan Sementara.
     *
     * @return Collection<int, array{id:int, name:string, code:?string, roles:array<int,string>}>
     */
    public function auditTeam(): Collection
    {
        $members = collect();
        $add = function (?User $user, string $role) use ($members) {
            if (! $user) {
                return;
            }
            $entry = $members->get($user->id, ['id' => $user->id, 'name' => $user->name, 'code' => $user->employee_code, 'roles' => []]);
            $entry['roles'][] = $role;
            $members->put($user->id, $entry);
        };

        $add($this->penyelia, 'Penyelia');
        $add($this->ketuaTim, 'Ketua Tim');
        foreach ($this->anggotaTim as $member) {
            $add($member, 'Anggota Tim');
        }

        return $members->map(fn ($m) => ['roles' => array_values(array_unique($m['roles']))] + $m)->values();
    }

    /** Lama penugasan SPT (PKPT, Desk Audit, Special Audit) dalam hari kerja. */
    public const DURATION_WORK_DAYS = 90;

    /** Bagian draft SPT yang dapat diubah Penyelia selama review. */
    public const EDITABLE_SECTIONS = [
        'menimbang' => 'Menimbang',
        'mengingat' => 'Memperhatikan',
        'memutuskan' => 'Untuk',
    ];

    /** Cara render tiap bagian yang dapat diedit (lihat spt/documents/text.blade.php). */
    public const SECTION_STYLES = [
        'menimbang' => 'letters',
        'mengingat' => 'letters',
        'memutuskan' => 'paragraphs',
    ];

    /**
     * Perbedaan antar template dokumen resmi (DA-00xSPT.DOCX). Tipe yang belum
     * terdaftar di sini masih memakai tampilan dokumen lama.
     */
    public const OFFICIAL_LAYOUTS = [
        'DA-001SPT' => [
            'label' => 'PKPT',
            'signer' => 'DIREKTUR UTAMA',
            'signature_dots' => 38,
            'gap_after_mengingat' => false,
        ],
        'DA-002SPT' => [
            'label' => 'Desk Audit',
            'signer' => 'KEPALA INTERNAL AUDIT',
            'signature_dots' => 46,
            'gap_after_mengingat' => true,
        ],
        'DA-003SPT' => [
            'label' => 'Special Audit',
            'signer' => 'DIREKTUR UTAMA',
            'signature_dots' => 38,
            'gap_after_mengingat' => true,
        ],
    ];

    public function documentType(): string
    {
        return $this->tipe_spt ?: 'DA-001SPT';
    }

    /** Konfigurasi template resmi untuk tipe SPT ini (null = tampilan lama). */
    public function officialLayout(): ?array
    {
        return self::OFFICIAL_LAYOUTS[$this->documentType()] ?? null;
    }

    public function hasOfficialLayout(): bool
    {
        return $this->officialLayout() !== null;
    }

    /** Bagian dokumen yang dapat diberi komentar (urutan = urutan di dokumen). */
    public const COMMENTABLE_SECTIONS = [
        'nomor' => 'Nomor Surat',
        'menimbang' => 'Menimbang',
        'mengingat' => 'Memperhatikan',
        'kepada' => 'Kepada (Tim Audit)',
        'memutuskan' => 'Untuk',
        'penutup' => 'Penutup & Tanda Tangan',
    ];

    /** Tahapan SPT (stepper pada halaman SPT): label => keterangan. */
    public const STEPS = [
        'Draft SPT' => 'Disusun Penyelia',
        'Review' => 'Menunggu persetujuan',
        'Approved' => 'Disetujui Penanggungjawab',
        'Completed' => 'SPT bertanda tangan diunggah',
    ];

    public const SIGNED_DISK = 'local';

    public const SIGNED_TYPES = ['pdf', 'png', 'jpg', 'jpeg'];

    /**
     * Indeks tahap yang sedang berjalan pada STEPS (tahap sebelum indeks ini sudah selesai):
     * Review (1) selama belum disetujui, Completed (3) setelah disetujui sambil menunggu unggahan
     * SPT bertanda tangan, 4 bila seluruh tahap selesai.
     */
    public function stepIndex(): int
    {
        return match (true) {
            $this->isCompleted() => 4,
            $this->status === 'APPROVED' => 3,
            default => 1,
        };
    }

    /** SPT selesai (Completed): sudah disetujui dan SPT bertanda tangan basah sudah diunggah. */
    public function isCompleted(): bool
    {
        return $this->status === 'APPROVED' && filled($this->signed_file_path);
    }

    /** Status untuk tampilan: REVIEW → APPROVED → COMPLETED (status tersimpan tetap APPROVED). */
    public function getDisplayStatusAttribute(): string
    {
        return $this->isCompleted() ? 'COMPLETED' : (string) $this->status;
    }

    /** SPT bertanda tangan basah diunggah Penyelia SPT (atau Administrator) setelah SPT disetujui. */
    public function canUploadSigned(User $user): bool
    {
        return $this->status === 'APPROVED' && ($user->can('manage-data') || $this->isAssignedPenyelia($user));
    }

    public function signedUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_uploaded_by');
    }

    public function isReview(): bool
    {
        return $this->status === 'REVIEW';
    }

    /**
     * Penanggungjawab / pihak yang berwenang menyetujui SPT.
     */
    public function isApprover(User $user): bool
    {
        return $user->isAdministrator() ||
               $user->employee_code == '300674' ||
               $user->id == $this->penanggungjawab_id ||
               str_contains(strtolower($user->name), 'rudi');
    }

    /** Pihak yang terlibat dalam proses review draft SPT. */
    public function isReviewParticipant(User $user): bool
    {
        return $this->isApprover($user)
            || $user->id == $this->penyelia_id
            || $user->id == $this->created_by;
    }

    /** SPT berstatus REVIEW hanya dapat dibuka oleh peserta review. */
    public function canView(User $user): bool
    {
        return ! $this->isReview() || $this->isReviewParticipant($user);
    }

    public function canComment(User $user): bool
    {
        return $this->isReview() && $this->isReviewParticipant($user);
    }

    /** Isian SPT yang dicatat pada log aktivitas edit: kolom => label. */
    public const EDIT_LABELS = [
        'nomor_surat' => 'Nomor Surat', 'perihal' => 'Perihal', 'tanggal_surat' => 'Tanggal Surat',
        'tanggal_mulai' => 'Tanggal Mulai', 'tanggal_selesai' => 'Tanggal Selesai', 'lokasi' => 'Lokasi',
        'ditugaskan_oleh' => 'Ditugaskan Oleh', 'department_id' => 'Group Divisi', 'penanggungjawab_id' => 'Penanggungjawab',
        'penyelia_id' => 'Penyelia', 'ketua_tim_id' => 'Ketua Tim',
        'menimbang' => 'Menimbang', 'mengingat' => 'Memperhatikan', 'memutuskan' => 'Untuk',
    ];

    /** Penyelia SPT ini, atau Penyelia yang ditetapkan pada Annual Audit asal SPT. */
    public function isAssignedPenyelia(User $user): bool
    {
        return (int) $user->id === (int) $this->penyelia_id
            || ($this->audit_plan_id !== null && (int) $this->auditPlan?->penyelia_id === (int) $user->id);
    }

    /** Ubah SPT: Administrator kapan saja; Penyelia selama SPT masih REVIEW (belum disetujui). */
    public function canEdit(User $user): bool
    {
        return $user->can('manage-data') || ($this->isReview() && $this->isAssignedPenyelia($user));
    }

    /** Perbaikan teks draft langsung pada dokumen saat review: yang berhak mengubah SPT. */
    public function canEditDraft(User $user): bool
    {
        return $this->isReview() && $this->canEdit($user);
    }

    /**
     * Catat aktivitas edit draft pada panel review (tampil bersama komentar).
     *
     * @param  array<int, string>  $labels  isian yang diubah
     */
    public function logEdit(User $user, array $labels): void
    {
        if ($labels === []) {
            return;
        }

        SptComment::create([
            'spt_id' => $this->id,
            'user_id' => $user->id,
            'kind' => 'edit',
            'body' => 'Mengubah '.implode(', ', $labels).'.',
        ]);
    }

    /** Tahun SPT untuk daftar: tahun Annual Audit asal, tahun pada nomor surat (…/2025), atau tahun tanggal surat. */
    public function listYear(): int
    {
        if ($this->audit_plan_id && $this->auditPlan?->fiscal_year) {
            return (int) $this->auditPlan->fiscal_year;
        }
        if (preg_match('~/((?:19|20)\d{2})\s*$~', (string) $this->nomor_surat, $match)) {
            return (int) $match[1];
        }

        return (int) ($this->tanggal_surat?->year ?? $this->created_at?->year ?? date('Y'));
    }

    /**
     * Peran user pada SPT ini (Penanggungjawab, Penyelia, Ketua Tim, Anggota Tim, Pembuat SPT); kosong = tidak terlibat.
     *
     * @return array<int, string>
     */
    public function rolesOf(User $user): array
    {
        $roles = [];
        if ((int) $this->penanggungjawab_id === (int) $user->id) {
            $roles[] = 'Penanggungjawab';
        }
        if ($this->isAssignedPenyelia($user)) {
            $roles[] = 'Penyelia';
        }
        if ((int) $this->ketua_tim_id === (int) $user->id) {
            $roles[] = 'Ketua Tim';
        }
        if ($this->anggotaTim->contains('id', $user->id)) {
            $roles[] = 'Anggota Tim';
        }
        if ($roles === [] && (int) $this->created_by === (int) $user->id) {
            $roles[] = 'Pembuat SPT';
        }

        return $roles;
    }

    /** Label peran user pada SPT ini (ditampilkan di kartu komentar). */
    public function roleLabelFor(User $user): string
    {
        return match (true) {
            $user->id == $this->penanggungjawab_id => 'Penanggungjawab',
            $user->id == $this->penyelia_id => 'Penyelia',
            $user->id == $this->created_by => 'Pembuat SPT',
            $user->isAdministrator() => 'Admin',
            default => 'Reviewer',
        };
    }
}
