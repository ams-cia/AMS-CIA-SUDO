{{-- Skrip pencarian global header dan dropdown header. --}}
document.addEventListener('DOMContentLoaded', function () {
    // ---- SEARCH BAR LOGIC ----
    const searchInput = document.getElementById('headerSearchInput');
    const searchDropdown = document.getElementById('searchDropdown');
    const searchResults = document.getElementById('searchResults');
    const clearSearchBtn = document.getElementById('clearSearchBtn');

    const searchableItems = [
    @if ($isRiksus ?? false)
        // Portal Audit Khusus (Riksus): pintasan menu hanya Dashboard, IOC, SPT, KKP, Laporan Audit
        { title: 'Dashboard Audit Khusus', category: 'Audit Khusus', desc: 'Ringkasan SPT, KKP, dan Laporan Audit Khusus', icon: 'fa-house', color: 'text-red-700 bg-red-100', url: '{{ route("riksus.dashboard") }}', keywords: ['dashboard', 'beranda', 'riksus', 'audit khusus'] },
        { title: 'IOC (Inter-Office Correspondence)', category: 'Audit Khusus', desc: 'Awal proses Audit Khusus', icon: 'fa-envelope-open-text', color: 'text-red-700 bg-red-100', url: '{{ route("riksus.ioc.index") }}', keywords: ['ioc', 'inter office', 'korespondensi', 'memo'] },
        { title: 'Surat Perintah Tugas (SPT)', category: 'Audit Khusus', desc: 'SPT Pemeriksaan Khusus', icon: 'fa-file-signature', color: 'text-red-700 bg-red-100', url: '{{ route("spt.index") }}', keywords: ['spt', 'surat perintah tugas', 'penugasan', 'surat tugas'] },
        { title: 'Kertas Kerja Pemeriksaan (KKP)', category: 'Audit Khusus', desc: 'Kertas kerja pemeriksaan khusus', icon: 'fa-folder-open', color: 'text-red-700 bg-red-100', url: '{{ route("working-papers.index") }}', keywords: ['kkp', 'kertas kerja', 'working paper', 'temuan'] },
        { title: 'Laporan Audit', category: 'Audit Khusus', desc: 'Laporan hasil pemeriksaan khusus', icon: 'fa-file-contract', color: 'text-red-700 bg-red-100', url: '{{ route("lhps.index") }}', keywords: ['lhp', 'laporan', 'laporan audit', 'report'] },
    @else
        // 1. Dashboard & Core
        {
            title: 'Dashboard System Audit',
            category: 'Navigasi Utama',
            desc: 'Ringkasan statistik audit, matriks temuan, & KPI real-time',
            icon: 'fa-house',
            color: 'text-emerald-700 bg-emerald-100',
            url: '{{ route("dashboard") }}',
            keywords: ['dashboard', 'beranda', 'home', 'ringkasan', 'statistik', 'kpi', 'iam', 'citilink', 'overview']
        },
        // 2. Quality Control & Standards
        {
            title: 'Quality Control (QC) & QA Review',
            category: 'Standar Mutu Audit',
            desc: 'Matriks kontrol kualitas audit, supervisi, & jaminan mutu PKPT',
            icon: 'fa-shield-check',
            color: 'text-emerald-800 bg-emerald-200',
            url: '{{ route("dashboard") }}',
            keywords: ['quality', 'quality control', 'qc', 'qa', 'quality assurance', 'review', 'supervisi', 'standar audit', 'mutu', 'kontrol']
        },
        // 3. SPT
        {
            title: 'Surat Perintah Tugas (SPT)',
            category: 'Dokumen & Penugasan',
            desc: 'Kelola surat perintah tugas audit, tim auditor, SK, & persetujuan',
            icon: 'fa-file-signature',
            color: 'text-blue-700 bg-blue-100',
            url: '{{ route("spt.index") }}',
            keywords: ['spt', 'surat perintah tugas', 'penugasan', 'sk', 'surat tugas', 'tim audit', 'ketua tim', 'supervisor', 'penanggungjawab', 'approval', 'review spt']
        },
        // 4. PKPT / Annual Audit
        {
            title: 'Annual Audit (PKPT IAM)',
            category: 'Perencanaan Audit',
            desc: 'Perencanaan kerja pemeriksaan tahunan, objek audit, & ruang lingkup',
            icon: 'fa-calendar-check',
            color: 'text-cyan-700 bg-cyan-100',
            url: '{{ route("audit-plans.index") }}',
            keywords: ['pkpt', 'annual audit', 'audit plan', 'perencanaan audit', 'rencana audit', 'program tahunan', 'objek audit', 'ruang lingkup', 'jadwal audit']
        },
        // 5. PKA / Audit Program
        {
            title: 'Audit Program (PKA)',
            category: 'Pelaksanaan Audit',
            desc: 'Program kerja audit, prosedur pengujian, & instruksi pengujian',
            icon: 'fa-list-check',
            color: 'text-indigo-700 bg-indigo-100',
            url: '{{ route("audit-programs.index") }}',
            keywords: ['pka', 'audit program', 'program kerja audit', 'prosedur pengujian', 'langkah kerja', 'audit step', 'instruksi']
        },
        // 6. KKP / Kertas Kerja
        {
            title: 'Kertas Kerja Pemeriksaan (KKP)',
            category: 'Pelaksanaan Audit',
            desc: 'Kertas kerja pengujian audit, sampel pengujian, & hasil analisis',
            icon: 'fa-folder-open',
            color: 'text-amber-700 bg-amber-100',
            url: '{{ route("working-papers.index") }}',
            keywords: ['kkp', 'kertas kerja', 'working paper', 'kertas kerja pemeriksaan', 'pengujian audit', 'bukti audit', 'audit sample']
        },
        // 7. DTS / Temuan Audit
        {
            title: 'Daftar Temuan Sementara (DTS)',
            category: 'Hasil Examination',
            desc: 'Daftar temuan audit, derajat risiko (High/Med/Low), kondisi & kriteria',
            icon: 'fa-magnifying-glass-chart',
            color: 'text-orange-700 bg-orange-100',
            url: '{{ route("findings.index") }}',
            keywords: ['dts', 'temuan', 'findings', 'temuan audit', 'derajat risiko', 'high risk', 'medium risk', 'low risk', 'kondisi', 'kriteria', 'sebab', 'akibat', 'risiko']
        },
        // 7b. Bank Temuan (tab menu DTS)
        {
            title: 'Bank Temuan',
            category: 'Hasil Examination',
            desc: 'Bank data temuan lintas engagement per direktorat, divisi, klasifikasi, & audit funding',
            icon: 'fa-magnifying-glass-chart',
            color: 'text-orange-700 bg-orange-100',
            url: '{{ route("findings.bank") }}',
            keywords: ['bank temuan', 'bank data', 'referensi temuan', 'klasifikasi temuan', 'direktorat', 'divisi', 'audit funding', 'temuan berulang']
        },
        // 7c. Audit Bank
        {
            title: 'Audit Bank',
            category: 'Hasil Examination',
            desc: 'Repositori dokumen audit historis per SPT: KKP, DTS, LHP, Exsum, MTL, BATL & Data Pendukung',
            icon: 'fa-building-columns',
            color: 'text-sky-700 bg-sky-100',
            url: '{{ route("audit-bank.index") }}',
            keywords: ['audit bank', 'arsip', 'repositori', 'dokumen audit', 'dokumen historis', 'spt', 'sop', 'manual', 'data pendukung', 'exsum', 'batl', 'kelengkapan dokumen']
        },
        // 8. MTL / Monitoring Tindak Lanjut
        {
            title: 'Monitoring Tindak Lanjut (MTL)',
            category: 'Tindak Lanjut',
            desc: 'Pantau status perbaikan divisi, komitmen tindak lanjut, & deadline',
            icon: 'fa-rotate-right',
            color: 'text-purple-700 bg-purple-100',
            url: '{{ route("tindak-lanjut.index") }}',
            keywords: ['mtl', 'tindak lanjut', 'monitoring', 'rekomendasi', 'action plan', 'auditee', 'komitmen', 'status perbaikan', 'overdue', 'perbaikan']
        },
        // 9. LHP / Reports
        {
            title: 'Laporan Audit (LHP)',
            category: 'Pelaporan Final',
            desc: 'Laporan Hasil Pemeriksaan: laporan audit final, opini audit, & penyampaian hasil pemeriksaan',
            icon: 'fa-file-contract',
            color: 'text-rose-700 bg-rose-100',
            url: '{{ route("lhps.index") }}',
            keywords: ['lhp', 'laporan audit', 'laporan hasil pemeriksaan', 'report', 'final report', 'laporan akhir', 'opini audit', 'laporan direksi']
        },
        // 10. EXSUM / Executive Summary
        {
            title: 'Executive Summary (EXSUM)',
            category: 'Pelaporan Final',
            desc: 'Ringkasan eksekutif laporan audit untuk jajaran Direksi & Komisaris',
            icon: 'fa-file-lines',
            color: 'text-rose-800 bg-rose-200',
            url: '{{ route("lhps.index") }}',
            keywords: ['exsum', 'executive summary', 'ringkasan eksekutif', 'ikhtisar audit', 'laporan direksi', 'komisaris']
        },
        // 11. BATL / Berita Acara
        {
            title: 'Berita Acara Tindak Lanjut (BATL)',
            category: 'Tindak Lanjut',
            desc: 'Berita acara hasil pemantauan tindak lanjut rekomendasi: Draft oleh Penyelia, disetujui Penanggungjawab',
            icon: 'fa-file-signature',
            color: 'text-teal-700 bg-teal-100',
            url: '{{ route("batls.index") }}',
            keywords: ['batl', 'berita acara', 'tindak lanjut', 'berita acara tindak lanjut', 'persetujuan batl']
        },
        // 12. Profile User
        {
            title: 'Pengaturan Profil Pengguna',
            category: 'Pengguna & Akun',
            desc: 'Ubah foto profil, nama, email, jabatan, & nomor telepon',
            icon: 'fa-user-gear',
            color: 'text-emerald-700 bg-emerald-100',
            action: "openHeaderModal('editProfileModal')",
            keywords: ['profil', 'profile', 'foto profil', 'edit profil', 'akun', 'account', 'nama', 'email', 'jabatan', 'phone', 'telepon', 'user']
        },
        // 13. Settings
        {
            title: 'Pengaturan Tampilan & Sistem',
            category: 'Pengguna & Akun',
            desc: 'Pengaturan preferensi tema visual, warna, & notifikasi sistem',
            icon: 'fa-sliders',
            color: 'text-slate-700 bg-slate-100',
            action: "openHeaderModal('settingsModal')",
            keywords: ['settings', 'pengaturan', 'tampilan', 'tema', 'dark mode', 'notifikasi', 'konfigurasi', 'preferensi']
        },
        @if (Auth::user()?->isAdministrator())
        // 14. Kelola Group Divisi & Direktorat
        {
            title: 'Master Data Group Divisi',
            category: 'Master Data System',
            desc: 'Group Divisi PT Citilink Indonesia (kode organisasi, direktorat, pejabat, status aktif, riwayat perubahan)',
            icon: 'fa-building',
            color: 'text-teal-700 bg-teal-100',
            url: '{{ route("departments.index") }}',
            keywords: ['group divisi', 'departemen', 'divisi', 'auditee', 'unit kerja', 'master data', 'kode lama', 'organisasi']
        },
        {
            title: 'Master Data Direktorat',
            category: 'Master Data System',
            desc: 'Direktorat PT Citilink Indonesia (BOD, DZ, DN, DF, DI, DO, ...) beserta Group Divisi di bawahnya',
            icon: 'fa-sitemap',
            color: 'text-teal-700 bg-teal-100',
            url: '{{ route("directorates.index") }}',
            keywords: ['direktorat', 'direktur', 'directorate', 'bod', 'struktur organisasi', 'master data']
        },
        @endif
        @can('manage-system')
        // 15. Backend Super Admin
        {
            title: 'Backend · Manajemen User',
            category: 'Backend Super Admin',
            desc: 'Tambah, ubah, nonaktifkan, dan hapus akun user beserta role-nya',
            icon: 'fa-users-gear',
            color: 'text-amber-700 bg-amber-100',
            url: '{{ route("backend.users.index") }}',
            keywords: ['user', 'pengguna', 'akun', 'manajemen user', 'tambah user', 'role', 'backend', 'password']
        },
        {
            title: 'Backend · Manajemen Group Divisi',
            category: 'Backend Super Admin',
            desc: 'Tambah, ubah, dan hapus Group Divisi',
            icon: 'fa-building',
            color: 'text-amber-700 bg-amber-100',
            url: '{{ route("backend.departments.index") }}',
            keywords: ['group divisi', 'divisi', 'manajemen group divisi', 'tambah group divisi', 'backend', 'organisasi']
        },
        {
            title: 'Backend · Perubahan Struktur',
            category: 'Backend Super Admin',
            desc: 'Ganti kode, pemekaran, peleburan, pindah direktorat, nonaktif / aktif kembali Group Divisi',
            icon: 'fa-code-branch',
            color: 'text-amber-700 bg-amber-100',
            url: '{{ route("backend.structure-changes.index") }}',
            keywords: ['perubahan struktur', 'ganti kode', 'pemekaran', 'peleburan', 'penyatuan', 'pindah direktorat', 'nonaktif', 'aktif kembali', 'reorganisasi']
        },
        {
            title: 'Backend · Manajemen Direktorat',
            category: 'Backend Super Admin',
            desc: 'Tambah, ubah, dan hapus Direktorat',
            icon: 'fa-sitemap',
            color: 'text-amber-700 bg-amber-100',
            url: '{{ route("backend.directorates.index") }}',
            keywords: ['direktorat', 'manajemen direktorat', 'tambah direktorat', 'backend', 'organisasi']
        },
        {
            title: 'Backend · Role & Hak Akses',
            category: 'Backend Super Admin',
            desc: 'Daftar role, cakupan akses, dan pemegangnya',
            icon: 'fa-user-shield',
            color: 'text-amber-700 bg-amber-100',
            url: '{{ route("backend.roles.index") }}',
            keywords: ['role', 'hak akses', 'permission', 'backend', 'akses']
        },
        @endcan
    @endif
    ];

    let searchDebounce = null;
    let searchSeq = 0;

    function renderCombinedSearch(q) {
        const query = (q || '').trim();

        // 1. Local menu items match
        const localFiltered = searchableItems.filter(item => {
            if (!query) return true;
            const qLower = query.toLowerCase();
            const titleMatch = item.title.toLowerCase().includes(qLower);
            const descMatch = item.desc.toLowerCase().includes(qLower);
            const catMatch = (item.category || '').toLowerCase().includes(qLower);
            const kwMatch = (item.keywords || []).some(k => k.toLowerCase().includes(qLower));
            return titleMatch || descMatch || catMatch || kwMatch;
        });

        if (query.length === 0) {
            if (clearSearchBtn) clearSearchBtn.classList.add('hidden');
            renderSearchResultsHTML(localFiltered, [], false);
            return;
        }

        if (clearSearchBtn) clearSearchBtn.classList.remove('hidden');

        // Render local matches + loading indicator if local matches empty
        renderSearchResultsHTML(localFiltered, [], true);

        // 2. Fetch real database items asynchronously
        if (searchDebounce) clearTimeout(searchDebounce);

        const seq = ++searchSeq;

        searchDebounce = setTimeout(() => {
            fetch('{{ route("search") }}?q=' + encodeURIComponent(query), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(res => {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(data => {
                if (seq !== searchSeq) return; // hasil pencarian lama, abaikan
                renderSearchResultsHTML(localFiltered, data.groups || [], false);
            })
            .catch(() => {
                if (seq !== searchSeq) return;
                renderSearchResultsHTML(localFiltered, [], false, true);
            });
        }, 250);
    }

    function renderSearchResultsHTML(localItems, apiGroups, isLoading, hasError) {
        let html = '';
        let totalItems = 0;

        if (isLoading) {
            html += '<div class="px-4 py-2 bg-white border-b border-gray-100 text-[11px] text-gray-500 flex items-center gap-2"><i class="fa-solid fa-spinner fa-spin text-citilinkGreen"></i> Mencari data audit di database...</div>';
        }
        if (hasError) {
            html += '<div class="px-4 py-2 bg-red-50 border-b border-red-100 text-[11px] text-red-600 flex items-center gap-2"><i class="fa-solid fa-circle-exclamation"></i> Gagal memuat data dari server. Menampilkan menu saja.</div>';
        }

        // 1. API Database Groups (SPT, PKPT, PKA, Findings, LHPs, Departments)
        if (apiGroups && apiGroups.length > 0) {
            apiGroups.forEach(group => {
                if (group.key === 'menu') return; // Skip duplicate static menu group
                if (!group.items || group.items.length === 0) return;

                totalItems += group.items.length;
                html += '<div class="px-3 py-1.5 bg-emerald-50/80 border-b border-gray-100 flex items-center justify-between text-[11px] font-bold text-citilinkDarkGreen tracking-wide uppercase shadow-2xs">' +
                    '<span class="flex items-center gap-1.5"><i class="fa-solid ' + escapeHtml(group.icon) + ' text-citilinkGreen text-xs"></i> ' + escapeHtml(group.label) + '</span>' +
                    '<span class="text-[9px] bg-white text-emerald-800 border border-emerald-200 px-1.5 py-0.2 rounded font-extrabold">' + group.items.length + ' data</span>' +
                    '</div>';

                group.items.forEach(item => {
                    const badgeHtml = item.badge ? '<span class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-200/60 shrink-0 ml-2">' + escapeHtml(item.badge) + '</span>' : '';
                    html += '<a href="' + escapeHtml(item.url) + '" class="flex items-center gap-3 px-4 py-2.5 bg-white hover:bg-emerald-50/70 border-b border-gray-100 transition group">' +
                        '<div class="w-7 h-7 rounded-lg bg-emerald-100 text-citilinkDarkGreen flex items-center justify-center shrink-0 shadow-2xs group-hover:scale-105 transition-transform"><i class="fa-solid ' + escapeHtml(group.icon) + ' text-xs"></i></div>' +
                        '<div class="min-w-0 flex-1"><div class="flex items-center justify-between"><p class="text-xs font-bold text-gray-900 group-hover:text-citilinkDarkGreen transition truncate">' + escapeHtml(item.title) + '</p>' + badgeHtml + '</div>' +
                        (item.subtitle ? '<p class="text-[11px] text-gray-400 truncate mt-0.5">' + escapeHtml(item.subtitle) + '</p>' : '') +
                        '</div>' +
                        '<i class="fa-solid fa-chevron-right text-[10px] text-gray-300 group-hover:text-citilinkGreen transition-transform group-hover:translate-x-0.5"></i>' +
                        '</a>';
                });
            });
        }

        // 2. Local Navigation & Features
        if (localItems && localItems.length > 0) {
            totalItems += localItems.length;
            if (apiGroups && apiGroups.length > 0) {
                html += '<div class="px-3 py-1.5 bg-gray-100/90 border-b border-gray-100 flex items-center justify-between text-[11px] font-bold text-gray-600 tracking-wide uppercase">' +
                    '<span class="flex items-center gap-1.5"><i class="fa-solid fa-compass text-gray-500 text-xs"></i> Navigasi & Fitur System</span>' +
                    '</div>';
            }

            localItems.forEach(item => {
                const clickAttr = item.action ? 'href="javascript:void(0)" onclick="' + item.action + '; document.getElementById(\'searchDropdown\').classList.remove(\'active\');"' : 'href="' + item.url + '"';
                const categoryBadge = item.category ? '<span class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded bg-gray-100 text-gray-500 shrink-0 ml-2">' + item.category + '</span>' : '';

                html += '<a ' + clickAttr + ' class="flex items-center gap-3 px-4 py-2.5 bg-white hover:bg-emerald-50/70 border-b border-gray-50 transition group">' +
                    '<div class="w-8 h-8 rounded-xl ' + item.color + ' flex items-center justify-center shrink-0 shadow-2xs group-hover:scale-105 transition-transform"><i class="fa-solid ' + item.icon + ' text-xs"></i></div>' +
                    '<div class="min-w-0 flex-1"><div class="flex items-center justify-between"><p class="text-xs font-bold text-gray-800 group-hover:text-citilinkDarkGreen transition truncate">' + item.title + '</p>' + categoryBadge + '</div><p class="text-[11px] text-gray-400 truncate mt-0.5">' + item.desc + '</p></div>' +
                    '<i class="fa-solid fa-chevron-right text-[10px] text-gray-300 group-hover:text-citilinkGreen transition-transform group-hover:translate-x-0.5"></i>' +
                    '</a>';
            });
        }

        if (isLoading && totalItems === 0 && !hasError) {
            searchResults.innerHTML = '<div class="px-4 py-8 text-xs text-gray-500 text-center bg-white flex flex-col items-center justify-center"><i class="fa-solid fa-spinner fa-spin text-citilinkGreen text-2xl mb-2 block"></i><p class="font-bold text-gray-700">Mencari data...</p><p class="text-[11px] text-gray-400 mt-0.5">Mencari di seluruh modul & dokumen audit</p></div>';
        } else if (totalItems === 0) {
            searchResults.innerHTML = html + '<div class="px-4 py-8 text-xs text-gray-400 text-center bg-white"><i class="fa-solid fa-magnifying-glass-slash text-2xl text-gray-300 mb-2 block"></i><p class="font-bold text-gray-600 mb-1">Tidak ditemukan hasil pencarian</p><p class="text-[11px] text-gray-400">Coba kata kunci lain seperti nomor SPT, judul audit, temuan, atau divisi</p></div>';
        } else {
            searchResults.innerHTML = html;
        }
    }

    if (searchInput) {
        searchInput.addEventListener('focus', function () {
            const query = this.value.trim();
            if (query.length > 0) {
                searchDropdown.classList.add('active');
                renderCombinedSearch(query);
            } else {
                searchDropdown.classList.remove('active');
            }
        });

        searchInput.addEventListener('input', function () {
            const query = this.value.trim();
            if (query.length > 0) {
                searchDropdown.classList.add('active');
                renderCombinedSearch(query);
            } else {
                searchDropdown.classList.remove('active');
                if (clearSearchBtn) clearSearchBtn.classList.add('hidden');
            }
        });

        if (clearSearchBtn) {
            clearSearchBtn.addEventListener('click', function () {
                searchInput.value = '';
                if (clearSearchBtn) clearSearchBtn.classList.add('hidden');
                searchDropdown.classList.remove('active');
                searchInput.focus();
            });
        }

        // Keyboard shortcut Ctrl + K / Cmd + K
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k' && !document.querySelector('[data-doc-editor]')) { // di editor file, Ctrl+K = tautan
                e.preventDefault();
                searchInput.focus();
                if (searchInput.value.trim().length > 0) {
                    searchDropdown.classList.add('active');
                    renderCombinedSearch(searchInput.value.trim());
                }
            }
            if (e.key === 'Escape') {
                closeAll();
                searchDropdown.classList.remove('active');
                document.querySelectorAll('[id$="Modal"]').forEach(m => m.classList.add('hidden'));
            }
        });
    }

    // ---- DROPDOWN LOGIC ----
    const notifBtn = document.getElementById('notifBtn');
    const notifDropdown = document.getElementById('notifDropdown');

    const userBtn = document.getElementById('userBtn');
    const userDropdown = document.getElementById('userDropdown');
    const userArrow = document.getElementById('userArrow');

    const overlay = document.getElementById('dropdownOverlay');

    function closeAll() {
        notifDropdown && notifDropdown.classList.remove('active');
        userDropdown && userDropdown.classList.remove('active');
        searchDropdown && searchDropdown.classList.remove('active');
        overlay && overlay.classList.remove('active');
        if (userArrow) userArrow.style.transform = '';
    }

    function toggleDropdown(dropdown, arrowEl) {
        const isActive = dropdown.classList.contains('active');
        closeAll();
        if (!isActive) {
            dropdown.classList.add('active');
            overlay.classList.add('active');
            if (arrowEl) arrowEl.style.transform = 'rotate(180deg)';
        }
    }

    if (notifBtn) notifBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        toggleDropdown(notifDropdown, null);
        if (notifDropdown.classList.contains('active')) refreshNotifications();
    });

    if (userBtn) userBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        toggleDropdown(userDropdown, userArrow);
    });

    if (overlay) overlay.addEventListener('click', closeAll);

    // Klik di luar panel Notifikasi / menu profil menutupnya. Overlay di atas tidak cukup:
    // header memakai backdrop-filter sehingga overlay "fixed" hanya selebar header.
    // Fase capture dipakai agar tetap jalan walau elemen halaman memanggil stopPropagation.
    document.addEventListener('pointerdown', function (e) {
        const openDropdowns = [notifDropdown, userDropdown].filter(d => d && d.classList.contains('active'));
        if (!openDropdowns.length) return;
        const inside = [notifDropdown, notifBtn, userDropdown, userBtn].some(el => el && el.contains(e.target));
        if (!inside) closeAll();
    }, true);

    // Klik ke dalam iframe (pratinjau dokumen) tidak mengirim event ke halaman; window kehilangan fokus.
    window.addEventListener('blur', function () {
        if (document.activeElement && document.activeElement.tagName === 'IFRAME') closeAll();
    });

    document.addEventListener('click', function (e) {
        if (searchInput && !searchInput.contains(e.target) && searchDropdown && !searchDropdown.contains(e.target)) {
            searchDropdown.classList.remove('active');
        }
    });
});
