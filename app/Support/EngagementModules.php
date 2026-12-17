<?php

namespace App\Support;

use App\Models\AuditEngagement;
use App\Models\AuditProcedure;
use App\Models\Exsum;
use App\Models\Finding;
use App\Models\Lhp;
use App\Models\Recommendation;
use App\Models\Spt;
use App\Models\User;
use App\Models\WorkingPaper;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Isi panel "Keterkaitan dengan Modul Lain" pada detail Audit Engagement: satu baris per tahap (SPT → MTL) berisi
 * angka utama, progres dokumen, siapa yang sedang ditunggu, lama di tahap itu, dan tautan langsung ke dokumennya.
 *
 * Nomor dokumen, sebaran risiko, dan tautan Audit Program / KKP / DTS / Laporan hanya diberikan kepada nama yang ada
 * di SPT (AuditAccess); user lain tetap melihat jumlah dan posisinya.
 */
class EngagementModules
{
    /** Ikon tiap tahap. */
    private const ICONS = [
        'SPT' => 'fa-file-signature',
        'Audit Program' => 'fa-list-check',
        'KKP' => 'fa-pen-to-square',
        'DTS' => 'fa-magnifying-glass-chart',
        'LHA' => 'fa-file-lines',
        'Executive Summary' => 'fa-chart-pie',
        'Monitoring Tindak Lanjut' => 'fa-arrows-rotate',
    ];

    private ?Spt $spt;

    private bool $canOpen;

    private ?Lhp $lhp;

    public function __construct(private AuditEngagement $engagement, private User $user)
    {
        $engagement->loadMissing(['spt.penanggungjawab', 'spt.penyelia', 'spt.ketuaTim', 'spt.anggotaTim', 'lead']);
        $this->spt = $engagement->spt;
        $this->canOpen = AuditAccess::canOpenEngagement($engagement, $user);
        $this->lhp = $this->spt?->lhps()->latest('id')->first();
    }

    /**
     * Baris modul, urut sesuai alur engagement.
     *
     * - state: done (tahap sudah dilewati) / current / todo; attention = tahap sudah dilewati tetapi dokumennya belum tuntas
     * - steps + step: langkah dokumen & jumlah langkah selesai; meter: [selesai, total, label]
     * - waiting: yang sedang ditunggu (people + role), kosong bila tidak ada; action = kalimat langkah berikutnya
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        $content = [
            'SPT' => $this->spt(),
            'Audit Program' => $this->auditProgram(),
            'KKP' => $this->workingPaper(),
            'DTS' => $this->findings(),
            'LHA' => $this->report(),
            'Executive Summary' => $this->exsum(),
            'Monitoring Tindak Lanjut' => $this->followUp(),
        ];
        $active = $this->engagement->stageIndex();

        return collect(array_keys(AuditEngagement::STAGES))->map(function (string $stage, int $index) use ($content, $active) {
            $state = $index < $active ? 'done' : ($index === $active ? 'current' : 'todo');
            $row = $content[$stage] + [
                'stage' => $stage,
                'no' => $index + 1,
                'label' => AuditEngagement::STAGES[$stage]['label'],
                'code' => AuditEngagement::STAGES[$stage]['code'],
                'icon' => self::ICONS[$stage],
                'state' => $state,
                'sub' => null, 'href' => null, 'steps' => [], 'step' => 0, 'meter' => null, 'facts' => [],
                'waiting' => null, 'role' => null, 'action' => null, 'late' => false, 'team' => null, 'links' => [], 'skipped' => false,
            ];
            $row['attention'] = $state === 'done' && ! $row['complete'] && ! $row['skipped'];
            $row['period'] = $state === 'todo' || $row['skipped'] ? null : $this->period($index);
            // Giliran user: hanya pada tahap yang sudah berjalan, termasuk unggahan bertanda tangan yang tertinggal
            $row['mine'] = $state !== 'todo' && (bool) $row['waiting']?->contains('id', $this->user->id);

            return $row;
        });
    }

    /** Surat Perintah Tugas (terbuka bagi semua user). */
    private function spt(): array
    {
        $spt = $this->spt;
        if (! $spt) {
            return ['headline' => 'Belum terhubung ke SPT', 'complete' => false, 'action' => 'Hubungkan engagement ke SPT lewat tombol Edit (Administrator).'];
        }

        [$waiting, $role, $action] = match (true) {
            $spt->isCompleted() => [null, null, 'SPT disetujui dan bertanda tangan.'],
            $spt->status === 'APPROVED' => [$spt->penyelia, 'Penyelia', 'Mengunggah SPT bertanda tangan.'],
            default => [$spt->penanggungjawab, 'Penanggung Jawab', 'Menyetujui SPT.'],
        };

        return [
            'headline' => $spt->nomor_surat,
            'href' => route('spt.show', $spt),
            'sub' => 'Status '.$spt->display_status.($spt->tanggal_surat ? ' · '.$this->date($spt->tanggal_surat) : ''),
            'steps' => ['Disusun', 'Review', 'Disetujui', 'TTD diunggah'],
            'step' => $spt->stepIndex(),
            'team' => collect([$spt->penanggungjawab, $spt->penyelia, $spt->ketuaTim, ...$spt->anggotaTim])->filter()->unique('id')->values(),
            'complete' => $spt->status === 'APPROVED',
            'waiting' => $this->people($waiting), 'role' => $role, 'action' => $action,
            'links' => [['Buka SPT', route('spt.show', $spt)]],
        ];
    }

