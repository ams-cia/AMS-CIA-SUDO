@props([
    'badge' => null,
    'title' => '',
    'description' => '',
    'icon' => null,
    'statLabel' => null,
    'statValue' => null,
    'statSubtext' => null,
])

<div class="ams-banner bg-citilinkDarkGreen shadow-lg mb-6 text-white relative transition-all duration-300 hover:shadow-xl border border-white/10 flex flex-row justify-between items-center gap-8" style="padding: 24px 32px; border-radius: 16px;">
    <!-- Subtle Ambient Background Glow (Isolated overflow-hidden wrapper to prevent clipping action dropdowns) -->
    <div class="absolute inset-0 overflow-hidden pointer-events-none" style="border-radius: 16px;">
        <div class="absolute -right-20 -top-20 w-80 h-80 bg-citilinkGreen/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -left-20 -bottom-20 w-60 h-60 bg-emerald-400/5 rounded-full blur-3xl pointer-events-none"></div>
        {{-- Ornamen 3D melayang (gaya di app.css: .ams-banner-orb) --}}
        <div class="ams-banner-orb ams-banner-orb-a"></div>
        <div class="ams-banner-orb ams-banner-orb-b"></div>
    </div>

    <!-- LEFT COLUMN: Badge (optional) + Title + Description -->
    <div class="z-10 relative flex-1 min-w-0 pr-4">
        <!-- Optional Badge Header -->
        @if($badge)
            <div class="flex items-center gap-1.5 mb-2">
                @if($icon)
                    <i class="{{ $icon }} text-citilinkGreen text-xs"></i>
                @endif
                <span class="text-[11px] uppercase tracking-wider text-citilinkGreen font-extrabold leading-none">{{ $badge }}</span>
            </div>
        @endif

        <!-- Welcome / Feature Title -->
        <h1 class="text-xl sm:text-2xl md:text-3xl font-extrabold text-white tracking-tight mb-2 leading-snug">
            {{ $title }}
        </h1>

        <!-- Description Subtitle -->
        @if($description || (isset($slot) && !$slot->isEmpty()))
            <p class="text-xs sm:text-sm text-gray-200 leading-relaxed font-normal max-w-2xl">
                {{ $description ?: $slot }}
            </p>
        @endif
    </div>

    <!-- RIGHT COLUMN: Actions / Right Widget / Stat Widget -->
    @if(isset($rightWidget))
        <div class="z-20 shrink-0 text-right pl-4">
            {{ $rightWidget }}
        </div>
    @elseif($statLabel && $statValue !== null)
        <div class="z-20 shrink-0 text-right pl-4">
            <p class="text-[11px] text-gray-300 uppercase tracking-wider font-semibold mb-1">{{ $statLabel }}</p>
            <div class="text-3xl sm:text-4xl font-black text-white tracking-tight mb-0.5 leading-none">{{ $statValue }}</div>
            @if($statSubtext)
                <p class="text-xs text-emerald-300 font-medium">{{ $statSubtext }}</p>
            @endif
        </div>
    @endif

    @if(isset($actions))
        <div class="z-20 shrink-0 flex items-center gap-3 pl-4 relative">
            {{ $actions }}
        </div>
    @endif
</div>
