{{-- Tab menu Daftar Temuan Sementara: daftar temuan DTS | Bank Temuan (referensi temuan lintas engagement) --}}
@php
    $tabs = [
        'list' => ['label' => 'Daftar Temuan', 'icon' => 'fa-list-check', 'url' => route('findings.index')],
        'bank' => ['label' => 'Bank Temuan', 'icon' => 'fa-building-columns', 'url' => route('findings.bank')],
    ];
@endphp
<nav class="mb-5 flex flex-wrap items-center gap-2" aria-label="Tab Daftar Temuan Sementara">
    @foreach ($tabs as $key => $tab)
        <a href="{{ $tab['url'] }}" @if ($active === $key) aria-current="page" @endif
            class="px-3 py-2 rounded-lg text-[13px] font-semibold border transition inline-flex items-center gap-2 {{ $active === $key ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen' }}">
            <i class="fa-solid {{ $tab['icon'] }} text-xs"></i> {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
