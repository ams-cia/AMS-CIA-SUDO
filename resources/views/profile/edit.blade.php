<x-app-layout form3d>
    <x-feature-banner
        title="Profil Pengguna & Keamanan"
        description="Kelola informasi akun pengguna, pembaruan kata sandi, serta otorisasi akses dalam sistem Audit Management System (AMS) Citilink."
    />

    <div class="space-y-6">
        <div class="p-4 sm:p-8 bg-white shadow-sm border border-gray-100 sm:rounded-xl">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </div>

        <div class="p-4 sm:p-8 bg-white shadow-sm border border-gray-100 sm:rounded-xl">
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="p-4 sm:p-8 bg-white shadow-sm border border-gray-100 sm:rounded-xl">
            <div class="max-w-xl">
                @if ($user->isSuperAdmin())
                    {{-- Akun Super Admin tidak dapat dihapus: tombol hapus tidak ditampilkan. --}}
                    <h2 class="text-lg font-medium text-gray-900">Hapus Akun</h2>
                    <p class="mt-1 text-sm text-gray-600"><i class="fa-solid fa-lock mr-1"></i>Akun Super Admin tidak dapat dihapus.</p>
                @else
                    @include('profile.partials.delete-user-form')
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
