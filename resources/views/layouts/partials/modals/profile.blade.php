{{-- Modal Edit Profil + modal OTP perubahan email (otorisasi VP). Logika: scripts/profile. --}}
<!-- 1. EDIT PROFILE MODAL (gaya 3D: app.css .ams-modal3d / .ams-profile-* / .ams-input3d) -->
@php
    $profileField = 'ams-input3d w-full text-xs pl-9 pr-3 py-2.5 rounded-xl outline-none transition font-medium';
@endphp
<div id="editProfileModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
    <div class="ams-modal3d bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-lg overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <!-- Modal Header -->
        <div class="ams-modal-head px-6 py-4 bg-gradient-to-r from-citilinkDarkGreen via-emerald-800 to-citilinkGreen text-white flex items-center justify-between">
            <span class="ams-account-orb" aria-hidden="true"></span>
            <div class="relative flex items-center gap-3">
                <div class="ams-modal-icon w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-white backdrop-blur-xs">
                    <i class="fa-solid fa-user-pen text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black tracking-wide">Edit Profil User</h3>
                    <p class="text-[11px] text-emerald-100/80">Perbarui informasi akun & detail profil Anda</p>
                </div>
            </div>
            <button type="button" onclick="closeHeaderModal('editProfileModal')" class="ams-modal-close relative text-white/80 hover:text-white transition w-8 h-8 rounded-full flex items-center justify-center" aria-label="Tutup">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <!-- Modal Form -->
        <form id="editProfileForm" class="ams-modal-body p-6 space-y-4">
            <!-- Hidden file input -->
            <input type="file" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp" class="hidden">

            <!-- Avatar Preview & Upload -->
            <div class="ams-profile-hero flex items-center gap-4 p-4 rounded-2xl">
                <div class="relative shrink-0">
                    <div id="profileAvatarPreview" class="ams-profile-avatar w-16 h-16 rounded-2xl bg-gradient-to-br from-citilinkDarkGreen to-emerald-600 text-white flex items-center justify-center font-black text-xl shadow-md border-2 border-white overflow-hidden">
                        @if(Auth::user()->profile_photo_url)
                            <img src="{{ Auth::user()->profile_photo_url }}" alt="Foto profil" class="w-full h-full object-cover">
                        @else
                            <span>{{ Auth::user()->initials ?? '?' }}</span>
                        @endif
                    </div>
                    <span class="ams-online-dot w-3.5 h-3.5 bg-emerald-500 ring-2 ring-white rounded-full absolute -bottom-0.5 -left-0.5"></span>
                    {{-- Tombol kamera: membuka pemilih foto yang sama dengan "Unggah Foto" --}}
                    <button type="button" onclick="document.getElementById('profilePhotoInput').click()" class="ams-profile-camera" title="Ganti foto profil" aria-label="Ganti foto profil">
                        <i class="fa-solid fa-camera"></i>
                    </button>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-black text-gray-900 truncate">{{ Auth::user()->name ?? 'User' }}</p>
                    <p class="text-[11px] text-gray-500 truncate">{{ Auth::user()->job_title ?? '' }}</p>
                    <p class="mt-1 text-[10px] text-gray-400"><i class="fa-regular fa-image mr-0.5"></i> Foto Profil · JPG, PNG atau WEBP. Maks 2 MB.</p>
                    <div class="flex items-center gap-2 mt-2">
                        <button type="button" onclick="document.getElementById('profilePhotoInput').click()" class="ams-profile-btn">
                            <i class="fa-solid fa-upload"></i> Unggah Foto
                        </button>
                        @if(Auth::user()->profile_photo_url)
                        <button type="button" id="removePhotoBtn" onclick="markRemovePhoto()" class="ams-profile-btn ams-profile-btn-danger">
                            <i class="fa-solid fa-trash-can"></i> Hapus
                        </button>
                        @endif
                    </div>
                </div>
            </div>

            <p class="ams-profile-section"><i class="fa-solid fa-id-card"></i> Informasi Pribadi</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="profileFirstName" class="block text-xs font-bold text-gray-700 mb-1">Nama Depan</label>
                    <div class="ams-input-wrap"><i class="fa-regular fa-user"></i>
                        <input type="text" id="profileFirstName" value="{{ Auth::user()->first_name ?? '' }}" required class="{{ $profileField }}">
                    </div>
                </div>
                <div>
                    <label for="profileLastName" class="block text-xs font-bold text-gray-700 mb-1">Nama Belakang</label>
                    <div class="ams-input-wrap"><i class="fa-regular fa-id-badge"></i>
                        <input type="text" id="profileLastName" value="{{ Auth::user()->last_name ?? '' }}" class="{{ $profileField }}">
                    </div>
                </div>
            </div>

            <p class="ams-profile-section"><i class="fa-solid fa-address-book"></i> Kontak &amp; Jabatan</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="profileEmail" class="block text-xs font-bold text-gray-700 mb-1">Email</label>
                    <div class="ams-input-wrap"><i class="fa-regular fa-envelope"></i>
                        <input type="email" id="profileEmail" value="{{ Auth::user()->email ?? '' }}" required class="{{ $profileField }}">
                    </div>
                </div>
                <div>
                    <label for="profileTitle" class="block text-xs font-bold text-gray-700 mb-1">Jabatan</label>
                    @if (Auth::user()?->isSuperAdmin())
                        {{-- Jabatan Super Administrator dikunci (backend juga mengabaikan nilai kiriman form). --}}
                        <div class="ams-input-wrap"><i class="fa-solid fa-lock"></i>
                            <input type="text" id="profileTitle" value="{{ \App\Models\User::SUPER_ADMIN_JOB_TITLE }}" disabled readonly
                                class="{{ $profileField }} bg-gray-100 text-gray-500 cursor-not-allowed">
                        </div>
                        <p class="mt-1 text-[11px] text-gray-500"><i class="fa-solid fa-lock mr-1"></i>Jabatan Super Admin tidak dapat diubah.</p>
                    @else
                        <div class="ams-input-wrap"><i class="fa-solid fa-briefcase"></i>
                            <input type="text" id="profileTitle" value="{{ Auth::user()->job_title ?? '' }}" class="{{ $profileField }}">
                        </div>
                    @endif
                </div>
            </div>

            <div>
                <label for="profilePhone" class="block text-xs font-bold text-gray-700 mb-1">Telepon</label>
                <div class="ams-input-wrap"><i class="fa-solid fa-phone"></i>
                    <input type="text" id="profilePhone" value="{{ Auth::user()->phone ?? '' }}" placeholder="Contoh: 0812-3456-7890" class="{{ $profileField }}">
                </div>
            </div>

            <!-- Status Messages -->
            <div id="profileFormMessage" class="hidden text-xs font-bold p-2.5 rounded-xl"></div>

            <!-- Actions -->
            <div class="ams-modal-actions pt-4 border-t border-gray-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeHeaderModal('editProfileModal')" class="ams-btn-ghost px-4 py-2 text-xs font-bold text-gray-600 rounded-xl transition">
                    Batal
                </button>
                <button type="submit" id="profileSubmitBtn" class="ams-btn-primary3d px-5 py-2 text-xs font-extrabold bg-gradient-to-r from-citilinkDarkGreen to-citilinkGreen hover:from-emerald-800 hover:to-emerald-600 text-white rounded-xl shadow-md transition flex items-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk text-xs"></i> Simpan Profil
                </button>
            </div>
        </form>
    </div>
