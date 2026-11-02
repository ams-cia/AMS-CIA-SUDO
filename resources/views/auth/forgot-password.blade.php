<x-guest-layout>
    <div class="mb-4 text-sm text-gray-600 leading-relaxed">
        Lupa password login darurat? Masukkan email akun Anda, kami akan mengirimkan tautan untuk membuat password baru.
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-primary-button class="w-full mt-5">
            Kirim Tautan Reset Password
        </x-primary-button>

        <a href="{{ route('login') }}" class="mt-4 flex items-center justify-center gap-1.5 text-xs font-semibold text-citilinkGreen hover:text-white">
            <i class="fa-solid fa-arrow-left text-[10px]"></i> Kembali ke halaman login
        </a>
    </form>
</x-guest-layout>
