<section>
    <header>
        <h2 class="text-lg font-bold text-gray-900">
            Informasi Profil & Foto
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Perbarui foto profil, informasi akun, dan alamat email Anda.
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <!-- Profile Photo -->
        <div class="flex items-center gap-5 p-4 bg-gray-50 rounded-xl border border-gray-200/80">
            <div class="relative shrink-0">
                <x-user-avatar :user="$user" class="w-16 h-16 rounded-2xl text-xl shadow-md border-2 border-white" />
            </div>
            <div class="flex-1 min-w-0">
                <x-input-label for="photo" value="Foto Profil" class="font-bold text-gray-800" />
                <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-xs text-gray-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-extrabold file:bg-citilinkDarkGreen file:text-white hover:file:bg-emerald-800 transition cursor-pointer" />
                <x-input-error class="mt-1" :messages="$errors->get('photo')" />
                <p class="text-[11px] text-gray-400 mt-1">Format: JPG, PNG, WEBP. Ukuran maks: 2 MB.</p>
                
                @if($user->profile_photo_url)
                <div class="mt-2 flex items-center gap-2">
                    <label class="inline-flex items-center text-xs font-semibold text-red-600 cursor-pointer">
                        <input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300 text-red-600 focus:ring-red-500 mr-1.5">
                        Hapus Foto Profil Saat Ini
                    </label>
                </div>
                @endif
            </div>
        </div>

        <!-- First Name & Last Name -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <x-input-label for="first_name" value="Nama Depan *" />
                <x-text-input id="first_name" name="first_name" type="text" class="mt-1 block w-full" :value="old('first_name', $user->first_name)" required autofocus autocomplete="given-name" />
                <x-input-error class="mt-2" :messages="$errors->get('first_name')" />
            </div>
            <div>
                <x-input-label for="last_name" value="Nama Belakang" />
                <x-text-input id="last_name" name="last_name" type="text" class="mt-1 block w-full" :value="old('last_name', $user->last_name)" autocomplete="family-name" />
                <x-input-error class="mt-2" :messages="$errors->get('last_name')" />
            </div>
        </div>

        <!-- Email & Job Title -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <x-input-label for="email" value="Email *" />
                <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
                <x-input-error class="mt-2" :messages="$errors->get('email')" />

                @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                    <div>
                        <p class="text-sm mt-2 text-gray-800">
                            {{ __('Your email address is unverified.') }}

                            <button form="send-verification" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                {{ __('Click here to re-send the verification email.') }}
                            </button>
                        </p>

                        @if (session('status') === 'verification-link-sent')
                            <p class="mt-2 font-medium text-sm text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </p>
                        @endif
                    </div>
                @endif
            </div>

            <div>
                <x-input-label for="job_title" value="Jabatan / Role Title" />
                @if ($user->isSuperAdmin())
                    {{-- Jabatan Super Administrator dikunci (backend juga mengabaikan nilai kiriman form). --}}
                    <x-text-input id="job_title" type="text" class="mt-1 block w-full bg-gray-100 text-gray-500 cursor-not-allowed" :value="\App\Models\User::SUPER_ADMIN_JOB_TITLE" disabled readonly />
                    <p class="mt-1 text-[11px] text-gray-500"><i class="fa-solid fa-lock mr-1"></i>Jabatan Super Admin tidak dapat diubah.</p>
                @else
                    <x-text-input id="job_title" name="job_title" type="text" class="mt-1 block w-full" :value="old('job_title', $user->job_title)" autocomplete="organization-title" />
                    <x-input-error class="mt-2" :messages="$errors->get('job_title')" />
                @endif
            </div>
        </div>

        <!-- Phone -->
        <div>
            <x-input-label for="phone" value="Nomor Telepon" />
            <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full" :value="old('phone', $user->phone)" autocomplete="tel" placeholder="Contoh: 0812-3456-7890" />
            <x-input-error class="mt-2" :messages="$errors->get('phone')" />
        </div>

        <div class="flex items-center gap-4 border-t border-gray-100 pt-4">
            <x-primary-button>Simpan Perubahan</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm font-bold text-emerald-600 flex items-center gap-1"
                ><i class="fa-solid fa-circle-check"></i> Profil berhasil disimpan.</p>
            @endif
        </div>
    </form>
</section>