</div>

<!-- OTP EMAIL CHANGE MODAL -->
<div id="emailChangeOtpModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-[60] flex items-center justify-center p-4 hidden">
    <div class="ams-modal3d bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-sm overflow-hidden">
        <div class="ams-modal-head px-6 py-4 bg-gradient-to-r from-citilinkDarkGreen to-citilinkGreen text-white flex items-center justify-between">
            <span class="ams-account-orb" aria-hidden="true"></span>
            <div class="relative flex items-center gap-3">
                <div class="ams-modal-icon w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center"><i class="fa-solid fa-shield-halved"></i></div>
                <div>
                    <h3 class="text-sm font-black">Otorisasi Perubahan Email</h3>
                    <p class="text-[11px] text-emerald-100/80">Verifikasi persetujuan VP</p>
                </div>
            </div>
            <button type="button" onclick="closeHeaderModal('emailChangeOtpModal')" class="ams-modal-close relative text-white/80 hover:text-white w-8 h-8 rounded-full flex items-center justify-center" aria-label="Tutup"><i class="fa-solid fa-xmark text-base"></i></button>
        </div>
        <form id="emailChangeOtpForm" class="ams-modal-body p-6 space-y-4">
            <div class="rounded-xl bg-amber-50 border border-amber-100 p-3 text-xs text-amber-800 leading-relaxed">
                Kode OTP dikirim ke nomor telepon VP <strong id="vpPhoneHint"></strong>, bukan ke nomor telepon akun ini.
            </div>
            <div>
                <label for="emailChangeOtp" class="block text-xs font-bold text-gray-700 mb-1">Kode OTP 6 digit</label>
                <input id="emailChangeOtp" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required
                    class="ams-input3d w-full text-center tracking-[0.45em] font-black text-lg px-3 py-2.5 rounded-xl outline-none">
                <p id="otpExpiryHint" class="mt-1.5 text-[11px] text-gray-500"></p>
            </div>
            <div id="emailChangeOtpMessage" class="hidden text-xs font-bold p-2.5 rounded-xl"></div>
            <div class="flex items-center justify-between gap-3 pt-2 border-t border-gray-100">
                <button type="button" id="resendEmailChangeOtpBtn" class="text-xs font-bold text-citilinkDarkGreen hover:text-citilinkGreen">Kirim ulang OTP</button>
                <button type="submit" id="verifyEmailChangeOtpBtn" class="ams-btn-primary3d px-4 py-2 text-xs font-extrabold bg-citilinkDarkGreen hover:bg-emerald-800 text-white rounded-xl transition">Verifikasi OTP</button>
            </div>
        </form>
    </div>
</div>

