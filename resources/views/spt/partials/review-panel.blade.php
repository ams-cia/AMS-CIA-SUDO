{{-- Panel komentar review ala Google Docs — dipakai draft SPT dan tinjauan KKP.
     $review['composerRole'] (opsional): label peran penulis komentar; $review['documentLabel']: nama dokumen pada petunjuk. --}}
<aside class="print:hidden w-full lg:w-[23rem] shrink-0 lg:sticky lg:top-0 lg:max-h-[calc(100vh-7.5rem)] flex flex-col bg-gray-50/80 border border-gray-200 rounded-xl shadow-sm overflow-hidden">
    <!-- Header panel -->
    <div class="shrink-0 px-4 py-3 bg-white border-b border-gray-200">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-sm font-black text-gray-900 flex items-center gap-2">
                <i class="fa-regular fa-comments text-citilinkDarkGreen"></i> Komentar Review
            </h3>
            @if ($review['canComment'])
                <button type="button" @click="openComposer(true)"
                    class="inline-flex items-center gap-1 whitespace-nowrap text-[11px] font-bold text-citilinkDarkGreen bg-emerald-50 hover:bg-emerald-100 px-2.5 py-1 rounded-lg transition" title="Komentar yang tidak menempel pada teks tertentu">
                    <i class="fa-solid fa-plus text-[10px]"></i> Komentar umum
                </button>
            @endif
        </div>
        <div class="mt-2 flex items-center gap-1 text-[11px] font-semibold">
            <button type="button" @click="showResolved = false"
                class="flex-1 py-1.5 rounded-lg transition" :class="!showResolved ? 'bg-citilinkDarkGreen text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
                Terbuka (<span x-text="openThreads.length"></span>)
            </button>
            <button type="button" @click="showResolved = true"
                class="flex-1 py-1.5 rounded-lg transition" :class="showResolved ? 'bg-citilinkDarkGreen text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
                Selesai (<span x-text="resolvedThreads.length"></span>)
            </button>
        </div>
    </div>

    <div x-ref="panel" class="flex-1 overflow-y-auto p-3 space-y-3">
        <!-- Komposer komentar baru -->
        <template x-if="draft">
            <div class="rounded-xl border-2 border-sky-300 bg-white shadow-md p-3.5">
                <div class="flex items-center gap-2 mb-2">
                    <x-user-avatar :user="Auth::user()" class="h-7 w-7 rounded-full text-[10px]" />
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-gray-900 truncate">{{ Auth::user()->name }}</p>
                        <p class="text-[10px] text-gray-500">{{ $review['composerRole'] ?? $spt->roleLabelFor(Auth::user()) }}</p>
                    </div>
                </div>
                <template x-if="draft.quote">
                    <div class="mb-2 border-l-2 border-sky-400 pl-2 text-[11px] italic text-gray-500 line-clamp-3" x-text="'“' + draft.quote + '”'"></div>
                </template>
                <template x-if="!draft.quote">
                    <p class="mb-2 text-[11px] text-gray-500"><i class="fa-solid fa-globe"></i> Komentar umum untuk seluruh dokumen</p>
                </template>
                <textarea x-ref="composer" x-model="draft.body" rows="3" placeholder="Tulis komentar... (mis. bagian yang perlu diperbaiki)"
                    @keydown.ctrl.enter="submitDraft()" @keydown.escape.stop="cancelDraft()"
                    class="w-full text-xs border-gray-300 rounded-lg focus:ring-2 focus:ring-citilinkGreen/30 focus:border-citilinkGreen"></textarea>
                <p x-show="draftError" x-text="draftError" class="mt-1 text-[11px] text-red-600"></p>
                <div class="mt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="cancelDraft()" class="px-3 py-1.5 text-xs font-bold text-gray-600 hover:bg-gray-100 rounded-lg">Batal</button>
                    <button type="button" @click="submitDraft()" :disabled="busy || !draft.body.trim()"
                        class="px-3.5 py-1.5 text-xs font-bold bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-50 text-white rounded-lg inline-flex items-center gap-1.5">
                        <i class="fa-solid" :class="busy ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i> Komentar
                    </button>
                </div>
            </div>
        </template>

        <!-- Daftar thread -->
        <template x-for="t in visibleThreads" :key="t.id">
            <div :id="'comment-' + t.id" @click="activate(t.id, 'doc')"
                class="rounded-xl border shadow-sm transition cursor-pointer"
                :class="[t.kind === 'edit' ? 'bg-sky-50/70' : 'bg-white', active === t.id ? 'border-amber-400 ring-2 ring-amber-200 shadow-md' : (t.kind === 'edit' ? 'border-sky-200 hover:border-sky-300' : 'border-gray-200 hover:border-gray-300')]">
                <div class="p-3.5">
                    <!-- Penulis + aksi -->
                    <div class="flex items-start gap-2">
                        <span class="relative inline-flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-citilinkDarkGreen to-emerald-600 text-[10px] font-bold text-white">
                            <span x-text="t.author.initials"></span>
                            <template x-if="t.author.photo_url"><img :src="t.author.photo_url" alt="" class="absolute inset-0 h-full w-full object-cover"></template>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-gray-900 truncate" x-text="t.author.name"></p>
                            <p class="text-[10px] text-gray-500 truncate">
                                <span class="font-semibold" :class="roleClass(t.author.role)" x-text="t.author.role"></span>
                                · <span :title="t.created_at" x-text="t.time"></span>
                            </p>
                        </div>
                        <div class="flex items-center gap-0.5 shrink-0" @click.stop>
                            <template x-if="t.can_resolve">
                                <button type="button" @click="toggleResolve(t)" :disabled="busy"
                                    class="w-7 h-7 rounded-full flex items-center justify-center transition"
                                    :class="t.resolved ? 'text-gray-400 hover:text-amber-600 hover:bg-amber-50' : 'text-blue-600 hover:bg-blue-50'"
                                    :title="t.resolved ? 'Buka kembali' : 'Tandai selesai'">
                                    <i class="fa-solid" :class="t.resolved ? 'fa-rotate-left' : 'fa-check'"></i>
                                </button>
                            </template>
                            <template x-if="t.can_delete">
                                <button type="button" @click="remove(t)" :disabled="busy" title="Hapus komentar"
                                    class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-red-600 hover:bg-red-50 transition">
                                    <i class="fa-regular fa-trash-can text-xs"></i>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Kutipan teks yang dikomentari -->
                    <template x-if="t.quote">
                        <div class="mt-2">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-gray-400" x-text="t.section_label"></span>
                            <div class="mt-0.5 border-l-2 pl-2 text-[11px] italic line-clamp-3"
                                :class="isDetached(t) ? 'border-gray-300 text-gray-400 line-through' : 'border-amber-400 text-gray-500'"
                                x-text="'“' + t.quote + '”'"></div>
                            <p x-show="isDetached(t)" class="mt-1 text-[10px] text-gray-500"><i class="fa-solid fa-link-slash"></i> Teks yang dikomentari sudah diubah/dihapus.</p>
                        </div>
                    </template>
                    <template x-if="!t.quote && t.kind !== 'edit'">
                        <p class="mt-2 text-[10px] font-bold uppercase tracking-wide text-gray-400"><i class="fa-solid fa-globe"></i> Komentar umum</p>
                    </template>
                    <template x-if="t.kind === 'edit'">
                        <p class="mt-2 text-[10px] font-bold uppercase tracking-wide text-sky-700" data-edit-log><i class="fa-solid fa-pen"></i> Aktivitas edit</p>
                    </template>

                    <p class="mt-2 text-xs text-gray-800 leading-relaxed whitespace-pre-line break-words" x-text="t.body"></p>

                    <!-- Balasan -->
                    <template x-if="t.replies.length">
                        <div class="mt-3 pt-3 border-t border-gray-100 space-y-3">
                            <template x-for="r in t.replies" :key="r.id">
                                <div class="flex items-start gap-2">
                                    <span class="relative inline-flex h-6 w-6 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-citilinkDarkGreen to-emerald-600 text-[9px] font-bold text-white">
                                        <span x-text="r.author.initials"></span>
                                        <template x-if="r.author.photo_url"><img :src="r.author.photo_url" alt="" class="absolute inset-0 h-full w-full object-cover"></template>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1">
                                            <p class="text-[11px] font-bold text-gray-900 truncate" x-text="r.author.name"></p>
                                            <template x-if="r.can_delete">
                                                <button type="button" @click.stop="remove(r)" :disabled="busy" title="Hapus balasan"
                                                    class="ml-auto text-gray-300 hover:text-red-600 transition"><i class="fa-regular fa-trash-can text-[10px]"></i></button>
                                            </template>
                                        </div>
                                        <p class="text-[10px] text-gray-500">
                                            <span class="font-semibold" :class="roleClass(r.author.role)" x-text="r.author.role"></span>
                                            · <span :title="r.created_at" x-text="r.time"></span>
                                        </p>
                                        <p class="mt-1 text-xs text-gray-800 leading-relaxed whitespace-pre-line break-words" x-text="r.body"></p>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- Status selesai -->
                    <template x-if="t.resolved">
                        <p class="mt-3 text-[11px] font-semibold text-emerald-700 bg-emerald-50 rounded-lg px-2.5 py-1.5">
                            <i class="fa-solid fa-circle-check"></i> Diselesaikan oleh <span x-text="t.resolved_by"></span> · <span x-text="t.resolved_time"></span>
                        </p>
                    </template>

                    <!-- Balas -->
                    @if ($review['canComment'])
                        <div x-show="active === t.id" class="mt-3" @click.stop>
                            <textarea x-model="replyDrafts[t.id]" rows="2" placeholder="Balas... (mis. sudah diperbaiki)"
                                @keydown.ctrl.enter="reply(t)"
                                class="w-full text-xs border-gray-300 rounded-lg focus:ring-2 focus:ring-citilinkGreen/30 focus:border-citilinkGreen"></textarea>
                            <p x-show="t.resolved" class="mt-1 text-[10px] text-gray-500">Membalas akan membuka kembali komentar ini.</p>
                            <div class="mt-1.5 flex justify-end">
                                <button type="button" @click="reply(t)" :disabled="busy || !(replyDrafts[t.id] || '').trim()"
                                    class="px-3 py-1.5 text-[11px] font-bold bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-50 text-white rounded-lg inline-flex items-center gap-1.5">
                                    <i class="fa-solid fa-reply"></i> Balas
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </template>

        <!-- Kosong -->
        <template x-if="!draft && visibleThreads.length === 0">
            <div class="text-center py-10 px-4">
                <div class="w-12 h-12 mx-auto mb-3 rounded-2xl bg-white border border-gray-200 text-gray-400 flex items-center justify-center">
                    <i class="fa-regular" :class="showResolved ? 'fa-circle-check' : 'fa-comment-dots'"></i>
                </div>
                <p class="text-sm font-bold text-gray-700" x-text="showResolved ? 'Belum ada komentar selesai' : 'Belum ada komentar terbuka'"></p>
                @if ($review['canComment'])
                    <p class="text-xs text-gray-500 mt-1" x-show="!showResolved">Blok teks pada {{ $review['documentLabel'] ?? 'draft SPT' }} lalu klik <strong>Tambah komentar</strong>.</p>
                @endif
            </div>
        </template>
    </div>
</aside>
