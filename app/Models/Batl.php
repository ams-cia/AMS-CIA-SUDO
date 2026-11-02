<?php

namespace App\Models;

use App\Models\Concerns\SptApprovalDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Berita Acara Tindak Lanjut (BATL) per SPT.
 * Alur: Draft BATL disusun Penyelia SPT → diajukan → disetujui Penanggungjawab SPT (atau dikembalikan dengan catatan).
 */
class Batl extends Model
{
    use SptApprovalDocument;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tanggal_batl' => 'date',
            'approved_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /** Nomor BATL/IA/YYYY/NNN. */
    public static function nextNumber(): string
    {
        $number = static::count();
        do {
            $code = 'BATL/IA/'.date('Y').'/'.sprintf('%03d', ++$number);
        } while (static::where('nomor_batl', $code)->exists());

        return $code;
    }

    /** Rekomendasi atas seluruh temuan (DTS) SPT ini beserta status tindak lanjutnya. */
    public function recommendations(): Collection
    {
        return Recommendation::with('finding')->whereHas('finding', fn ($query) => $query->where('spt_id', $this->spt_id))->orderBy('rec_code')->get();
    }
}
