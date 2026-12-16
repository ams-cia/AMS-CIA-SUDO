<!DOCTYPE html>
{{-- Halaman login portal Audit Khusus (Riksus): tersembunyi, bertema merah. Hanya akun ber-Akses Riksus. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="portal-riksus">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ config('app.name', 'AMS') }} - Audit Khusus</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800,900&display=swap" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Inter', sans-serif; }
        .riksus-photo {
            background-image: url('{{ asset('images/login-bg.jpg') }}');
            background-size: cover; background-position: center;
            filter: grayscale(.55) contrast(1.08) brightness(.7);
            animation: riksus-zoom 2.4s cubic-bezier(.2, .7, .2, 1) both;
        }
        .riksus-rise { animation: riksus-rise .8s cubic-bezier(.2, .7, .2, 1) both; }
        .riksus-card label { color: rgba(255, 255, 255, .92); }
        .logo-glow { filter: drop-shadow(0 0 1.5px rgba(255, 255, 255, .95)) drop-shadow(0 0 6px rgba(255, 255, 255, .7)); }
        @keyframes riksus-zoom { from { transform: scale(1.08); } to { transform: scale(1); } }
        @keyframes riksus-rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { .riksus-photo, .riksus-rise { animation: none; } }
    </style>
</head>
<body class="font-sans text-gray-900 antialiased overflow-x-hidden">
    <div class="relative min-h-screen bg-[#2a0a0a]">
        <div class="riksus-photo fixed inset-0" aria-hidden="true"></div>
        <div class="fixed inset-0 bg-gradient-to-br from-[#450a0a]/85 via-[#7f1d1d]/70 to-black/80" aria-hidden="true"></div>
        <div class="fixed inset-0 bg-[radial-gradient(ellipse_at_center,transparent_40%,rgba(0,0,0,0.5)_100%)]" aria-hidden="true"></div>

        <header class="absolute top-0 left-0 z-20 px-6 sm:px-10 lg:px-16 pt-6 sm:pt-8">
            <img src="{{ asset('images/logo.png') }}" alt="Citilink" class="logo-glow h-9 sm:h-10 w-auto">
        </header>

        <main class="relative z-10 min-h-screen flex items-center justify-center px-4 py-24">
            <div class="riksus-card riksus-rise w-full max-w-md rounded-3xl bg-gradient-to-b from-[#7f1d1d]/55 to-[#2a0a0a]/60 backdrop-blur-md shadow-2xl shadow-black/40 ring-1 ring-red-300/30 px-8 py-9">
                <div class="flex flex-col items-center text-center mb-7">
                    <div class="relative mb-4">
                        <div class="absolute -inset-2 rounded-[1.5rem] bg-red-500/40 blur-lg" aria-hidden="true"></div>
                        <div class="relative w-14 h-14 rounded-2xl bg-gradient-to-b from-[#b91c1c] via-[#991b1b] to-[#5f1111] ring-2 ring-red-300/70 flex items-center justify-center shadow-[0_8px_20px_rgba(60,0,0,0.55),inset_0_1px_0_rgba(255,255,255,0.25)]">
                            <i class="fa-solid fa-user-secret text-red-100 text-xl"></i>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-black/30 ring-1 ring-red-300/40 text-[10px] font-black uppercase tracking-[0.2em] text-red-200">
                        <i class="fa-solid fa-lock text-[9px]"></i> Rahasia
                    </span>
                    <h1 class="mt-3 text-[22px] font-extrabold text-white tracking-tight">Audit Khusus</h1>
                    <p class="mt-1 text-sm font-semibold text-red-100/90">Portal Pemeriksaan Khusus (Riksus)</p>
                    <span class="mt-3 h-1 w-12 rounded-full bg-gradient-to-r from-white/80 to-red-400" aria-hidden="true"></span>
                </div>

                @if (session('status'))
                    <div class="mb-4 rounded-lg bg-white/10 px-3.5 py-3 text-xs text-white">{{ session('status') }}</div>
                @endif
                @error('riksus')
                    <div class="mb-4 flex items-start gap-2 rounded-lg border border-red-300/60 bg-red-950/60 px-3.5 py-3 text-xs text-red-100">
                        <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                        <span>{{ $message }}</span>
                    </div>
                @enderror

                <a href="{{ route('riksus.login.microsoft') }}"
                    class="w-full flex items-center justify-center gap-3 rounded-lg bg-gradient-to-b from-[#b91c1c] via-[#991b1b] to-[#6b1414] hover:from-[#dc2626] hover:via-[#b91c1c] hover:to-[#7f1d1d] px-4 py-3.5 text-sm font-bold text-white shadow-[0_10px_24px_rgba(40,0,0,0.55),inset_0_1px_0_rgba(255,255,255,0.22)] ring-2 ring-red-300/70 transition hover:-translate-y-0.5 focus:outline-none focus:ring-2 focus:ring-red-200 focus:ring-offset-2">
                    <span class="flex items-center justify-center w-7 h-7 rounded-md bg-white shadow-sm">
                        <svg class="w-4 h-4" viewBox="0 0 21 21" aria-hidden="true">
                            <rect x="1" y="1" width="9" height="9" fill="#f25022" />
                            <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
                            <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
                            <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
                        </svg>
                    </span>
                    Masuk dengan Microsoft Account
                </a>

                <p class="mt-4 text-[11px] text-white/80 text-center leading-relaxed">
                    Khusus akun yang diberi Akses Audit Khusus oleh Super Admin. Sesi portal Reguler yang sedang terbuka akan diakhiri.
                </p>

                @if (config('auth.password_login'))
                    <details class="mt-6 group" @if ($errors->hasAny(['email', 'password'])) open @endif>
                        <summary class="flex items-center justify-center gap-1.5 cursor-pointer select-none text-[11px] font-semibold text-white/85 hover:text-white list-none">
                            <i class="fa-solid fa-key text-[10px]"></i> Masuk dengan email &amp; password
                            <i class="fa-solid fa-chevron-down text-[9px] transition group-open:rotate-180"></i>
                        </summary>
                        <form method="POST" action="{{ route('riksus.login.store') }}" class="mt-4 space-y-4">
                            @csrf
                            <div>
                                <label for="email" class="block text-xs font-semibold mb-1">Email</label>
                                <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
                                    class="block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm shadow-sm bg-white focus:border-red-700 focus:ring-red-400">
                                <x-input-error :messages="$errors->get('email')" class="mt-2" />
                            </div>
                            <div>
                                <label for="password" class="block text-xs font-semibold mb-1">Password</label>
                                <input id="password" type="password" name="password" required autocomplete="current-password"
                                    class="block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm shadow-sm bg-white focus:border-red-700 focus:ring-red-400">
                                <x-input-error :messages="$errors->get('password')" class="mt-2" />
                            </div>
                            <button type="submit" class="w-full rounded-lg bg-[#991b1b] hover:bg-[#7f1d1d] px-4 py-2.5 text-sm font-semibold text-white shadow-md transition">
                                Masuk
                            </button>
                        </form>
                    </details>
                @endif
            </div>
        </main>

        <footer class="absolute bottom-0 inset-x-0 pb-6 text-[11px] text-white/70 text-center z-10">
            &copy; {{ date('Y') }} PT Citilink Indonesia &middot; Internal Audit &middot; Audit Khusus
        </footer>
    </div>
</body>
</html>
