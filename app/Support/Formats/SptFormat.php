<?php

namespace App\Support\Formats;

use App\Models\Spt;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Surat Perintah Tugas (DA-001SPT PKPT, DA-002SPT Desk Audit, DA-003SPT Special Audit). */
class SptFormat extends FormatType
{
    public function __construct(string $key, public readonly string $code)
    {
        parent::__construct($key);
    }

    /** Kunci jenis format untuk SPT (null = tipe tanpa format resmi). */
    public static function keyFor(Spt $spt): ?string
    {
        return ['DA-001SPT' => 'spt-001', 'DA-002SPT' => 'spt-002', 'DA-003SPT' => 'spt-003'][$spt->documentType()] ?? null;
    }

    public function label(): string
    {
        return 'SPT '.Spt::OFFICIAL_LAYOUTS[$this->code]['label'].' ('.$this->code.')';
    }

    public function group(): string
    {
        return 'spt';
    }

    public function template(): string
    {
        return 'spt';
    }

    public function starter(): array
    {
        $starter = parent::starter();
        $layout = Spt::OFFICIAL_LAYOUTS[$this->code];
        $starter['content']['parts']['isi'] = strtr($starter['content']['parts']['isi'], [
            '[[SIGNER]]' => $layout['signer'],
            '[[GAP]]' => $layout['gap_after_mengingat'] ? '<div class="spt-gap">&nbsp;</div>' : '',
        ]);

        return $starter;
    }

    public function fields(): array
    {
        return [
            'nomor_surat' => ['label' => 'Nomor Surat', 'group' => 'Identitas Surat', 'sample' => 'CITILINK/JKTDZQG/ST-001/2026', 'required' => true, 'aliases' => ['nomor', 'no surat']],
            'perihal' => ['label' => 'Perihal', 'group' => 'Identitas Surat', 'sample' => 'Pemeriksaan Keamanan Informasi'],
            'tipe_spt' => ['label' => 'Tipe SPT', 'group' => 'Identitas Surat', 'sample' => $this->code],
            'divisi' => ['label' => 'Group Divisi', 'group' => 'Identitas Surat', 'sample' => 'Information Technology Group'],
            'tanggal_surat' => ['label' => 'Tanggal Surat', 'group' => 'Identitas Surat', 'sample' => '01 Januari 2026', 'aliases' => ['pada tanggal', 'tanggal']],
            'tanggal_mulai' => ['label' => 'Tanggal Mulai', 'group' => 'Identitas Surat', 'sample' => '05 Januari 2026'],
            'tanggal_selesai' => ['label' => 'Tanggal Selesai', 'group' => 'Identitas Surat', 'sample' => '30 April 2026'],
            'lokasi' => ['label' => 'Dikeluarkan di (lokasi)', 'group' => 'Identitas Surat', 'sample' => 'Tangerang', 'aliases' => ['dikeluarkan di']],
            'menimbang' => ['label' => 'Isi Menimbang', 'group' => 'Isi Surat', 'block' => true, 'required' => true, 'sample' => "a. Contoh butir menimbang pertama.\nb. Contoh butir menimbang kedua.", 'aliases' => ['menimbang']],
            'memperhatikan' => ['label' => 'Isi Memperhatikan', 'group' => 'Isi Surat', 'block' => true, 'required' => true, 'sample' => "a. Contoh butir memperhatikan pertama.\nb. Contoh butir memperhatikan kedua.", 'aliases' => ['memperhatikan', 'mengingat']],
            'untuk' => ['label' => 'Isi Untuk', 'group' => 'Isi Surat', 'block' => true, 'required' => true, 'sample' => 'Contoh uraian penugasan yang dilaksanakan oleh tim pemeriksa.', 'aliases' => ['untuk', 'memutuskan']],
            'penanggungjawab' => ['label' => 'Nama Penanggungjawab', 'group' => 'Tim Pemeriksa', 'sample' => 'Nama Penanggungjawab', 'required' => true, 'aliases' => ['penanggungjawab', 'penanggung jawab']],
            'penyelia' => ['label' => 'Nama Penyelia', 'group' => 'Tim Pemeriksa', 'sample' => 'Nama Penyelia', 'required' => true, 'aliases' => ['penyelia']],
            'ketua_tim' => ['label' => 'Nama Ketua Tim', 'group' => 'Tim Pemeriksa', 'sample' => 'Nama Ketua Tim', 'required' => true, 'aliases' => ['ketua tim']],
            'semua_anggota' => ['label' => 'Seluruh Anggota Tim (satu baris)', 'group' => 'Tim Pemeriksa', 'sample' => 'Anggota Pertama, Anggota Kedua'],
            'anggota.nama' => ['label' => 'Nama Anggota Tim', 'group' => 'Pengulangan: Anggota Tim', 'sample' => 'Anggota Tim #', 'aliases' => ['anggota tim']],
            'anggota.nomor' => ['label' => 'Nomor Urut Anggota', 'short' => 'No', 'group' => 'Pengulangan: Anggota Tim', 'sample' => '#'],
            'tanda_tangan' => ['label' => 'Nama & Jabatan Penanda Tangan', 'group' => 'Tanda Tangan', 'block' => true, 'raw' => true, 'option' => 'Jabatan penanda tangan'],
            'ditugaskan_oleh' => ['label' => 'Ditugaskan Oleh (nama saja)', 'group' => 'Tanda Tangan', 'sample' => 'Nama Penanda Tangan'],
        ];
    }