    /** Audit Program: posisi = prosedur yang paling tertinggal. */
    private function auditProgram(): array
    {
        $procedures = $this->engagement->procedures()->orderBy('procedure_code')->get();
        $total = $procedures->count();
        // Not Started / In Progress = masih disusun; Submitted, Approved Penyelia, Approved Penanggung Jawab, TTD = langkah selesai
        $step = $total ? max(0, (int) $procedures->min(fn (AuditProcedure $procedure) => $procedure->stepIndex()) - 1) : 0;
        $signed = $total > 0 && $procedures->every(fn (AuditProcedure $procedure) => $procedure->isSigned());
        $spt = $this->spt;

        [$waiting, $role, $action] = match (true) {
            $signed => [null, null, 'Audit Program disetujui dan bertanda tangan.'],
            $total === 0 => [$spt?->ketuaTim, 'Ketua Tim', 'Menyusun Audit Program setelah SPT disetujui.'],
            $step === 2 => [$spt?->penyelia, 'Penyelia', 'Meninjau Audit Program.'],
            $step === 3 => [$spt?->penanggungjawab, 'Penanggung Jawab', 'Menyetujui Audit Program.'],
            $step === 4 => [$spt?->ketuaTim, 'Ketua Tim', 'Mengunggah AP bertanda tangan.'],
            default => [$spt?->ketuaTim ?? $this->engagement->lead, 'Ketua Tim', 'Menyelesaikan dan mengajukan Audit Program.'],
        };

        $links = [];
        if ($this->canOpen && $total) {
            $links[] = ['Buka Audit Program', $total === 1 ? route('audit-programs.show', $procedures->first()) : route('audit-programs.index', ['engagement' => $this->engagement->id])];
        }
        if (AuditProcedure::canCreateFor($this->engagement, $this->user)) {
            $links[] = ['+ Tambah Prosedur', route('audit-programs.create', ['engagement' => $this->engagement->id])];
        }

        return [
            'headline' => $total ? $total.' prosedur · '.$procedures->filter->isDone()->count().' selesai' : 'Belum disusun',
            'sub' => $this->canOpen && $total ? $procedures->pluck('procedure_code')->filter()->take(2)->implode(', ').($total > 2 ? ' +'.($total - 2) : '') : null,
            'steps' => ['Disusun', 'Diajukan', 'Penyelia', 'Penanggung Jawab', 'TTD diunggah'],
            'step' => $step,
            'complete' => $signed,
            'waiting' => $this->people($waiting), 'role' => $role, 'action' => $action,
            'links' => $links,
        ];
    }

