<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperComment;
use App\Notifications\AuditActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tinjauan KKP oleh Ketua Tim ala Google Docs (sama seperti review draft SPT):
 * highlight potongan teks + komentar, balasan dari penyusun, dan tandai selesai.
 * Perbaikan isi dilakukan lewat form "Isi / Edit KKP"; posisi highlight disesuaikan otomatis.
 */
class WorkingPaperReviewController extends Controller
{
    public function index(Request $request, WorkingPaper $workingPaper): JsonResponse
    {
        return response()->json(['threads' => static::threads($workingPaper, $request->user())]);
    }

    public function store(Request $request, WorkingPaper $workingPaper): JsonResponse
    {
        $user = $request->user();
        $paper = $workingPaper->load('engagement.spt', 'engagement.lead', 'sections');
        abort_unless($paper->canComment($user), 403, 'Komentar tinjauan hanya dapat diberikan oleh Ketua Tim dan tim pemeriksaan selama KKP belum Reviewed.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('working_paper_comments', 'id')->where('working_paper_id', $paper->id)->whereNull('parent_id')],
            'section' => ['nullable', 'required_with:quote', Rule::in(array_keys($paper->commentableSections()))],
            'quote' => ['nullable', 'string', 'max:1000'],
            'start_offset' => ['nullable', 'required_with:quote', 'integer', 'min:0'],
            'end_offset' => ['nullable', 'required_with:quote', 'integer', 'gt:start_offset'],
        ], [
            'body.required' => 'Isi komentar tidak boleh kosong.',
            'body.max' => 'Komentar maksimal :max karakter.',
            'section.in' => 'Bagian dokumen yang dipilih tidak dapat dikomentari.',
            'quote.max' => 'Teks yang dipilih terlalu panjang (maksimal :max karakter).',
        ]);

        $parent = isset($validated['parent_id']) ? WorkingPaperComment::find($validated['parent_id']) : null;

        $comment = $paper->comments()->make([
            'user_id' => $user->id,
            'parent_id' => $parent?->id,
            'body' => trim($validated['body']),
            // Balasan tidak menempel pada teks
            'section' => $parent ? null : ($validated['section'] ?? null),
            'quote' => $parent ? null : ($validated['quote'] ?? null),
            'start_offset' => $parent ? null : ($validated['start_offset'] ?? null),
            'end_offset' => $parent ? null : ($validated['end_offset'] ?? null),
        ]);
        $comment->save();

        // Membalas thread yang sudah selesai akan membukanya kembali (seperti Google Docs)
        if ($parent?->resolved_at) {
            $parent->forceFill(['resolved_at' => null, 'resolved_by' => null])->save();
        }

        $thread = $parent ?? $comment;
        (new AuditActivity(
            'wp',
            $parent ? 'Balasan komentar tinjauan KKP' : 'Komentar tinjauan baru pada KKP',
            "{$user->name} ({$paper->roleLabelFor($user)}): \"".Str::limit($comment->body, 120)."\" — {$paper->wp_code}.",
            route('working-papers.show', $paper).'#comment-'.$thread->id,
            important: ! $parent && $paper->canReview($user),
        ))->sendTo(static::participants($paper), $thread->user, $thread->replies()->with('user')->get()->pluck('user'));

