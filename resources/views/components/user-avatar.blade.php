{{--
    Avatar user: foto profil jika ada, inisial nama sebagai fallback.
    Atribut `live` = ikut berubah otomatis saat profil disimpan (Alpine store "account").
    Contoh: <x-user-avatar :user="$user" live class="h-9 w-9 rounded-full text-xs" />
--}}
@props(['user' => null, 'live' => false])

@php
    $photo = $user?->profile_photo_url;
    $initials = $user?->initials ?? '?';
    $alt = 'Foto profil '.($user?->name ?? '');
@endphp

<span {{ $attributes->merge(['class' => 'relative inline-flex shrink-0 select-none items-center justify-center overflow-hidden bg-gradient-to-br from-citilinkDarkGreen to-emerald-600 font-bold uppercase leading-none text-white']) }}>
    @if ($live)
        <span aria-hidden="true" x-text="$store.account.initials">{{ $initials }}</span>
        <img @if ($photo) src="{{ $photo }}" @else style="display: none" @endif
            :src="$store.account.photo_url" x-show="$store.account.photo_url"
            alt="{{ $alt }}" class="absolute inset-0 h-full w-full object-cover">
    @else
        <span aria-hidden="true">{{ $initials }}</span>
        @if ($photo)
            <img src="{{ $photo }}" alt="{{ $alt }}" loading="lazy" onerror="this.remove()"
                class="absolute inset-0 h-full w-full object-cover">
        @endif
    @endif
</span>
