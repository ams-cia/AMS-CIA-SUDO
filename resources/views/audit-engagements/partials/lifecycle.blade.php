{{-- Stepper alur engagement 1–7 (SPT → AP → KKP → DTS → LHA → EXSUM → MTL):
     selesai = hijau (centang), aktif = hijau tua, berikutnya = abu-abu bernomor. Closed = semua tahap selesai. --}}
@php
    $stages = \App\Models\AuditEngagement::STAGES;
    $currentIndex = $engagement->stageIndex();
    $large = $large ?? false;
@endphp
<div class="overflow-x-auto">
    <ol class="flex items-start {{ $large ? 'min-w-[46rem]' : 'min-w-[36rem]' }}">
        @foreach (array_keys($stages) as $index => $stage)
            @php
                $state = $index < $currentIndex ? 'done' : ($index === $currentIndex ? 'current' : 'todo');
                $meta = $stages[$stage];
                $reached = $engagement->reachedAt($stage);
            @endphp
            <li class="relative flex-1 flex flex-col items-center text-center"
                title="{{ $index + 1 }}. {{ $meta['label'] }} ({{ $meta['code'] }}) — {{ $meta['description'] }}{{ $reached && $state !== 'todo' ? ' (' . \Carbon\Carbon::parse($reached)->locale('id')->translatedFormat('d M Y') . ')' : '' }}">
                @if (! $loop->last)
                    <span data-step-line="{{ $index < $currentIndex ? 'done' : 'todo' }}" class="eng-step-line absolute {{ $large ? 'top-[1.125rem]' : 'top-[0.875rem]' }} left-1/2 w-full h-0.5 {{ $index < $currentIndex ? 'bg-green-600' : 'bg-gray-200' }}"></span>
                @endif
                <span data-step-state="{{ $state }}" class="eng-step-dot relative z-10 {{ $large ? 'w-9 h-9 text-xs' : 'w-7 h-7 text-[11px]' }} rounded-full flex items-center justify-center border-2 font-black
                    {{ $state === 'done' ? 'bg-green-600 border-green-600 text-white' : ($state === 'current' ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white ring-4 ring-citilinkDarkGreen/15' : 'bg-gray-50 border-gray-200 text-gray-400') }}">
                    @if ($state === 'done')
                        <i class="fa-solid fa-check text-[11px]"></i>
                    @else
                        {{ $index + 1 }}
                    @endif
                </span>
                @if ($large)
                    <span class="mt-1.5 px-1 text-[11px] leading-tight {{ $state === 'current' ? 'font-bold text-gray-900' : ($state === 'done' ? 'text-gray-700' : 'text-gray-400') }}">{{ $meta['label'] }}</span>
                    <span class="text-[10px] font-semibold {{ $state === 'todo' ? 'text-gray-300' : 'text-gray-500' }}">({{ $meta['code'] }})</span>
                    @if ($reached && $state !== 'todo')
                        <span class="text-[9px] text-gray-400">{{ \Carbon\Carbon::parse($reached)->locale('id')->translatedFormat('d M Y') }}</span>
                    @endif
                @else
                    <span class="mt-1.5 px-0.5 text-[10px] leading-tight {{ $state === 'current' ? 'font-bold text-gray-900' : ($state === 'done' ? 'text-gray-600' : 'text-gray-400') }}">{{ $meta['short'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</div>
