{{-- Modal Pengaturan (tema & preferensi per akun). Logika: scripts/settings. Gaya 3D: app.css (.ams-modal3d, .ams-theme-btn, .ams-pref-row, .ams-switch). --}}
<!-- 2. SETTINGS MODAL -->
<div id="settingsModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
    <div class="ams-modal3d bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-md overflow-hidden">
        <div class="ams-modal-head ams-modal-head-blue px-6 py-4 bg-gradient-to-r from-blue-700 to-indigo-800 text-white flex items-center justify-between">
            <span class="ams-account-orb" aria-hidden="true"></span>
            <div class="relative flex items-center gap-3">
                <div class="ams-modal-icon w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-white backdrop-blur-xs">
                    <i class="fa-solid fa-sliders text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black tracking-wide">Pengaturan System & Tampilan</h3>
                    <p class="text-[11px] text-blue-100/80">Kustomisasi preferensi kerja Anda</p>
                </div>
            </div>
            <button type="button" onclick="closeHeaderModal('settingsModal')" class="ams-modal-close relative text-white/80 hover:text-white transition w-8 h-8 rounded-full flex items-center justify-center" aria-label="Tutup">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <div class="ams-modal-body p-6 space-y-5">
            <div>
                <p id="settingsThemeLabel" class="ams-profile-section mb-3"><i class="fa-solid fa-palette"></i> Tema Aplikasi</p>
                <div class="grid grid-cols-3 gap-3" role="radiogroup" aria-labelledby="settingsThemeLabel">
                    @foreach (['light' => ['Terang', 'fa-sun', 'sun'], 'dark' => ['Gelap', 'fa-moon', 'moon'], 'system' => ['Sistem', 'fa-desktop', 'desk']] as $themeValue => [$themeLabel, $themeIcon, $themeTone])
                        {{-- Kelas tombol diatur ulang oleh scripts/settings (THEME_BUTTON_CLASSES): ams-theme-btn [is-active] --}}
                        <button type="button" data-theme-option="{{ $themeValue }}" onclick="setAppTheme('{{ $themeValue }}')" role="radio" aria-checked="false"
                            class="theme-btn ams-theme-btn">
                            <span class="ams-theme-check" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                            {{-- Pratinjau mini tampilan --}}
                            <span class="ams-theme-preview ams-theme-preview-{{ $themeValue }}" aria-hidden="true">
                                <span class="ams-tp-side"></span>
                                <span class="ams-tp-main"><span></span><span></span><span></span></span>
                            </span>
                            <span class="flex items-center justify-center gap-1.5 mt-2">
                                <span class="ams-theme-icon ams-theme-icon-{{ $themeTone }}"><i class="fa-solid {{ $themeIcon }}"></i></span>
                                <span class="text-xs font-bold">{{ $themeLabel }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
                <p class="mt-2 text-[11px] text-gray-400"><i class="fa-solid fa-circle-info mr-0.5"></i> Sistem mengikuti pengaturan terang/gelap pada perangkat Anda.</p>
            </div>

            <div class="space-y-2.5">
                <p class="ams-profile-section"><i class="fa-solid fa-bell"></i> Notifikasi</p>
                <label for="settingsEmailNotifications" class="ams-pref-row">
                    <span class="ams-pref-icon ams-pref-icon-blue"><i class="fa-solid fa-envelope"></i></span>
                    <span class="flex-1 min-w-0">
                        <span class="block text-xs font-bold text-gray-800">Notifikasi Email</span>
                        <span class="block text-[11px] text-gray-400">Kirim email ke {{ Auth::user()->email }} untuk notifikasi SPT &amp; notifikasi penting</span>
                    </span>
                    {{-- Sakelar 3D: checkbox asli tetap dipakai skrip (id & .checked) --}}
                    <span class="ams-switch">
                        <input type="checkbox" id="settingsEmailNotifications" class="peer sr-only">
                        <span class="ams-switch-track" aria-hidden="true"><span class="ams-switch-knob"></span></span>
                    </span>
                </label>

                <label for="settingsNotificationSound" class="ams-pref-row">
                    <span class="ams-pref-icon ams-pref-icon-violet"><i class="fa-solid fa-volume-high"></i></span>
                    <span class="flex-1 min-w-0">
                        <span class="block text-xs font-bold text-gray-800">Suara Peringatan Notifikasi</span>
                        <span class="block text-[11px] text-gray-400">Bunyi peringatan saat notifikasi penting baru masuk</span>
                    </span>
                    <span class="ams-switch">
                        <input type="checkbox" id="settingsNotificationSound" onchange="if (this.checked) playNotificationSound()" class="peer sr-only">
                        <span class="ams-switch-track" aria-hidden="true"><span class="ams-switch-knob"></span></span>
                    </span>
                </label>
            </div>

            <div id="settingsMessage" class="hidden text-xs font-bold p-2.5 rounded-xl" role="status"></div>

            <div class="pt-4 border-t border-gray-100 flex justify-end gap-2">
                <button type="button" onclick="closeHeaderModal('settingsModal')" class="ams-btn-ghost px-4 py-2 text-xs font-bold text-gray-600 rounded-xl transition">
                    Tutup
                </button>
                <button type="button" id="settingsSaveBtn" onclick="saveSettings()" class="ams-btn-primary3d ams-btn-blue3d px-5 py-2 text-xs font-extrabold bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white rounded-xl shadow-md transition flex items-center gap-1.5">
                    <i class="fa-solid fa-check text-xs"></i> Simpan
                </button>
            </div>
        </div>
    </div>
</div>
