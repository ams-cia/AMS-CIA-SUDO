<?php

namespace App\Support\Formats;

use App\Models\DocumentFormat;
use App\Models\DocumentFormatActivation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Format kertas yang berlaku per jenis dokumen (menu backend Perubahan Format Surat).
 * Belum disetujui → format yang sedang aktif. Sudah disetujui → format yang aktif pada saat disetujui.
 * Tanpa aktivasi (atau aktivasi "bawaan") → dokumen memakai format bawaan AMS.
 */
class DocumentFormats
{
    public const CACHE_KEY = 'document-format-activations';

    /** Cabang menu: kunci => [nama, ikon, jenis dokumen]. */
    public const GROUPS = [
        'spt' => ['Surat Perintah Tugas', 'fa-file-signature', ['spt-001', 'spt-002', 'spt-003']],
        'audit-program' => ['Audit Program', 'fa-list-check', ['audit-program']],
        'kkp' => ['Kertas Kerja Pemeriksaan', 'fa-folder-open', ['kkp']],
        'dts' => ['Daftar Temuan Sementara', 'fa-magnifying-glass-chart', ['dts']],
        'laporan' => ['Laporan Audit', 'fa-file-contract', ['laporan']],
    ];

    /** @return array<string, FormatType> */
    public static function types(): array
    {
        return [
            'spt-001' => new SptFormat('spt-001', 'DA-001SPT'),
            'spt-002' => new SptFormat('spt-002', 'DA-002SPT'),
            'spt-003' => new SptFormat('spt-003', 'DA-003SPT'),
            'audit-program' => new AuditProgramFormat('audit-program'),
            'kkp' => new KkpFormat('kkp'),
            'dts' => new DtsFormat('dts'),
            'laporan' => new LaporanFormat('laporan'),
        ];
    }

    public static function type(string $key): FormatType
    {
        return static::types()[$key] ?? abort(404);
    }

    /** Dokumen (sudah terikat) dengan format hasil menu, atau null bila memakai format bawaan. */
    public static function render(FormatType $bound, bool $paginate = true): ?string
    {
        $format = static::formatFor($bound->key, fn () => $bound->approvedAt());

        return $format ? $bound->html($format, $paginate) : null;
    }

    /** @param callable(): (CarbonInterface|false|null) $approvedAt */
    public static function formatFor(string $type, callable $approvedAt): ?DocumentFormat
    {
        $history = static::activations()[$type] ?? [];
        if ($history === []) {
            return null;
        }
        $at = $approvedAt();
        if ($at === null) {
            return null; // disetujui sebelum waktu persetujuan dicatat: format bawaan
        }
        $applied = $at === false ? end($history) : null;
        if ($at !== false) {
            foreach ($history as $entry) {
                if ($entry['at'] <= $at->getTimestamp()) {
                    $applied = $entry;
                }
            }
        }

        return ($applied['format'] ?? null) ? static::find($applied['format']) : null;
    }

    /** Format yang sedang aktif (null = bawaan). */
    public static function active(string $type): ?DocumentFormat
    {
        return static::formatFor($type, fn () => false);
    }

    /** @return array<string, array<int, array{format: ?int, at: int}>> */
    private static function activations(): array
    {
        $load = fn () => DocumentFormatActivation::orderBy('activated_at')->orderBy('id')->get()
            ->groupBy('type')->map(fn (Collection $rows) => $rows->map(fn ($row) => ['format' => $row->document_format_id, 'at' => $row->activated_at->getTimestamp()])->all())->all();

        try {
            return Cache::rememberForever(self::CACHE_KEY, $load);
        } catch (QueryException) {
            return []; // tabel belum dibuat (migrasi belum dijalankan): format bawaan
        }
    }

    /** Format yang sudah diaktifkan tidak berubah lagi isinya, sehingga aman disimpan di cache. */
    private static function find(int $id): ?DocumentFormat
    {
        $attributes = Cache::rememberForever("document-format.{$id}", fn () => DocumentFormat::find($id)?->getAttributes());

        return $attributes ? (new DocumentFormat)->setRawAttributes($attributes, true) : null;
    }

    /** Berlakukan format (null = kembali ke format bawaan) mulai sekarang. */
    public static function activate(string $type, ?DocumentFormat $format, User $user): void
    {
        DB::transaction(function () use ($type, $format, $user) {
            if ($format?->isDraft()) {
                $format->update([
                    'status' => 'published',
                    'version' => (int) DocumentFormat::where('type', $type)->max('version') + 1,
                    'published_at' => now(),
                    'updated_by' => $user->id,
                ]);
            }
            DocumentFormatActivation::create(['type' => $type, 'document_format_id' => $format?->id, 'activated_by' => $user->id, 'activated_at' => now()]);
        });
        static::flush($format?->id);
    }

    public static function flush(?int $id = null): void
    {
        Cache::forget(self::CACHE_KEY);
        if ($id) {
            Cache::forget("document-format.{$id}");
        }
    }
}
