{{-- Tombol Edit & Hapus pada baris tabel Alpine, hanya untuk Administrator (Gate manage-data).
     Baris (row) harus berisi edit_url dan delete_url. $label: ekspresi Alpine untuk nama data pada konfirmasi hapus. --}}
@can('manage-data')
    <a :href="row.edit_url" class="inline-flex px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Edit</a>
    <form :action="row.delete_url" method="POST" class="inline" @submit="if (!confirm('Hapus ' + {{ $label }} + '?')) $event.preventDefault()">
        @csrf
        @method('DELETE')
        <button type="submit" class="inline-flex px-3 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 text-xs font-semibold rounded-lg transition">Hapus</button>
    </form>
@endcan
