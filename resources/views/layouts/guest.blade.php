<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'AMS') }} - Login</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800,900&display=swap" rel="stylesheet" />
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            body { font-family: 'Inter', sans-serif; }

            /* Foto latar; ganti file di public/images/login-bg.jpg (disarankan lebar >= 1920 px) */
            .login-photo {
                background-image: url('{{ asset('images/login-bg.jpg') }}');
                background-size: cover;
                background-position: center;
                filter: saturate(1.12) contrast(1.06);
                transform-origin: center;
                animation: login-zoom 2.4s cubic-bezier(.2, .7, .2, 1) both;
            }

            .login-rise { animation: login-rise .8s cubic-bezier(.2, .7, .2, 1) both; }

            /* Logo tanpa kotak: bayangan gradasi putih agar logo hijau terbaca di atas foto */
            .logo-glow { filter: drop-shadow(0 0 1.5px rgba(255, 255, 255, .95)) drop-shadow(0 0 6px rgba(255, 255, 255, .7)) drop-shadow(0 0 16px rgba(255, 255, 255, .45)); }
            .logo-halo { background: radial-gradient(closest-side, rgba(255, 255, 255, .55), rgba(255, 255, 255, .18) 60%, transparent); }

            /* Kartu kaca transparan: teks bawaan komponen (abu-abu, hijau, merah) diganti warna terang agar terbaca di atas foto */
            .login-card label, .login-card .text-gray-600, .login-card .text-gray-700 { color: rgba(255, 255, 255, .92); }
            .login-card .text-green-600 { color: #d4f5a6; }
            .login-card .text-red-600 { color: #fecaca; }

            /* Kartu menyesuaikan tinggi layar (mis. saat browser di-zoom): jarak & padding menyusut, ikon disembunyikan
               pada layar sangat pendek; bila tetap tidak muat, halaman di-scroll sementara foto latar tetap diam */
            .login-main { padding-block: clamp(4.75rem, 12vh, 6rem); }
            .login-card { padding: clamp(1.25rem, 4.5vh, 2.5rem) clamp(1.5rem, 5vw, 2.5rem); }
            .login-head { margin-bottom: clamp(1rem, 3.5vh, 2rem); }
            .login-badge { margin-bottom: clamp(.75rem, 2.2vh, 1.25rem); }

            @media (max-height: 560px) {
                .login-badge { display: none; }
            }

            /* Layar sangat luas (browser di-zoom out / monitor besar): kartu ikut membesar agar proporsinya tetap */
            @media (min-width: 1800px) and (min-height: 1000px) {
                .login-card { zoom: 1.15; }
            }

            @media (min-width: 2400px) and (min-height: 1250px) {
                .login-card { zoom: 1.35; }
            }

            @keyframes login-zoom { from { transform: scale(1.08); } to { transform: scale(1); } }
            @keyframes login-rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }

            @media (prefers-reduced-motion: reduce) {
                .login-photo, .login-rise { animation: none; }
            }
        </style>
    </head>
    <body class="font-sans text-gray-900 antialiased overflow-x-hidden">
        <div class="relative min-h-screen bg-[#06302a]">
            <!-- Latar: foto pesawat + lapisan hitam tipis dan vinyet lembut di tepi (kartu di tengah lebih menonjol) -->
            <div class="login-photo fixed inset-0" aria-hidden="true"></div>
            <div class="fixed inset-0 bg-black/20" aria-hidden="true"></div>
            <div class="fixed inset-0 bg-[radial-gradient(ellipse_at_center,transparent_45%,rgba(0,0,0,0.35)_100%)]" aria-hidden="true"></div>
            <div class="fixed inset-x-0 bottom-0 h-1/5 bg-gradient-to-t from-black/35 to-transparent" aria-hidden="true"></div>

            <!-- Header: logo (melayang, tidak menggeser posisi kartu) -->
            <header class="absolute top-0 left-0 z-20 px-6 sm:px-10 lg:px-16 pt-6 sm:pt-8">
                <span class="relative inline-flex items-center">
                    <span class="logo-halo absolute -inset-x-8 -inset-y-6" aria-hidden="true"></span>
                    <img src="{{ asset('images/logo.png') }}" alt="Citilink" class="logo-glow relative h-9 sm:h-10 w-auto">
                </span>
            </header>

            <div class="relative z-10">
                <main class="login-main min-h-screen flex items-center justify-center px-4">
                    <!-- Kartu login -->
                    <div class="login-card login-rise w-full max-w-md rounded-3xl bg-gradient-to-b from-[#005b4f]/45 to-[#00302a]/40 backdrop-blur-md shadow-2xl shadow-black/30 ring-1 ring-white/30">
                        <div class="login-head flex flex-col items-center text-center">
                            <div class="login-badge relative">
                                <div class="absolute -inset-2 rounded-[1.5rem] bg-citilinkGreen/45 blur-lg" aria-hidden="true"></div>
                                <div class="relative w-14 h-14 rounded-2xl bg-gradient-to-b from-[#007a69] via-citilinkDarkGreen to-[#00433a] shadow-[0_8px_20px_rgba(0,40,34,0.55),inset_0_1px_0_rgba(255,255,255,0.25)] ring-2 ring-citilinkGreen/80 flex items-center justify-center">
                                    <i class="fa-solid fa-shield-halved text-citilinkGreen text-xl drop-shadow-[0_0_6px_rgba(162,214,89,0.6)]"></i>
                                </div>
                            </div>
                            <h1 class="text-[22px] font-extrabold text-white tracking-tight drop-shadow-[0_2px_8px_rgba(0,0,0,0.35)]">CIA Citilink Internal Audit</h1>
                            <p class="mt-1.5 text-sm font-semibold text-white/90 drop-shadow-[0_1px_4px_rgba(0,0,0,0.35)]">Audit Management System</p>
                            <span class="mt-3 h-1 w-12 rounded-full bg-gradient-to-r from-white/80 to-citilinkGreen" aria-hidden="true"></span>
                        </div>

                        {{ $slot }}
                    </div>
                </main>

                <footer class="absolute bottom-0 inset-x-0 pb-6 text-[11px] text-white/80 text-center">
                    &copy; {{ date('Y') }} PT Citilink Indonesia &middot; Internal Audit
                </footer>
            </div>
        </div>
    </body>
</html>
