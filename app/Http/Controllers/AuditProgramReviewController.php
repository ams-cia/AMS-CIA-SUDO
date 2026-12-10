<?php

namespace App\Http\Controllers;

use App\Models\AuditProcedure;
use App\Models\AuditProcedureComment;
use App\Models\User;
use App\Notifications\AuditActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tinjauan Audit Program ala Google Docs (sama seperti review draft SPT & KKP):
 * Penyelia dan Penanggungjawab memblok potongan teks pada dokumen lalu berkomentar,
 * Ketua Tim membalas dan memperbaiki lewat form Edit; posisi highlight disesuaikan otomatis.
 */
class AuditProgramReviewController extends Controller
{
    public function index(Request $request, AuditProcedure $auditProgram): JsonResponse
    {
        return response()->json(['threads' => static::threads($auditProgram, $request->user())]);
    }

    public function store(Request $request, AuditProcedure $auditProgram): JsonResponse
    {
        $user = $request->user();
        $procedure = $auditProgram->load('engagement.spt');
        abort_unless($procedure->canComment($user), 403, 'Komentar tinjauan hanya dapat diberikan oleh Penyelia, Penanggungjawab, dan Ketua Tim selama Audit Program belum disetujui Penanggungjawab.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('audit_procedure_comments', 'id')->where('audit_procedure_id', $procedure->id)->whereNull('parent_id')],
            'section' => ['nullable', 'required_with:quote', Rule::in(array_keys($procedure->commentableSections()))],
            'quote' => ['nullable', 'string', 'max:1000'],
            'start_offset' => ['nullable', 'required_with:quote', 'integer', 'min:0'],
            'end_offset' => ['nullable', 'required_with:quote', 'integer', 'gt:start_offset'],
        ], [
            'body.required' => 'Isi komentar tidak boleh kosong.',
            'body.max' => 'Komentar maksimal :max karakter.',
            'section.in' => 'Bagian dokumen yang dipilih tidak dapat dikomentari.',
            'quote.max' => 'Teks yang dipilih terlalu panjang (maksimal :max karakter).',
        ]);

        $parent = isset($validated['parent_id']) ? AuditProcedureComment::find($validated['parent_id']) : null;

        $comment = $procedure->comments()->make([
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
            'pka',
            $parent ? 'Balasan komentar tinjauan Audit Program' : 'Komentar tinjauan baru pada Audit Program',
            "{$user->name} ({$procedure->roleLabelFor($user)}): \"".Str::limit($comment->body, 120)."\" — {$procedure->procedure_code}.",
            route('audit-programs.show', $procedure).'#comment-'.$thread->id,
            important: ! $parent,
        ))->sendTo($procedure->reviewParticipants(), $thread->user, $thread->replies()->with('user')->get()->pluck('user'));

        return response()->json([
            'message' => $parent ? 'Balasan terkirim.' : 'Komentar ditambahkan.',
            'focus' => $thread->id,
            'threads' => static::threads($procedure, $user),
        ], 201);
    }

    public function resolve(Request $request, AuditProcedure $auditProgram, AuditProcedureComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->ensureBelongs($auditProgram, $comment);
        abort_unless($auditProgram->canComment($user) && $comment->parent_id === null, 403);

        $resolving = $comment->resolved_at === null;
        $comment->forceFill([
            'resolved_at' => $resolving ? now() : null,
            'resolved_by' => $resolving ? $user->id : null,
        ])->save();

        if ($resolving) {
            (new AuditActivity(
                'pka',
                'Komentar tinjauan Audit Program ditandai selesai',
                "{$user->name} menandai komentar \"".Str::limit($comment->body, 80)."\" pada {$auditProgram->procedure_code} sebagai selesai.",
                route('audit-programs.show', $auditProgram).'#comment-'.$comment->id,
            ))->sendTo($comment->user);
        }

        return response()->json([
            'message' => $resolving ? 'Komentar ditandai selesai.' : 'Komentar dibuka kembali.',
            'threads' => static::threads($auditProgram, $user),
        ]);
    }

    public function destroy(Request $request, AuditProcedure $auditProgram, AuditProcedureComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->ensureBelongs($auditProgram, $comment);
        abort_unless($auditProgram->status !== 'Reviewed' && ((int) $comment->user_id === (int) $user->id || $user->isAdministrator()), 403);

        $comment->delete();

        return response()->json([
            'message' => 'Komentar dihapus.',
            'threads' => static::threads($auditProgram, $user),
        ]);
    }

    /**
     * Semua thread komentar Audit Program, diurutkan sesuai posisi di dokumen.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function threads(AuditProcedure $procedure, User $viewer): array
    {
        $procedure->loadMissing('engagement.spt');
        $sections = $procedure->commentableSections();
        $order = array_flip(array_keys($sections));
        $canComment = $procedure->canComment($viewer);

        $author = fn (?User $user) => $user ? [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials,
            'photo_url' => $user->profile_photo_url,
            'role' => $procedure->roleLabelFor($user),
        ] : ['id' => null, 'name' => 'Pengguna dihapus', 'initials' => '?', 'photo_url' => null, 'role' => '-'];

        $canDelete = fn (AuditProcedureComment $comment) => $procedure->status !== 'Reviewed'
            && ((int) $comment->user_id === (int) $viewer->id || $viewer->isAdministrator());

        return $procedure->comments()
            ->with(['user.roles', 'resolver', 'replies.user.roles'])
            ->get()
            ->sortBy(fn (AuditProcedureComment $c) => sprintf(
                '%04d-%09d-%09d',
                $c->section === null ? 9999 : ($order[$c->section] ?? 9998),
                $c->start_offset ?? 999999999,
                $c->id
            ))
            ->values()
            ->map(fn (AuditProcedureComment $c) => [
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
                'can_resolve' => $canComment,
                'can_delete' => $canDelete($c),
                'replies' => $c->replies->map(fn (AuditProcedureComment $r) => [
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

    private function ensureBelongs(AuditProcedure $procedure, AuditProcedureComment $comment): void
    {
        abort_unless((int) $comment->audit_procedure_id === (int) $procedure->id, 404);
    }
}
