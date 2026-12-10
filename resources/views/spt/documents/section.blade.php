{{-- Satu bagian isi SPT (Menimbang / Memperhatikan / Untuk) pada format hasil menu Perubahan Format Surat --}}
@php $style = \App\Models\Spt::SECTION_STYLES[$field]; @endphp
<div style="position: relative">@if ($canEdit)<span class="spt-edit-anchor">@include('spt.documents.edit-button', ['field' => $field])</span>@endif<div class="{{ $class }}" data-section="{{ $field }}" data-raw="{{ $spt->{$field} }}" @if ($canEdit) x-show="editing !== '{{ $field }}'" @endif>@include('spt.documents.text', ['text' => $spt->{$field}, 'style' => $style])</div>
@if ($canEdit) @include('spt.partials.section-editor', ['field' => $field]) @endif
</div>