    /** KKP: persetujuan per Judul KKP oleh Ketua Tim. */
    private function workingPaper(): array
    {
        $papers = $this->engagement->workingPapers()->with('sections')->orderBy('wp_code')->get();
        // KKP lama tanpa Judul KKP dihitung satu judul dengan status KKP-nya
        $statuses = $papers->flatMap(fn (WorkingPaper $paper) => $paper->status === 'Reviewed' || $paper->sections->isEmpty()
            ? array_fill(0, max(1, $paper->sections->count()), ['Reviewed' => 'approved', 'In Review' => 'submitted'][$paper->status] ?? 'draft')
            : $paper->sections->map(fn ($section) => $section->review_status ?? 'draft')->all());
        $counts = $statuses->countBy();
        $total = $statuses->count();
        $approved = (int) ($counts['approved'] ?? 0);
        $submitted = (int) ($counts['submitted'] ?? 0);
        $open = $total - $approved - $submitted;
        $spt = $this->spt;

        [$waiting, $role, $action] = match (true) {
            $total === 0 => [$spt?->anggotaTim, 'Anggota Tim', 'Menyusun KKP setelah Audit Program selesai.'],
            $approved === $total => [null, null, 'Seluruh Judul KKP disetujui Ketua Tim.'],
            $submitted > 0 => [$spt?->ketuaTim ?? $this->engagement->lead, 'Ketua Tim', "Meninjau {$submitted} Judul KKP."],
            default => [$spt?->anggotaTim, 'Anggota Tim', "Melengkapi dan mengajukan {$open} Judul KKP."],
        };

        return [
            'headline' => $total ? $papers->count().' KKP · '.$total.' Judul KKP' : 'Belum ada KKP',
            'sub' => $this->canOpen ? $papers->pluck('wp_code')->implode(', ') : null,
            'steps' => $total ? [] : ['Disusun', 'Diajukan', 'Disetujui Ketua Tim'],
            'meter' => $total ? [$approved, $total, 'disetujui Ketua Tim'] : null,
            'facts' => $this->facts([
                ['Disusun', (int) ($counts['draft'] ?? 0), 'slate'],
                ['Dikembalikan', (int) ($counts['returned'] ?? 0), 'red'],
                ['Menunggu tinjauan', $submitted, 'amber'],
                ['Disetujui', $approved, 'green'],
            ]),
            'complete' => $total > 0 && $approved === $total,
            'waiting' => $this->people($waiting), 'role' => $role, 'action' => $action,
            'links' => $this->canOpen && $papers->isNotEmpty() ? [['Buka KKP', route('working-papers.show', $papers->first())]] : [],
        ];
    }

    /** DTS: persetujuan per temuan (Ketua Tim → Penyelia) & sebaran Risk Rating. */
    private function findings(): array
    {
        $findings = $this->engagement->stageFindings()->with('section')->orderBy('nomor_dts')->get();
        $total = $findings->count();
        $rejected = $findings->filter->isRejected()->count();
        $approved = $findings->where('dts_stage', 'Persetujuan')->count();
        $penyelia = $findings->where('dts_stage', 'DTS')->count();
        $blocked = $findings->reject->isKkpApproved()->count();
        $ketua = max(0, $findings->where('dts_stage', 'Draft DTS')->count() - $blocked);
        $responded = $findings->filter(fn (Finding $finding) => filled($finding->tanggapan_auditee))->count();
        $spt = $this->spt;

        [$waiting, $role, $action] = match (true) {
            $total === 0 => [null, null, 'Temuan terbentuk otomatis dari Judul KKP.'],
            $ketua > 0 => [$spt?->ketuaTim ?? $this->engagement->lead, 'Ketua Tim', "Meninjau {$ketua} temuan."],
            $penyelia > 0 => [$spt?->penyelia, 'Penyelia', "Meninjau {$penyelia} temuan."],
            $blocked > 0 => [$spt?->ketuaTim ?? $this->engagement->lead, 'Ketua Tim', "Menyetujui Judul KKP sumber {$blocked} temuan."],
            default => [null, null, $rejected ? "Seluruh temuan diputuskan, {$rejected} ditolak Penyelia." : 'Seluruh temuan disetujui Penyelia.'],
        };

        $risk = $findings->reject->isRejected()->countBy('risk_level');

        return [
            'headline' => $total ? $total.' temuan' : 'Belum ada temuan',
            'sub' => $total ? $responded.' ditanggapi Group Divisi · '.$findings->where('status', 'CLOSED')->count().' closed' : null,
            'steps' => $total ? [] : ['Draft DTS', 'Ketua Tim', 'Penyelia'],
            'meter' => $total ? [$approved, $total - $rejected, 'disetujui Penyelia'] : null,
            'facts' => $this->canOpen ? $this->facts([
                ['Extreme', (int) ($risk['Extreme'] ?? 0), 'red'],
                ['High', (int) ($risk['High'] ?? 0), 'orange'],
                ['Medium', (int) ($risk['Medium'] ?? 0), 'amber'],
                ['Low', (int) ($risk['Low'] ?? 0), 'green'],
                ['Ditolak', $rejected, 'slate'],
            ]) : [],
            'complete' => $total > 0 && $approved + $rejected === $total,
            'waiting' => $this->people($waiting), 'role' => $role, 'action' => $action,
            'links' => $this->canOpen && $total ? [['Buka DTS', route('findings.show', [$findings->first(), 'scope' => 'dts'])]] : [],
        ];
    }

