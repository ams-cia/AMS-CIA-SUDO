<?php

namespace App\Http\Controllers;

use App\Models\Spt;
use App\Models\SptComment;
use App\Models\User;
use App\Notifications\AuditActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Review draft SPT ala Google Docs: komentar pada potongan teks, balasan,
 * tandai selesai, serta perbaikan bagian draft oleh Administrator.
 */
class SptReviewController extends Controller
{
    public function index(Request $request, Spt $spt): JsonResponse
    {
        abort_unless($spt->canView($request->user()), 403);

        return response()->json(['threads' => static::threads($spt, $request->user())]);
    }

    public function store(Request $request, Spt $spt): JsonResponse
    {
        $user = $request->user();
        abort_unless($spt->canComment($user), 403, 'Komentar hanya dapat diberikan oleh peserta review selama SPT berstatus REVIEW.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('spt_comments', 'id')->where('spt_id', $spt->id)->whereNull('parent_id')],
            'section' => ['nullable', 'required_with:quote', Rule::in(array_keys(Spt::COMMENTABLE_SECTIONS))],
            'quote' => ['nullable', 'string', 'max:1000'],
            'start_offset' => ['nullable', 'required_with:quote', 'integer', 'min:0'],
            'end_offset' => ['nullable', 'required_with:quote', 'integer', 'gt:start_offset'],
        ], [
            'body.required' => 'Isi komentar tidak boleh kosong.',
            'body.max' => 'Komentar maksimal :max karakter.',
            'quote.max' => 'Teks yang dipilih terlalu panjang (maksimal :max karakter).',
        ]);

        $parent = isset($validated['parent_id']) ? SptComment::find($validated['parent_id']) : null;

        $comment = $spt->comments()->make([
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
            'spt',
            $parent ? 'Balasan komentar review SPT' : 'Komentar baru pada draft SPT',
            "{$user->name} ({$spt->roleLabelFor($user)}): \"".Str::limit($comment->body, 120)."\" — SPT {$spt->nomor_surat}.",
            route('spt.show', $spt).'#comment-'.$thread->id,
            important: ! $parent && $spt->isApprover($user),
        ))->sendTo(static::participants($spt), $thread->user, $thread->replies()->with('user')->get()->pluck('user'));

