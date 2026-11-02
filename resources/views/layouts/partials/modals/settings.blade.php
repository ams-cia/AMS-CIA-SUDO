{{-- Modal Pengaturan (tema & preferensi per akun). Logika: scripts/settings. --}}
<!-- 2. SETTINGS MODAL -->
<div id="settingsModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 bg-gradient-to-r from-blue-700 to-indigo-800 text-white flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center text-white backdrop-blur-xs">
                    <i class="fa-solid fa-sliders text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black tracking-wide">Pengaturan System & Tampilan</h3>
                    <p class="text-[11px] text-blue-100/80">Kustomisasi preferensi kerja Anda</p>
                </div>
            </div>
            <button onclick="closeHeaderModal('settingsModal')" class="text-white/70 hover:text-white transition w-8 h-8 rounded-lg hover:bg-white/10 flex items-center justify-center">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <div class="p-6 space-y-4">
            <div>
                <p id="settingsThemeLabel" class="block text-xs font-bold text-gray-800 mb-2">Tema Aplikasi</p>
                <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-labelledby="settingsThemeLabel">
                    @foreach (['light' => ['Terang', 'fa-sun text-amber-500'], 'dark' => ['Gelap', 'fa-moon text-indigo-500'], 'system' => ['Sistem', 'fa-desktop text-gray-500']] as $themeValue => [$themeLabel, $themeIcon])
                        <button type="button" data-theme-option="{{ $themeValue }}" onclick="setAppTheme('{{ $themeValue }}')" role="radio" aria-checked="false"
                            class="theme-btn p-2.5 border border-gray-200 bg-gray-50 rounded-xl text-center text-xs font-bold text-gray-600 hover:bg-gray-100">
                            <i class="fa-solid {{ $themeIcon }} mb-1 block text-base"></i> {{ $themeLabel }}
                        </button>
                    @endforeach
                </div>
                <p class="mt-1.5 text-[11px] text-gray-400">Sistem mengikuti pengaturan terang/gelap pada perangkat Anda.</p>
            </div>

            <div class="space-y-3 border-t border-gray-100 pt-3">
                <label for="settingsEmailNotifications" class="flex items-center justify-between gap-3 cursor-pointer">
                    <span>
                        <span class="block text-xs font-bold text-gray-800">Notifikasi Email</span>
                        <span class="block text-[11px] text-gray-400">Kirim email ke {{ Auth::user()->email }} untuk notifikasi SPT &amp; notifikasi penting</span>
                    </span>
                    <input type="checkbox" id="settingsEmailNotifications" class="w-4 h-4 accent-citilinkDarkGreen rounded cursor-pointer shrink-0">
                </label>

                <label for="settingsNotificationSound" class="flex items-center justify-between gap-3 cursor-pointer">
                    <span>
                        <span class="block text-xs font-bold text-gray-800">Suara Peringatan Notifikasi</span>
                        <span class="block text-[11px] text-gray-400">Bunyi peringatan saat notifikasi penting baru masuk</span>
                    </span>
                    <input type="checkbox" id="settingsNotificationSound" onchange="if (this.checked) playNotificationSound()" class="w-4 h-4 accent-citilinkDarkGreen rounded cursor-pointer shrink-0">
                </label>
            </div>

            <div id="settingsMessage" class="hidden text-xs font-bold p-2.5 rounded-xl" role="status"></div>

            <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
                <button type="button" onclick="closeHeaderModal('settingsModal')" class="px-4 py-2 text-xs font-bold text-gray-600 hover:bg-gray-100 rounded-xl transition">
                    Tutup
                </button>
                <button type="button" id="settingsSaveBtn" onclick="saveSettings()" class="px-5 py-2 text-xs font-extrabold bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white rounded-xl shadow-md transition flex items-center gap-1.5">
                    <i class="fa-solid fa-check text-xs"></i> Simpan
                </button>
            </div>
        </div>
    </div>
</div>