        return response()->json([
            'message' => $parent ? 'Balasan terkirim.' : 'Komentar ditambahkan.',
            'focus' => $thread->id,
            'threads' => static::threads($paper, $user),
        ], 201);
    }

    public function resolve(Request $request, WorkingPaper $workingPaper, WorkingPaperComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->ensureBelongs($workingPaper, $comment);
        abort_unless($workingPaper->canComment($user) && $comment->parent_id === null, 403);

        $resolving = $comment->resolved_at === null;
        $comment->forceFill([
            'resolved_at' => $resolving ? now() : null,
            'resolved_by' => $resolving ? $user->id : null,
        ])->save();

        if ($resolving) {
            (new AuditActivity(
                'wp',
                'Komentar tinjauan KKP ditandai selesai',
                "{$user->name} menandai komentar \"".Str::limit($comment->body, 80)."\" pada {$workingPaper->wp_code} sebagai selesai.",
                route('working-papers.show', $workingPaper).'#comment-'.$comment->id,
            ))->sendTo($comment->user);
        }

        return response()->json([
            'message' => $resolving ? 'Komentar ditandai selesai.' : 'Komentar dibuka kembali.',
            'threads' => static::threads($workingPaper, $user),
        ]);
    }

    public function destroy(Request $request, WorkingPaper $workingPaper, WorkingPaperComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->ensureBelongs($workingPaper, $comment);
        abort_unless($workingPaper->status !== 'Reviewed' && ((int) $comment->user_id === (int) $user->id || $user->isAdministrator()), 403);

        $comment->delete();

        return response()->json([
            'message' => 'Komentar dihapus.',
            'threads' => static::threads($workingPaper, $user),
        ]);
    }

    /**
     * Semua thread komentar KKP, diurutkan sesuai posisi di dokumen.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function threads(WorkingPaper $paper, User $viewer): array
    {
        $paper->loadMissing(['engagement.spt', 'engagement.lead', 'sections']);
        $sections = $paper->commentableSections();
        $order = array_flip(array_keys($sections));
        $canComment = $paper->canComment($viewer);

        $author = fn (?User $user) => $user ? [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials,
            'photo_url' => $user->profile_photo_url,
            'role' => $paper->roleLabelFor($user),
        ] : ['id' => null, 'name' => 'Pengguna dihapus', 'initials' => '?', 'photo_url' => null, 'role' => '-'];

        $canDelete = fn (WorkingPaperComment $comment) => $paper->status !== 'Reviewed'
            && ((int) $comment->user_id === (int) $viewer->id || $viewer->isAdministrator());

        return $paper->comments()
            ->with(['user.roles', 'resolver', 'replies.user.roles'])
            ->get()
            ->sortBy(fn (WorkingPaperComment $c) => sprintf(
                '%04d-%09d-%09d',
                $c->section === null ? 9999 : ($order[$c->section] ?? 9998),
                $c->start_offset ?? 999999999,
                $c->id
            ))
            ->values()
            ->map(fn (WorkingPaperComment $c) => [
                'id' => $c->id,
                'section' => $c->section,
                'section_label' => $c->section ? ($sections[$c->section] ?? 'Bagian yang sudah dihapus') : null,
                'quote' => $c->quote,
                'start' => $c->start_offset,
                'end' => $c->end_offset,
                'detached' => $c->section !== null && $c->start_offset === null,
                'body' => $c->body,
                'author' => $author($c->user),
                'time' => $c->created_at->locale('id')->diffForHumans(),
                'created_at' => $c->created_at->translatedFormat('d M Y H:i'),
                'resolved' => $c->resolved_at !== null,
                'resolved_by' => $c->resolver?->name,
                'resolved_time' => $c->resolved_at?->locale('id')->diffForHumans(),
                // Log edit Ketua Tim dari mode review (kind = edit): tampil di panel, bukan komentar
                'kind' => $c->kind ?? 'comment',
                'can_resolve' => $canComment && $c->kind !== 'edit',
                'can_delete' => $c->kind !== 'edit' && $canDelete($c),
                'replies' => $c->replies->map(fn (WorkingPaperComment $r) => [
                    'id' => $r->id,
                    'body' => $r->body,
                    'author' => $author($r->user),
                    'time' => $r->created_at->locale('id')->diffForHumans(),
                    'created_at' => $r->created_at->translatedFormat('d M Y H:i'),
                    'can_delete' => $canDelete($r),
                ])->values()->all(),
            ])
            ->all();
    }

    /** Ketua Tim, pembuat KKP, dan seluruh penyusun Judul KKP. */
    private static function participants(WorkingPaper $paper): array
    {
        $paper->loadMissing(['ketuaTim', 'preparer', 'sections.preparer']);

        return collect([$paper->ketuaTim, $paper->preparer])->merge($paper->sections->pluck('preparer'))->filter()->all();
    }

    private function ensureBelongs(WorkingPaper $paper, WorkingPaperComment $comment): void
    {
        abort_unless((int) $comment->working_paper_id === (int) $paper->id, 404);
    }
}
