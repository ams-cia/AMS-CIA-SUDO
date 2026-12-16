{{-- Header layouts.app: judul, pencarian global, notifikasi, dan menu akun. --}}
<header
    class="ams-header bg-white border-b border-gray-200/90 h-20 flex items-center justify-between px-6 lg:px-8 flex-shrink-0 z-40 relative shadow-2xs">
    <!-- Left Title Block: tombol sidebar + CIA Branding Title -->
    <div class="flex items-center flex-shrink-0 gap-3">
        <button type="button" data-sidebar-toggle class="ams-header-toggle" title="Tutup / buka sidebar (Ctrl+B)" aria-label="Tutup / buka sidebar">
            <i class="fa-solid fa-bars"></i>
        </button>
        <span class="inline-flex items-center gap-2 text-[21px] font-black text-gray-900 tracking-wide drop-shadow-[0_2px_6px_rgba(5,150,105,0.35)]">
            <span class="text-citilinkDarkGreen font-black">CIA</span>
            <span class="text-gray-300 font-normal">|</span>
            <span class="text-gray-900 font-black">Citilink Internal Audit</span>
        </span>
        @if ($isBackend)
            <span class="ml-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-900 text-amber-300 text-[11px] font-black uppercase tracking-wider">
                <i class="fa-solid fa-shield-halved"></i> Backend
            </span>
        @elseif ($isRiksus)
            <span class="ml-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-red-700 text-white text-[11px] font-black uppercase tracking-wider shadow">
                <i class="fa-solid fa-user-secret"></i> Audit Khusus
            </span>
        @elseif (\App\Support\Portal::canAccess(Auth::user()))
            {{-- Pintu masuk Audit Khusus: tidak tampil sama sekali; pop up muncul setelah Ctrl + Alt + K (hanya akun ber-Akses Riksus) --}}
            <template id="riksusEntryTemplate">
                <div id="riksusEntry" role="dialog" aria-modal="true" aria-labelledby="riksusEntryTitle"
                    style="display:none" class="fixed inset-0 z-[9999] items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
                    <div class="relative w-full max-w-sm rounded-2xl bg-white shadow-2xl overflow-hidden">
                        <div class="bg-gradient-to-br from-red-600 to-red-900 px-6 pt-6 pb-5 text-center text-white">
                            <button type="button" data-riksus-close aria-label="Tutup"
                                class="absolute top-3 right-3 w-8 h-8 rounded-lg text-white/80 hover:text-white hover:bg-white/10 transition">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                            <div class="mx-auto mb-3 w-14 h-14 rounded-2xl bg-white/15 flex items-center justify-center text-2xl">
                                <i class="fa-solid fa-user-secret"></i>
                            </div>
                            <h2 id="riksusEntryTitle" class="text-lg font-black tracking-wide">Audit Khusus</h2>
                            <p class="text-xs text-red-100 mt-1">Portal Pemeriksaan Khusus (Riksus)</p>
                        </div>
                        <div class="px-6 py-5 text-center">
                            <p class="text-xs text-slate-500 mb-4">Anda akan keluar dari portal Audit Reguler dan diminta login ulang ke portal Audit Khusus.</p>
                            <a href="{{ route('riksus.login') }}"
                                class="inline-flex w-full items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-red-700 hover:bg-red-800 text-white text-sm font-black uppercase tracking-wider shadow transition">
                                <i class="fa-solid fa-user-secret"></i> Masuk Audit Khusus
                            </a>
                            <button type="button" data-riksus-close class="mt-2 w-full py-2 text-xs font-bold text-slate-500 hover:text-slate-700">Batal</button>
                        </div>
                    </div>
                </div>
            </template>
            <script>
                (function () {
                    var modal;
                    function ensure() {
                        if (modal) return modal;
                        var tpl = document.getElementById('riksusEntryTemplate');
                        if (!tpl) return null;
                        document.body.appendChild(tpl.content.cloneNode(true));
                        modal = document.getElementById('riksusEntry');
                        modal.addEventListener('click', function (event) {
                            if (event.target === modal || event.target.closest('[data-riksus-close]')) close();
                        });
                        return modal;
                    }
                    function open() { if (ensure()) { modal.style.display = 'flex'; } }
                    function close() { if (modal) { modal.style.display = 'none'; } }
                    document.addEventListener('keydown', function (event) {
                        if (event.key === 'Escape') { close(); return; }
                        if (!event.ctrlKey || !event.altKey || event.shiftKey || (event.code !== 'KeyK' && (event.key || '').toLowerCase() !== 'k')) return;
                        event.preventDefault();
                        open();
                    });
                })();
            </script>
        @endif
    </div>

    <!-- Right Side Controls: Search, Notification Bell, User Profile Card -->
    <div class="relative flex items-center gap-3 sm:gap-4 flex-shrink-0">

        <!-- ============ SEARCH BAR (PROMINENT MODEL) ============ -->
        <div class="relative hidden md:block" id="searchContainer">
            <div class="relative w-64 lg:w-80 group">
                <!-- Search Icon (Left) -->
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none z-10">
                    <i class="fa-solid fa-magnifying-glass text-gray-400 text-xs group-focus-within:text-citilinkDarkGreen transition-colors"></i>
                </div>

                <!-- Input Field -->
                <input type="text" id="headerSearchInput" placeholder="Cari audit, temuan, SPT..."
                    autocomplete="off"
                    class="w-full pl-9 pr-8 py-2 bg-gray-50/80 hover:bg-white focus:bg-white border border-gray-200 focus:border-citilinkGreen rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-citilinkGreen/20 transition-all placeholder-gray-400 font-medium text-gray-800 shadow-2xs">

                <!-- Clear Button (Right) -->
                <div class="absolute inset-y-0 right-0 pr-2.5 flex items-center z-10">
                    <button type="button" id="clearSearchBtn" class="hidden text-gray-400 hover:text-gray-600 p-1 transition cursor-pointer" title="Bersihkan">
                        <i class="fa-solid fa-circle-xmark text-xs"></i>
                    </button>
                </div>
            </div>

            <!-- Search Results Dropdown Popover -->
            <div id="searchDropdown"
                class="header-dropdown absolute top-full left-0 mt-2 bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden z-50 w-96 min-w-[360px]">
                <div class="p-3 border-b border-gray-100 bg-gray-50 flex items-center justify-between text-[11px] text-gray-500 font-semibold">
                    <span class="flex items-center gap-1.5 text-citilinkDarkGreen font-bold">
                        <i class="fa-solid fa-compass text-xs text-citilinkGreen"></i> Navigasi & Modul Audit
                    </span>
                    <span class="text-[10px] bg-white border border-gray-200 px-1.5 py-0.5 rounded-md text-gray-400">ESC untuk tutup</span>
                </div>
                <div id="searchResults" class="max-h-80 overflow-y-auto divide-y divide-gray-100 bg-white">
                    <!-- Populated dynamically by JS -->
                </div>
            </div>
        </div>

        <!-- ============ NOTIFICATION BELL ============ -->
        <div class="shrink-0" id="notifContainer">
            <button id="notifBtn" type="button" aria-haspopup="true" aria-controls="notifDropdown"
                class="ams-bell-btn relative p-2 text-gray-500 hover:text-citilinkDarkGreen hover:bg-emerald-50/50 transition-all bg-white border border-gray-200 rounded-xl flex items-center justify-center w-10 h-10 shadow-sm focus:outline-none focus:ring-2 focus:ring-citilinkGreen/20 group"
                title="Notifikasi">
                <i class="ams-bell-icon fa-solid fa-bell text-[16px] text-gray-600 group-hover:text-citilinkDarkGreen transition-transform group-hover:scale-110"></i>
                <span id="notifBadge" style="display: none"
                    class="absolute -top-1.5 -right-1.5 min-w-[20px] h-5 px-1 bg-red-500 text-white text-[10px] font-black rounded-full flex items-center justify-center shadow-md ring-2 ring-white"></span>
            </button>

            <!-- Dropdown notifikasi: dirapatkan ke tepi kanan grup kontrol header agar lebar & tidak terpotong -->
            <div id="notifDropdown" role="dialog" aria-label="Notifikasi"
                class="header-dropdown ams-notif-menu absolute top-full right-0 mt-3 w-[30rem] max-w-[calc(100vw-2rem)] max-h-[calc(100vh-7rem)] flex flex-col bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden z-50">
                <!-- Header (gaya 3D: app.css .ams-notif-head) -->
                <div class="ams-notif-head shrink-0 px-5 py-4 bg-gradient-to-r from-citilinkDarkGreen to-emerald-800 text-white flex items-center justify-between gap-3">
                    <span class="ams-account-orb" aria-hidden="true"></span>
                    <div class="relative flex items-center gap-3 min-w-0">
                        <div class="ams-notif-bell w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-bell text-sm text-emerald-200"></i>
                            <span id="notifHeadCount" class="ams-notif-headcount" style="display: none"></span>
                        </div>
                        <div class="min-w-0">
                            <h4 class="text-sm font-black tracking-wide">Notifikasi</h4>
                            <p id="notifSubtitle" class="text-[11px] text-emerald-100/90">Memuat notifikasi...</p>
                            {{-- Progres baca: berapa notifikasi yang sudah dibaca --}}
                            <div class="mt-1.5 flex items-center gap-2">
                                <div class="ams-notif-progress"><span id="notifReadBar" style="width: 0%"></span></div>
                                <span id="notifReadLabel" class="text-[10px] font-bold text-emerald-100/90 whitespace-nowrap"></span>
                            </div>
                        </div>
                    </div>
                    <button id="markAllReadBtn" type="button" onclick="markAllNotificationsRead()"
                        class="ams-notif-markall relative shrink-0 text-[11px] font-bold bg-white/10 hover:bg-white/20 disabled:opacity-40 disabled:cursor-not-allowed text-white px-3 py-1.5 rounded-lg transition border border-white/20 flex items-center gap-1.5">
                        <i class="fa-solid fa-check-double text-[10px]"></i> Tandai semua dibaca
                    </button>
                </div>

                <!-- Filter -->
                <div class="ams-notif-tabs shrink-0 flex border-b border-gray-100 bg-gray-50 p-1.5 gap-1 text-xs font-semibold" id="notifTabs">
                    <button type="button" data-filter="all" onclick="filterNotif('all')" class="notif-tab flex-1 py-2 rounded-lg text-center transition">
                        Semua <span class="ml-0.5" data-count="all">0</span>
                    </button>
                    <button type="button" data-filter="unread" onclick="filterNotif('unread')" class="notif-tab flex-1 py-2 rounded-lg text-center transition">
                        Belum dibaca <span class="ml-0.5" data-count="unread">0</span>
                    </button>
                    <button type="button" data-filter="read" onclick="filterNotif('read')" class="notif-tab flex-1 py-2 rounded-lg text-center transition">
                        Sudah dibaca <span class="ml-0.5" data-count="read">0</span>
                    </button>
                    <button type="button" data-filter="important" onclick="filterNotif('important')" class="notif-tab flex-1 py-2 rounded-lg text-center transition">
                        Penting <span class="ml-0.5" data-count="important">0</span>
                    </button>
                </div>

                <!-- Saring per kategori (diisi JS: jumlah notifikasi per modul) -->
                <div id="notifCats" class="ams-notif-cats shrink-0"></div>

                <!-- Daftar (diisi oleh JS dari data server), dikelompokkan per hari -->
                <div id="notifList" class="ams-notif-list flex-1 min-h-[9rem] overflow-y-auto"></div>

                <!-- Footer -->
                <div class="ams-notif-foot shrink-0 p-3 border-t border-gray-100 bg-gray-50 text-center">
                    <a href="{{ route('notifications.index') }}" class="ams-notif-footlink text-xs font-bold text-citilinkDarkGreen hover:text-emerald-600 transition inline-flex items-center gap-1.5">
                        Lihat Pusat Notifikasi <i class="fa-solid fa-chevron-right text-[10px]"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- ============ USER PROFILE & TOP-RIGHT BUTTONS ============ -->
        <div class="relative shrink-0" id="userContainer">
            <button id="userBtn"
                class="ams-account-btn flex items-center gap-2.5 border border-gray-200 rounded-2xl p-1.5 px-3.5 bg-white hover:border-citilinkGreen hover:shadow-md transition-all cursor-pointer group focus:outline-none focus:ring-2 focus:ring-citilinkGreen/20">
                <!-- User Avatar with Online Status Indicator -->
                <div class="relative shrink-0">
                    <x-user-avatar :user="Auth::user()" class="ams-account-avatar w-9 h-9 rounded-xl text-xs shadow-sm" />
                    <span class="ams-online-dot w-3 h-3 bg-emerald-500 ring-2 ring-white rounded-full absolute -bottom-0.5 -right-0.5"></span>
                </div>
                
                <!-- User Info Block -->
                <div class="flex flex-col text-left leading-tight min-w-0 max-w-[15rem]">
                    <p class="text-xs font-extrabold text-gray-900 group-hover:text-citilinkDarkGreen transition whitespace-nowrap mb-0.5">
                        {{ Auth::user()->name ?? 'User' }}
                    </p>
                    <p class="text-[10px] text-gray-500 font-bold leading-tight truncate" title="{{ Auth::user()->job_title }}">
                        {{ Auth::user()->job_title ?? '' }}
                    </p>
                </div>
                <!-- Dropdown Arrow -->
                <i class="ams-account-chevron fa-solid fa-chevron-down text-gray-400 text-[10px] ml-1 group-hover:translate-y-0.5 transition-transform duration-200"
                    id="userArrow"></i>
            </button>

            <!-- User Dropdown Menu -->
            <div id="userDropdown"
                class="header-dropdown ams-account-menu absolute top-full right-0 mt-2 w-72 bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden z-50">
                <!-- Card Header (kartu identitas 3D: gaya di app.css .ams-account-head) -->
                <div class="ams-account-head p-4 bg-gradient-to-r from-citilinkDarkGreen via-emerald-800 to-citilinkGreen text-white shadow-xs">
                    <span class="ams-account-orb" aria-hidden="true"></span>
                    <div class="relative flex items-center gap-3">
                        <div class="relative shrink-0">
                            <x-user-avatar :user="Auth::user()" class="ams-account-avatar-lg w-11 h-11 rounded-xl text-base shadow-inner border-2 border-white/30" />
                            <span class="ams-online-dot w-3 h-3 bg-emerald-400 ring-2 ring-white rounded-full absolute -bottom-0.5 -right-0.5"></span>
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-black truncate leading-tight">
                                {{ Auth::user()->name ?? 'User' }}
                            </p>
                            <p class="text-[11px] text-emerald-100/90 truncate">{{ Auth::user()->email ?? '' }}</p>
                            @if(Auth::user()->job_title)
                            <span class="ams-account-role inline-block mt-1 bg-white/20 text-white text-[9px] font-bold leading-snug px-2 py-0.5 rounded-lg backdrop-blur-xs">
                                {{ Auth::user()->job_title }}
                            </span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Interactive Buttons Section -->
                <div class="p-2 space-y-1">
                    @if (Auth::user()?->can('manage-system') && ! $isRiksus)
                        {{-- Super Admin berpindah antara backend dan front end --}}
                        <a href="{{ $isBackend ? route('dashboard') : route('backend.dashboard') }}"
                            class="user-menu-item w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold text-gray-700 hover:bg-emerald-50 hover:text-citilinkDarkGreen transition group">
                            <div class="flex items-center gap-3">
                                <div class="ams-menu-icon ams-tone-amber w-7 h-7 rounded-lg bg-amber-100/80 text-amber-700 flex items-center justify-center text-xs group-hover:bg-slate-900 group-hover:text-amber-300 transition">
                                    <i class="fa-solid {{ $isBackend ? 'fa-display' : 'fa-shield-halved' }}"></i>
                                </div>
                                <span>{{ $isBackend ? 'Buka Front End' : 'Backend Panel' }}</span>
                            </div>
                            <i class="fa-solid fa-chevron-right text-[10px] text-gray-300 group-hover:text-citilinkDarkGreen transition"></i>
                        </a>
                    @endif
                    <button onclick="openHeaderModal('editProfileModal')"
                        class="user-menu-item w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold text-gray-700 hover:bg-emerald-50 hover:text-citilinkDarkGreen transition group">
                        <div class="flex items-center gap-3">
                            <div class="ams-menu-icon ams-tone-green w-7 h-7 rounded-lg bg-emerald-100/80 text-emerald-700 flex items-center justify-center text-xs group-hover:bg-citilinkDarkGreen group-hover:text-white transition">
                                <i class="fa-solid fa-user-pen"></i>
                            </div>
                            <span>Edit Profil</span>
                        </div>
                        <i class="fa-solid fa-chevron-right text-[10px] text-gray-300 group-hover:text-citilinkDarkGreen transition"></i>
                    </button>

                    <button onclick="openHeaderModal('settingsModal')"
                        class="user-menu-item w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold text-gray-700 hover:bg-emerald-50 hover:text-citilinkDarkGreen transition group">
                        <div class="flex items-center gap-3">
                            <div class="ams-menu-icon ams-tone-blue w-7 h-7 rounded-lg bg-blue-100/80 text-blue-700 flex items-center justify-center text-xs group-hover:bg-blue-600 group-hover:text-white transition">
                                <i class="fa-solid fa-sliders"></i>
                            </div>
                            <span>Pengaturan</span>
                        </div>
                        <i class="fa-solid fa-chevron-right text-[10px] text-gray-300 group-hover:text-citilinkDarkGreen transition"></i>
                    </button>

                    <button onclick="openHeaderModal('helpModal')"
                        class="user-menu-item w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold text-gray-700 hover:bg-emerald-50 hover:text-citilinkDarkGreen transition group">
                        <div class="flex items-center gap-3">
                            <div class="ams-menu-icon ams-tone-violet w-7 h-7 rounded-lg bg-purple-100/80 text-purple-700 flex items-center justify-center text-xs group-hover:bg-purple-600 group-hover:text-white transition">
                                <i class="fa-solid fa-circle-question"></i>
                            </div>
                            <span>Bantuan & Support</span>
                        </div>
                        <i class="fa-solid fa-chevron-right text-[10px] text-gray-300 group-hover:text-citilinkDarkGreen transition"></i>
                    </button>
                </div>

                <div class="ams-account-foot border-t border-gray-100 p-2 bg-gray-50/50">
                    <button onclick="openHeaderModal('logoutModal')"
                        class="ams-logout-item w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold text-red-600 hover:bg-red-50 transition group">
                        <div class="flex items-center gap-3">
                            <div class="ams-menu-icon ams-tone-red w-7 h-7 rounded-lg bg-red-100 text-red-600 flex items-center justify-center text-xs group-hover:bg-red-600 group-hover:text-white transition">
                                <i class="fa-solid fa-right-from-bracket"></i>
                            </div>
                            <span>Keluar System</span>
                        </div>
                        <i class="fa-solid fa-power-off text-xs text-red-400 group-hover:text-red-600"></i>
                    </button>
                </div>
            </div>
        </div>

    </div>

    <!-- Overlay to close dropdowns when clicking outside -->
    <div id="dropdownOverlay" class="dropdown-overlay"></div>
</header>
