{{-- Isi rekomendasi per butir ("1. ...", "2. ..."); penanda "(usulan tambahan)" dijadikan label kecil di akhir butir. Variabel: $text --}}
@php
    $items = collect(preg_split('/\R/u', trim((string) $text)))->map(fn ($line) => trim($line))->filter()->values()
        ->map(function ($line) {
            preg_match('/^(\d+)[.)]\s*(.*)$/su', $line, $m);
            $body = $m ? $m[2] : $line;
            $extra = (bool) preg_match('/^\(usulan tambahan\)\s*/iu', $body);

            return ['no' => $m[1] ?? null, 'text' => $extra ? preg_replace('/^\(usulan tambahan\)\s*/iu', '', $body) : $body, 'extra' => $extra];
        });
@endphp
@if ($items->isEmpty())
    <p class="text-sm text-gray-400 italic">Belum ada isi rekomendasi.</p>
@else
    <ol class="space-y-3">
        @foreach ($items as $item)
            <li class="flex items-start gap-3">
                @if ($item['no'])
                    <span class="shrink-0 w-6 h-6 rounded-full bg-citilinkDarkGreen text-white text-[11px] font-bold flex items-center justify-center mt-0.5">{{ $item['no'] }}</span>
                @else
                    <span class="shrink-0 w-6 flex justify-center mt-2"><span class="w-1.5 h-1.5 rounded-full bg-gray-300"></span></span>
                @endif
                <p class="text-sm text-gray-800 leading-relaxed text-justify">
                    {{ $item['text'] }}
                    @if ($item['extra'])
                        <span class="inline-flex px-1.5 py-0.5 ml-1 rounded bg-amber-50 border border-amber-200 text-amber-700 text-[10px] font-bold align-middle whitespace-nowrap">Usulan tambahan</span>
                    @endif
                </p>
            </li>
        @endforeach
    </ol>
@endif
