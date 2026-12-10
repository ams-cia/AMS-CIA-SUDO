{{-- Titik keputusan (◇) pada flowchart alur audit. Parameter: $decision [question, back, backLabel]; $compact = hanya ◇ di panah (teks ada di kotak tahap). --}}
<span class="fc-decision" data-flow-decision title="{{ $decision['question'] }} — {{ $decision['back'] }} {{ $decision['backLabel'] }}">
    @unless ($compact ?? false)<span class="fc-decision-q">{{ $decision['question'] }}</span>@endunless
    <span class="fc-diamond"><i class="fa-solid fa-question"></i></span>
    @unless ($compact ?? false)<span class="fc-back" title="Tidak: kembali ke tahap sebelumnya">{{ $decision['back'] }} {{ $decision['backLabel'] }}</span>@endunless
</span>
