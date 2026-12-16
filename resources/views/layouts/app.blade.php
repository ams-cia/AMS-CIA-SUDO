<!DOCTYPE html>
@php
    $userPreferences = Auth::user()?->preferenceSettings() ?? \App\Models\User::DEFAULT_PREFERENCES;
    // Backend Super Admin (rute backend.*): sidebar & judul header berbeda dari front end
    $isBackend = request()->routeIs('backend.*');
    // Portal Audit Khusus (Riksus): tema merah (html.portal-riksus, app.css) & menu ringkas
    $isRiksus = \App\Support\Portal::isRiksus();
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $userPreferences['theme'] }}" @class(['portal-riksus' => $isRiksus])>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'AMS Citilink') }}{{ $isRiksus ? ' - Audit Khusus' : '' }}</title>

    @include('layouts.partials.head')
</head>

<body class="font-sans antialiased text-gray-800 bg-[#f8fafc] flex h-screen overflow-hidden">

    @include('layouts.partials.sidebar')

    <!-- Main Content Wrapper -->
    <div class="ams-shell flex-1 flex flex-col min-w-0 bg-[#f8fafc]">
        @include('layouts.partials.header')

        <!-- Page Content -->
        {{-- <x-app-layout form3d> → tampilan form 3D (resources/css/app.css, FORM 3D) --}}
        <main class="ams-main flex-1 overflow-y-auto p-6 scrollbar-thin{{ $attributes->has('form3d') ? ' ams-form3d' : '' }}">
            {{ $slot }}
        </main>
    </div>

    <!-- ==================== HEADER INTERACTIVE MODALS ==================== -->
    @include('layouts.partials.modals.profile')
    @include('layouts.partials.modals.settings')
    @include('layouts.partials.modals.help')
    @include('layouts.partials.modals.logout')
    @include('layouts.partials.upload-overlay')
    @include('layouts.partials.confirm-dialog')

    {{-- Satu tag <script> untuk semua skrip header agar konstanta & fungsi tetap berbagi lingkup seperti semula --}}
    <script>
        @include('layouts.partials.scripts.helpers')
        @include('layouts.partials.scripts.profile')
        @include('layouts.partials.scripts.settings')
        @include('layouts.partials.scripts.notifications')
        @include('layouts.partials.scripts.search')
    </script>
    <script>
        // Shell aplikasi berukuran layar penuh: hanya <main> yang boleh di-scroll.
        // Cegah dokumen ikut tergulir (mis. saat input file tersembunyi difokuskan) agar tampilan tidak terpotong.
        window.addEventListener('scroll', function () {
            if (window.scrollX || window.scrollY) window.scrollTo(0, 0);
        }, { passive: true });
    </script>
</body>

</html>
