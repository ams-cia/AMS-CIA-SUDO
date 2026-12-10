<x-app-layout form3d>
    @include('workdays.partials.banner')

    <div class="max-w-5xl mx-auto space-y-6">
        @isset($calendarError)
            <div class="bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 rounded-xl p-4 text-sm text-amber-900 flex items-start gap-3">
                <i class="fa-solid fa-triangle-exclamation mt-0.5 text-amber-600"></i>
                <div>
                    <p class="font-bold">{{ $calendarError }}</p>
                    <a href="{{ route('calendar.index', ['year' => $missingYear]) }}" class="mt-1 inline-flex items-center gap-1 text-xs font-bold text-citilinkDarkGreen hover:underline">
                        Buka Kalender Kerja {{ $missingYear }} <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </a>
                </div>
            </div>
        @endisset

        @include('workdays.partials.form')

    </div>
</x-app-layout>