    public function loops(): array
    {
        return ['anggota' => ['label' => 'Anggota Tim']];
    }

    public function defaults(): array
    {
        return ['paper' => 'A4', 'orientation' => 'portrait', 'margin' => ['top' => 37.5, 'right' => 20.1, 'bottom' => 17.8, 'left' => 21.1],
            'header_top' => 11.1, 'footer_bottom' => 8, 'header' => 'all', 'footer' => 'all', 'font' => 'Arial', 'size' => 10, 'line' => 1.15];
    }

    public function bodyClass(string $part): string
    {
        return 'spt-paper';
    }

    public function rootClass(): string
    {
        return 'spt-fmt';
    }

    public function rootAttributes(): array
    {
        return ['data-spt-document' => ''];
    }

    public function paginatedClass(): string
    {
        return 'spt-paginated';
    }

    public function styleView(): string
    {
        return 'spt.documents.styles';
    }

    public function approvedAt(): CarbonInterface|false|null
    {
        return $this->doc->status === 'APPROVED' ? $this->doc->approved_at : false;
    }

    public function previewDocuments(): Collection
    {
        return Spt::where('tipe_spt', $this->code)->latest('id')->limit(40)->get(['id', 'nomor_surat', 'perihal'])
            ->mapWithKeys(fn (Spt $spt) => [$spt->id => $spt->nomor_surat.' — '.$spt->perihal]);
    }

    public function bindPreview(int $id): ?static
    {
        $spt = Spt::with(['department', 'penanggungjawab', 'penyelia', 'ketuaTim', 'anggotaTim'])->find($id);

        return $spt ? $this->bind($spt) : null;
    }

    protected function list(string $loop, array $items): array
    {
        $members = $this->doc->anggotaTim ?? collect();

        return $members->isEmpty() ? [null] : $members->values()->all();
    }

    protected function resolve(string $key, array $items, ?string $option): Value
    {
        $spt = $this->doc;
        $person = fn ($user) => Value::text($user?->formatted_name ?? '-');

        return match ($key) {
            'nomor_surat', 'perihal', 'tipe_spt', 'ditugaskan_oleh' => Value::text($spt->{$key}),
            'divisi' => Value::text($spt->department?->name),
            'tanggal_surat', 'tanggal_mulai', 'tanggal_selesai' => Value::text($this->date($spt->{$key})),
            'lokasi' => Value::text($spt->lokasi ?: 'Tangerang'),
            'menimbang' => $this->section('menimbang', 'spt-list-wide'),
            'memperhatikan' => $this->section('mengingat'),
            'untuk' => $this->section('memutuskan'),
            'penanggungjawab' => $person($spt->penanggungjawab),
            'penyelia' => $person($spt->penyelia),
            'ketua_tim' => $person($spt->ketuaTim),
            'semua_anggota' => Value::text(($spt->anggotaTim ?? collect())->map(fn ($user) => $user->formatted_name)->implode(', ')),
            'anggota.nama' => $person($items['anggota']['item'] ?? null),
            'anggota.nomor' => Value::text(($items['anggota']['index'] ?? 0) + 1),
            'tanda_tangan' => Value::raw(view('spt.documents.signature', ['name' => $spt->ditugaskan_oleh, 'title' => $option ?: Spt::OFFICIAL_LAYOUTS[$this->code]['signer'],
                'dots' => Spt::OFFICIAL_LAYOUTS[$this->code]['signature_dots']])->render()),
            default => Value::text(''),
        };
    }

    protected function sampleHtml(string $key, ?string $option): ?string
    {
        return '<p style="font-weight: 700; text-decoration: underline">NAMA PENANDA TANGAN</p><p style="font-weight: 700">'.e($option ?: Spt::OFFICIAL_LAYOUTS[$this->code]['signer']).'</p>';
    }

    /** Isi Menimbang / Memperhatikan / Untuk beserta tombol & editor Penyelia pada halaman review. */
    private function section(string $field, string $class = ''): Value
    {
        return Value::raw(view('spt.documents.section', ['spt' => $this->doc, 'field' => $field, 'class' => $class, 'review' => $this->options['review'] ?? ['canEdit' => false],
            'canEdit' => $this->options['canEdit'] ?? false])->render());
    }
}
