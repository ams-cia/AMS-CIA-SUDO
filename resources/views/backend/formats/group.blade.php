{{-- Backend · Perubahan Format Surat · satu jenis surat (SPT: tiga tipe) --}}
<x-app-layout>
    <x-feature-banner
        badge="BACKEND · PERUBAHAN FORMAT SURAT"
        :icon="'fa-solid '.$icon"
        :title="'Format '.$label"
        description="Format yang aktif dipakai dokumen yang belum disetujui. Dokumen yang sudah disetujui tetap memakai format saat disetujui."
    >
        <x-slot name="actions">
            <a href="{{ route('backend.formats.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20"><i class="fa-solid fa-arrow-left"></i> Semua Surat</a>
        </x-slot>
    </x-feature-banner>

    @include('backend.formats.flash')

    @php $fmt = fn ($date) => $date?->locale('id')->translatedFormat('d M Y H:i'); @endphp
    <div class="space-y-6">
        @foreach ($types as $item)
            @php [$type, $active, $draft] = [$item['type'], $item['active'], $item['draft']]; @endphp
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-6" data-format-type="{{ $type->key }}">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h3 class="text-base font-black text-gray-900">{{ $type->label() }}</h3>
                        <p class="mt-1 text-xs text-gray-500">Format aktif:
                            <strong class="text-citilinkDarkGreen">{{ $active ? "Versi {$active->version} — {$active->name}" : 'Format bawaan AMS' }}</strong>
                            @if ($item['activation']) · sejak {{ $fmt($item['activation']->activated_at) }} oleh {{ $item['activation']->activator->name ?? '-' }} @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('backend.formats.preview', ['type' => $type->key, 'format' => $active->id ?? 'bawaan']) }}" target="_blank" class="px-3.5 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-1.5"><i class="fa-regular fa-eye"></i> Lihat format aktif</a>
                        @unless ($draft)
                            <form method="POST" action="{{ route('backend.formats.store', $type->key) }}">
                                @csrf
                                <input type="hidden" name="source" value="active">
                                <button class="px-3.5 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5"><i class="fa-solid fa-plus"></i> Buat Format Baru</button>
                            </form>
                        @endunless
                    </div>
                </div>

                @if ($draft)
                    <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 flex flex-wrap items-center justify-between gap-3" data-format-draft>
                        <p class="text-xs text-amber-900 min-w-0"><i class="fa-solid fa-pen-ruler mr-1"></i> <strong>Draft: {{ $draft->name }}</strong>
                            — terakhir disimpan {{ $fmt($draft->updated_at) }} oleh {{ $draft->updater->name ?? '-' }}. Belum dipakai di front end.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('backend.formats.edit', $type->key) }}" class="px-3.5 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5"><i class="fa-solid fa-pen"></i> Lanjutkan Edit</a>
                            <a href="{{ route('backend.formats.preview', $type->key) }}" target="_blank" class="px-3 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg"><i class="fa-regular fa-eye"></i> Pratinjau</a>
                            <form method="POST" action="{{ route('backend.formats.publish', $type->key) }}" data-confirm-tone="warning" data-confirm-ok="Ya, Aktifkan" data-confirm="Aktifkan format ini? Seluruh dokumen {{ $type->label() }} yang belum disetujui langsung memakai format ini.">
                                @csrf
                                <button class="px-3 py-2 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold rounded-lg"><i class="fa-solid fa-bolt"></i> Aktifkan</button>
                            </form>
                            <form method="POST" action="{{ route('backend.formats.destroy', $type->key) }}" data-confirm="Hapus draft format ini? Format yang sedang dipakai tidak berubah.">
                                @csrf @method('DELETE')
                                <button class="px-3 py-2 bg-white border border-red-200 text-red-700 hover:bg-red-50 text-xs font-bold rounded-lg" title="Hapus draft" aria-label="Hapus draft"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                        </div>
                    </div>
                @endif

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="text-left text-[10px] uppercase tracking-wider text-gray-400 border-b border-gray-100">
                                <th class="py-2 pr-4 font-bold">Versi</th><th class="py-2 pr-4 font-bold">Nama Format</th><th class="py-2 pr-4 font-bold">Pertama Diaktifkan</th><th class="py-2 pr-4 font-bold">Catatan</th><th class="py-2 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach ($item['formats']->concat([null]) as $format)
                                @php $isActive = ($active->id ?? null) === ($format->id ?? null); @endphp
                                <tr>
                                    <td class="py-2.5 pr-4 font-black text-gray-800 whitespace-nowrap">{{ $format ? 'Versi '.$format->version : 'Bawaan' }}
                                        @if ($isActive)<span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">AKTIF</span>@endif</td>
                                    <td class="py-2.5 pr-4 text-gray-700">{{ $format->name ?? 'Format bawaan AMS' }}</td>
                                    <td class="py-2.5 pr-4 text-gray-500 whitespace-nowrap">{{ $format ? $fmt($format->published_at) : '-' }}</td>
                                    <td class="py-2.5 pr-4 text-gray-500">{{ $format->note ?? '' }}</td>
                                    <td class="py-2.5">
                                        <div class="flex items-center justify-end gap-2">
                                            <a href="{{ route('backend.formats.preview', ['type' => $type->key, 'format' => $format->id ?? 'bawaan']) }}" target="_blank" class="text-gray-500 hover:text-citilinkDarkGreen font-bold whitespace-nowrap"><i class="fa-regular fa-eye"></i> Lihat</a>
                                            @unless ($draft)
                                                <form method="POST" action="{{ route('backend.formats.store', $type->key) }}">
                                                    @csrf
                                                    <input type="hidden" name="source" value="{{ $format->id ?? 'bawaan' }}">
                                                    <button class="text-gray-500 hover:text-citilinkDarkGreen font-bold whitespace-nowrap"><i class="fa-regular fa-copy"></i> Salin jadi draft</button>
                                                </form>
                                            @endunless
                                            @unless ($isActive)
                                                <form method="POST" action="{{ route('backend.formats.activate', $type->key) }}" data-confirm-tone="warning" data-confirm-ok="Ya, Pakai"
                                                    data-confirm="Pakai {{ $format ? 'Versi '.$format->version : 'format bawaan' }} untuk {{ $type->label() }}? Berlaku untuk dokumen yang belum disetujui.">
                                                    @csrf
                                                    @if ($format)<input type="hidden" name="format" value="{{ $format->id }}">@endif
                                                    <button class="text-amber-700 hover:text-amber-900 font-bold whitespace-nowrap"><i class="fa-solid fa-rotate-left"></i> Pakai</button>
                                                </form>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($item['history']->isNotEmpty())
                    <details class="mt-4 text-xs">
                        <summary class="cursor-pointer font-bold text-gray-500 hover:text-citilinkDarkGreen">Riwayat pemakaian format ({{ $item['history']->count() }} terakhir)</summary>
                        <ul class="mt-2 space-y-1 text-gray-600">
                            @foreach ($item['history'] as $entry)
                                <li>{{ $fmt($entry->activated_at) }} — <strong>{{ $entry->format ? 'Versi '.$entry->format->version.' · '.$entry->format->name : 'Format bawaan AMS' }}</strong> oleh {{ $entry->activator->name ?? '-' }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endforeach
    </div>
</x-app-layout>
