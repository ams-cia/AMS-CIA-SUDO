{{-- Modal konfirmasi keluar. --}}
<!-- 4. LOGOUT CONFIRMATION MODAL -->
<div id="logoutModal" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 w-full max-w-sm overflow-hidden text-center p-6 animate-in fade-in zoom-in-95 duration-150">
        <div class="w-14 h-14 rounded-2xl bg-red-100 text-red-600 flex items-center justify-center text-2xl mx-auto mb-3 shadow-inner">
            <i class="fa-solid fa-power-off"></i>
        </div>
        <h3 class="text-base font-black text-gray-900 mb-1">Konfirmasi Keluar System</h3>
        <p class="text-xs text-gray-500 leading-relaxed mb-5">
            Apakah Anda yakin ingin keluar dari Citilink Internal Audit Management System?
        </p>

        <div class="flex items-center gap-3">
            <button onclick="closeHeaderModal('logoutModal')" class="flex-1 py-2.5 text-xs font-bold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-xl transition">
                Batal
            </button>
            <form method="POST" action="{{ route('logout') }}" class="flex-1">
                @csrf
                <button type="submit" class="w-full py-2.5 text-xs font-extrabold bg-red-600 hover:bg-red-700 text-white rounded-xl shadow-md transition flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-right-from-bracket"></i> Ya, Keluar
                </button>
            </form>
        </div>
    </div>
</div>