    /** Laporan Hasil Audit (LHP) SPT ini. */
    private function report(): array
    {
        $lhp = $this->lhp;
        $spt = $this->spt;
        $step = match (true) {
            ! $lhp => 0,
            $lhp->isCompleted() => 4,
            $lhp->isApproved() => 3,
            $lhp->status === 'PENDING_APPROVAL' => 2,
            default => 0,
        };

        [$waiting, $role, $action] = match (true) {
            ! $lhp => [$spt?->penyelia, 'Penyelia', 'Menyusun Draft Laporan setelah ada temuan yang disetujui.'],
            $step === 4 => [null, null, 'Laporan disetujui dan bertanda tangan.'],
            $step === 3 => [$spt?->penyelia, 'Penyelia', 'Mengunggah Laporan bertanda tangan agar rekomendasi masuk Follow Up.'],
            $step === 2 => [$spt?->penanggungjawab, 'Penanggung Jawab', 'Menyetujui Laporan.'],
            default => [$spt?->penyelia, 'Penyelia', 'Menyelesaikan dan mengajukan Draft Laporan.'],
        };

        return [
            'headline' => $lhp && $this->canOpen ? $lhp->nomor_lhp : ($lhp ? '1 laporan' : 'Belum ada laporan'),
            'href' => $lhp && $this->canOpen ? route('lhps.show', $lhp) : null,
            'sub' => $lhp ? 'Status '.$lhp->status_meta['label'].($lhp->tanggal_lhp ? ' · '.$this->date($lhp->tanggal_lhp) : '') : null,
            'steps' => ['Draft', 'Diajukan', 'Disetujui', 'TTD diunggah'],
            'step' => $step,
            'complete' => (bool) $lhp?->isApproved(),
            'waiting' => $this->people($waiting), 'role' => $role, 'action' => $action,
            'links' => $lhp && $this->canOpen ? [['Buka Laporan Audit', route('lhps.show', $lhp)]] : [],
        ];
    }

    /** Executive Summary: hanya PKPT. */
    private function exsum(): array
    {
        if (! Exsum::appliesToSpt($this->spt)) {
            return ['headline' => 'Tidak diperlukan', 'sub' => 'EXSUM hanya untuk audit PKPT.', 'complete' => true, 'skipped' => true,
                'action' => 'Tahap ini dilewati. Dari Laporan langsung ke Monitoring Tindak Lanjut.'];
        }

        $exsum = Exsum::ready() ? Exsum::with('items')->where('spt_id', $this->spt->id)->first() : null;
        $step = match (true) {
            ! $exsum => 0,
            $exsum->isCompleted() => 3,
            $exsum->isFinal() => 2,
            default => 0,
        };
        [$waiting, $role, $action] = match (true) {
            $step === 3 => [null, null, 'EXSUM final dan bertanda tangan.'],
            $step === 2 => [$this->spt->penanggungjawab, 'Penanggung Jawab', 'Mengunggah EXSUM bertanda tangan.'],
            (bool) $exsum => [$this->spt->penanggungjawab, 'Penanggung Jawab', 'Melengkapi dan memfinalkan EXSUM.'],
            default => [$this->spt->penanggungjawab, 'Penanggung Jawab', 'Menyusun EXSUM untuk Direktur Utama setelah Laporan disetujui.'],
        };
        $ratings = $exsum?->ratingCounts() ?? [];

        return [
            'headline' => $exsum ? ($this->canOpen ? $exsum->nomor : '1 EXSUM') : 'Belum disusun',
            'href' => $exsum && $this->canOpen ? route('exsums.show', $exsum) : null,
            'sub' => $exsum ? 'Status '.$exsum->statusMeta()['label'] : 'Rating temuan dan lesson learned',
            'steps' => ['Draft', 'Final', 'TTD diunggah'],
            'step' => $step,
            'facts' => $this->canOpen ? $this->facts([
                ['High', (int) ($ratings['High'] ?? 0), 'red'],
                ['Moderate', (int) ($ratings['Moderate'] ?? 0), 'amber'],
                ['Low', (int) ($ratings['Low'] ?? 0), 'green'],
            ]) : [],
            'complete' => (bool) $exsum?->isFinal(),
            'waiting' => $this->people($waiting), 'role' => $role, 'action' => $action,
            'links' => $exsum && $this->canOpen ? [['Buka EXSUM', route('exsums.show', $exsum)]] : [],
        ];
    }

