{{-- Baris Data Dokumen: [['label', 'value', 'target' => selector dokumen, 'item' => key item | null, 'mark', 'tone']] (item null = selalu tampil) --}}
@props(['rows', 'active'])
@foreach ($rows as $row)
    @php $value = trim(preg_replace('~\s+~u', ' ', \App\Support\ReviewText::plain($row['value'] ?? null))); @endphp
    <button type="button" class="rvw-field" data-target="{{ $row['target'] ?? '' }}" data-rvw-jump
        @isset($row['item']) data-rvw-item="{{ $row['item'] }}" @if ((string) $row['item'] !== (string) $active) hidden @endif @endisset
        @empty($row['target']) disabled @endempty>
        <span class="rvw-field-mark is-{{ $row['tone'] ?? 'info' }}">@isset($row['mark'])<span class="rvw-mark"><b>{{ $row['mark'] }}</b></span>@endisset</span>
        <span class="rvw-field-label">{{ $row['label'] }}</span>
        <i class="fa-regular fa-eye" aria-hidden="true"></i>
        <span class="rvw-field-value{{ $value === '' ? ' is-empty' : '' }}" title="{{ \Illuminate\Support\Str::limit($value, 400) }}">{{ $value === '' ? 'Belum diisi' : \Illuminate\Support\Str::limit($value, 220) }}</span>
    </button>
@endforeach