        return response()->json([
            'message' => $parent ? 'Balasan terkirim.' : 'Komentar ditambahkan.',
            'focus' => $thread->id,
            'threads' => static::threads($spt, $user),
        ], 201);
    }

    public function resolve(Request $request, Spt $spt, SptComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->ensureBelongs($spt, $comment);
        abort_unless($spt->canComment($user) && $comment->parent_id === null, 403);

        $resolving = $comment->resolved_at === null;
        $comment->forceFill([
            'resolved_at' => $resolving ? now() : null,
            'resolved_by' => $resolving ? $user->id : null,
        ])->save();

        if ($resolving) {
            (new AuditActivity(
                'spt',
                'Komentar review ditandai selesai',
                "{$user->name} menandai komentar \"".Str::limit($comment->body, 80)."\" pada SPT {$spt->nomor_surat} sebagai selesai.",
                route('spt.show', $spt).'#comment-'.$comment->id,
            ))->sendTo($comment->user);
        }

        return response()->json([
            'message' => $resolving ? 'Komentar ditandai selesai.' : 'Komentar dibuka kembali.',
            'threads' => static::threads($spt, $user),
        ]);
    }

    public function destroy(Request $request, Spt $spt, SptComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->ensureBelongs($spt, $comment);
        abort_unless($spt->isReview() && ((int) $comment->user_id === (int) $user->id || $user->isAdministrator()), 403);

        $comment->delete();

        return response()->json([
            'message' => 'Komentar dihapus.',
            'threads' => static::threads($spt, $user),
        ]);
    }

    /**
     * Penyelia / Administrator memperbaiki satu bagian draft; posisi highlight komentar di
     * bagian tersebut disesuaikan ulang dan aktivitasnya dicatat pada panel review.
     */
    public function updateSection(Request $request, Spt $spt): JsonResponse
    {
        $user = $request->user();
        abort_unless($spt->canEditDraft($user), 403, 'Draft SPT hanya dapat diperbaiki oleh Penyelia atau Administrator selama review.');

        $validated = $request->validate([
            'section' => ['required', Rule::in(array_keys(Spt::EDITABLE_SECTIONS))],
            'value' => ['required', 'string', 'max:10000'],
        ], [
            'value.required' => 'Isi bagian dokumen tidak boleh kosong.',
        ]);

        $section = $validated['section'];
        $value = str_replace("\r\n", "\n", trim($validated['value']));

        $changed = $spt->{$section} !== $value;
        $spt->update([$section => $value]);
        if ($changed) {
            $spt->logEdit($user, [Spt::EDITABLE_SECTIONS[$section]]);
        }

        SptComment::where('spt_id', $spt->id)
            ->where('section', $section)
            ->whereNull('parent_id')
            ->get()
            ->each->reanchor($value);

        (new AuditActivity(
            'spt',
            'Draft SPT diperbarui',
            "{$user->name} memperbaiki bagian \"".Spt::EDITABLE_SECTIONS[$section]."\" pada SPT {$spt->nomor_surat}.",
            route('spt.show', $spt),
        ))->sendTo(static::participants($spt));

        return response()->json([
            'message' => 'Bagian "'.Spt::EDITABLE_SECTIONS[$section].'" berhasil diperbarui.',
            'section' => $section,
            'value' => $value,
            'html' => view('spt.documents.text', ['text' => $value, 'style' => Spt::SECTION_STYLES[$section]])->render(),
            'threads' => static::threads($spt, $user),
        ]);
    }

    /**
     * Semua thread komentar SPT, diurutkan sesuai posisi di dokumen.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function threads(Spt $spt, User $viewer): array
    {
        $order = array_flip(array_keys(Spt::COMMENTABLE_SECTIONS));
        $canComment = $spt->canComment($viewer);

        $author = fn (?User $user) => $user ? [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials,
            'photo_url' => $user->profile_photo_url,
            'role' => $spt->roleLabelFor($user),
        ] : ['id' => null, 'name' => 'Pengguna dihapus', 'initials' => '?', 'photo_url' => null, 'role' => '-'];

        $canDelete = fn (SptComment $comment) => $spt->isReview()
            && ((int) $comment->user_id === (int) $viewer->id || $viewer->isAdministrator());

        return $spt->comments()
            ->with(['user.roles', 'resolver', 'replies.user.roles'])
            ->get()
            ->sortBy(fn (SptComment $c) => sprintf(
                '%02d-%09d-%09d',
                $c->section === null ? 99 : ($order[$c->section] ?? 98),
                $c->start_offset ?? 999999999,
                $c->id
            ))
            ->values()
            ->map(fn (SptComment $c) => [
                'id' => $c->id,
                // "edit" = log aktivitas edit draft (bukan komentar: tidak diselesaikan / dihapus)
                'kind' => $c->kind ?? 'comment',
                'section' => $c->section,
                'section_label' => $c->section ? (Spt::COMMENTABLE_SECTIONS[$c->section] ?? $c->section) : null,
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
                'can_resolve' => $canComment && $c->kind !== 'edit',
                'can_delete' => $c->kind !== 'edit' && $canDelete($c),
                'replies' => $c->replies->map(fn (SptComment $r) => [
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

    /** Penanggungjawab, Penyelia, dan pembuat SPT. */
    private static function participants(Spt $spt): array
    {
        $spt->loadMissing(['penanggungjawab', 'penyelia', 'creator']);

        return [$spt->penanggungjawab, $spt->penyelia, $spt->creator];
    }

    private function ensureBelongs(Spt $spt, SptComment $comment): void
    {
        abort_unless((int) $comment->spt_id === (int) $spt->id, 404);
    }
}
