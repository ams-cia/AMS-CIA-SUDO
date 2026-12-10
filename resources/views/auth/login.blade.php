<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @error('microsoft')
        <div class="mb-4 flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3.5 py-3 text-xs text-red-700">
            <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
            <span>{{ $message }}</span>
        </div>
    @enderror

    <!-- Login utama: akun Microsoft (Entra ID) -->
    <a href="{{ route('login.microsoft') }}"
        class="w-full flex items-center justify-center gap-3 rounded-lg bg-gradient-to-b from-[#007a69] via-citilinkDarkGreen to-[#00433a] hover:from-[#008a76] hover:via-[#00695b] hover:to-[#004d43] px-4 py-3.5 text-sm font-bold text-white shadow-[0_10px_24px_rgba(0,40,34,0.55),inset_0_1px_0_rgba(255,255,255,0.22)] hover:shadow-[0_12px_30px_rgba(0,40,34,0.65),0_0_0_4px_rgba(162,214,89,0.25)] ring-2 ring-citilinkGreen/80 transition hover:-translate-y-0.5 focus:outline-none focus:ring-2 focus:ring-citilinkGreen focus:ring-offset-2">
        <span class="flex items-center justify-center w-7 h-7 rounded-md bg-white shadow-sm">
            <svg class="w-4 h-4" viewBox="0 0 21 21" aria-hidden="true">
                <rect x="1" y="1" width="9" height="9" fill="#f25022" />
                <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
                <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
                <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
            </svg>
        </span>
        Sign in with Microsoft Account
    </a>

    <p class="mt-4 text-[11px] text-white/80 text-center leading-relaxed">
        Gunakan akun Microsoft Citilink Anda. Akun didaftarkan oleh Super Admin AMS.
    </p>

    @if (config('auth.password_login'))
        {{-- Login darurat dengan email & password (AUTH_PASSWORD_LOGIN=true) --}}
        <details class="mt-6 group" @if ($errors->hasAny(['email', 'password'])) open @endif>
            <summary class="flex items-center justify-center gap-1.5 cursor-pointer select-none text-[11px] font-semibold text-white/85 hover:text-white list-none">
                <i class="fa-solid fa-key text-[10px]"></i> Masuk dengan email &amp; password
                <i class="fa-solid fa-chevron-down text-[9px] transition group-open:rotate-180"></i>
            </summary>

            <form method="POST" action="{{ route('login') }}" class="mt-4 space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-semibold text-gray-700 mb-1">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
                        class="block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm shadow-sm bg-white focus:border-citilinkDarkGreen focus:ring-citilinkGreen">
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <div>
                    <label for="password" class="block mb-1 text-xs font-semibold text-gray-700">Password</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password"
                        class="block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm shadow-sm bg-white focus:border-citilinkDarkGreen focus:ring-citilinkGreen">
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                {{-- Ingat saya (kiri) & Lupa password (kanan) sebaris di bawah isian Password --}}
                <div class="flex items-center justify-between gap-3">
                    <label for="remember_me" class="flex items-center cursor-pointer">
                        <input id="remember_me" type="checkbox" name="remember" class="rounded border-gray-300 text-citilinkDarkGreen shadow-sm focus:ring-citilinkGreen w-4 h-4">
                        <span class="ml-2 text-xs text-white/90">Ingat saya</span>
                    </label>
                    <a class="text-xs text-citilinkGreen hover:text-white font-semibold transition" href="{{ route('password.request') }}">Lupa password?</a>
                </div>

                <button type="submit" class="w-full rounded-lg bg-citilinkDarkGreen hover:bg-[#004a40] px-4 py-2.5 text-sm font-semibold text-white shadow-md transition">
                    Masuk
                </button>
            </form>
        </details>
    @endif
</x-guest-layout>