    /** Monitoring Tindak Lanjut: rekomendasi temuan engagement (menu Follow Up & Recommendations terbuka bagi semua user). */
    private function followUp(): array
    {
        $recommendations = Recommendation::whereIn('finding_id', $this->engagement->stageFindings()->select('findings.id'))->orderBy('target_date')->get();
        $total = $recommendations->count();
        $counts = $recommendations->countBy('display_status');
        $closed = (int) ($counts['Closed'] ?? 0);
        $overdue = (int) ($counts['Overdue'] ?? 0);
        $next = $recommendations->first(fn (Recommendation $recommendation) => $recommendation->display_status !== 'Closed');

        $signed = (bool) $this->lhp?->isCompleted();
        $action = match (true) {
            $total === 0 && $signed => 'Laporan sudah bertanda tangan, tidak ada rekomendasi yang dipantau.',
            $total === 0 => 'Rekomendasi masuk otomatis saat Laporan bertanda tangan diunggah.',
            $closed === $total => 'Seluruh rekomendasi sudah Closed.',
            $overdue > 0 => "{$overdue} rekomendasi melewati target. ".($next?->target_date ? Overdue::dueLabel($next->target_date).'.' : ''),
            default => 'Target terdekat '.$this->date($next->target_date).' · '.Overdue::dueLabel($next->target_date).'.',
        };

        $links = [['Follow Up', $this->spt ? route('tindak-lanjut.index', ['q' => $this->spt->nomor_surat]) : route('tindak-lanjut.index')]];
        $group = Recommendation::groupCode($recommendations->min('rec_code'));
        if (preg_match('/^REC-\d{4}-\d{3}$/', (string) $group)) {
            $links[] = ['Recommendations', route('recommendations.audit', $group)];
        }

        return [
            'headline' => $total ? ($total - $closed).' rekomendasi terbuka' : 'Belum ada rekomendasi',
            'sub' => $total ? "dari {$total} rekomendasi" : null,
            'steps' => $total || $signed ? [] : ['Laporan bertanda tangan', 'Dipantau', 'Closed'],
            'meter' => $total ? [$closed, $total, 'Closed'] : null,
            'facts' => $this->facts([
                ['Overdue', $overdue, 'red'],
                ['Open', (int) ($counts['Open'] ?? 0), 'slate'],
                ['In Progress', (int) ($counts['In Progress'] ?? 0), 'blue'],
                ['Closed', $closed, 'green'],
            ]),
            'complete' => $total ? $closed === $total : $signed,
            'action' => $action,
            'late' => $overdue > 0,
            'links' => $links,
        ];
    }

    /** Kapan tahap dimulai dan berapa lama (sampai tahap berikutnya pada riwayat, atau sampai hari ini bila masih aktif). */
    private function period(int $index): ?array
    {
        $stages = AuditEngagement::stageOptions();
        $start = $this->engagement->reachedAt($stages[$index]);
        if (! $start) {
            return null;
        }
        $end = null;
        foreach (array_slice($stages, $index + 1) as $next) {
            if ($end = $this->engagement->reachedAt($next)) {
                break;
            }
        }
        $from = Carbon::parse($start);
        $to = $end ? Carbon::parse($end) : now();

        return [
            'from' => $this->date($from),
            'to' => $end ? $this->date($to) : null,
            'days' => $to->lt($from) ? 0 : (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()),
        ];
    }

    /** @return Collection<int, User>|null */
    private function people(User|Collection|null $people): ?Collection
    {
        $people = $people instanceof User ? collect([$people]) : $people;

        return $people?->isNotEmpty() ? $people->values() : null;
    }

    /** Rincian bernilai 0 tidak ditampilkan. */
    private function facts(array $facts): array
    {
        return array_values(array_filter($facts, fn (array $fact) => $fact[1] > 0));
    }

    private function date(\DateTimeInterface $date): string
    {
        return Carbon::parse($date)->locale('id')->translatedFormat('d M Y');
    }
}
