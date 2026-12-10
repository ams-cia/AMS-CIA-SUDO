@use('App\Models\AuditDocument')
{{-- Menu Documents sebagai ruang file. Perilaku: resources/js/documents/files.js; gaya: resources/css/documents.css --}}
<x-app-layout>
    @php
        $config = [
            'docs' => $documents->values(),
            'trash' => $trash,
            'folders' => $folders,
            'categories' => collect(AuditDocument::CATEGORIES)->except(AuditDocument::GENERAL)->map(fn ($meta, $name) => ['name' => $name, 'icon' => $meta['icon'], 'hint' => $meta['hint'], 'count' => $categoryCounts[$name] ?? 0])->values(),
            'general' => AuditDocument::GENERAL,
            'category' => $selectedCategory,
            'folder' => request()->integer('folder') ?: null,
            'isAdmin' => auth()->user()->can('manage-data'),
            'fileTypes' => AuditDocument::FILE_TYPES,
            'urls' => [
                'new' => route('documents.new'), 'upload' => route('documents.upload'), 'move' => route('documents.move'), 'trash' => route('documents.trash'),
                'restore' => route('documents.restore'), 'purge' => route('documents.purge'), 'star' => route('documents.star'), 'opened' => route('documents.opened'),
                'folders' => route('documents.folders.store'), 'folder' => route('documents.folders.update', '__ID__'), 'rename' => route('documents.rename', '__ID__'),
                'compare' => route('documents.compare'), 'create' => route('documents.create'), 'index' => route('documents.index'),
            ],
        ];
    @endphp

    <div class="df" x-data="documentFiles(@js($config))" @keydown.escape.window="closeMenus()" @click.window="closeMenus()"
        @dragover.prevent="dragOver($event)" @dragleave="dragLeave($event)" @drop.prevent="drop($event)">
        <!-- Bilah atas: judul & aksi -->
        <header class="df-top">
            <h1>Documents</h1>
            <div class="df-tools">
                <div class="df-tool-wrap" @click.stop>
                    <button type="button" class="df-tool" @click="menu = menu === 'create' ? null : 'create'" :aria-expanded="menu === 'create'"><i class="fa-solid fa-circle-plus"></i><span>Create</span></button>
                    <div class="df-menu" x-show="menu === 'create'" x-cloak>
                        <button type="button" @click="askNew('docx')"><i class="fa-solid fa-file-word is-word"></i> Dokumen Word</button>
                        <button type="button" @click="askNew('xlsx')"><i class="fa-solid fa-file-excel is-sheet"></i> Spreadsheet</button>
                        <button type="button" @click="askFolder()"><i class="fa-solid fa-folder is-folder"></i> Folder</button>
                        <hr>
                        <a :href="createUrl"><i class="fa-solid fa-link"></i> Upload Document dengan detail audit</a>
                    </div>
                </div>
                <span class="df-sep"></span>
                <button type="button" class="df-tool" :disabled="selected.length !== 1" @click="open(selectedItems[0])"><i class="fa-regular fa-folder-open"></i><span>Open</span></button>
                <template x-if="view !== 'trash'">
                    <div class="df-tools">
                        <button type="button" class="df-tool" :disabled="!canManageSelected" @click="askMove(selectedIds)" :title="manageHint"><i class="fa-solid fa-file-export"></i><span>Move</span></button>
                        <button type="button" class="df-tool" :disabled="!canCompare" @click="compare()" title="Pilih dua file Word atau dua spreadsheet"><i class="fa-solid fa-code-compare"></i><span>Compare</span></button>
                        <button type="button" class="df-tool" :disabled="!canManageSelected" @click="trash(selectedIds)" :title="manageHint"><i class="fa-regular fa-trash-can"></i><span>Move to trash</span></button>
                    </div>
                </template>
                <template x-if="view === 'trash'">
                    <div class="df-tools">
                        <button type="button" class="df-tool" :disabled="!selectedIds.length" @click="restore(selectedIds)"><i class="fa-solid fa-rotate-left"></i><span>Restore</span></button>
                        <button type="button" class="df-tool" x-show="isAdmin" :disabled="!selectedIds.length" @click="purge(selectedIds)"><i class="fa-solid fa-trash"></i><span>Hapus permanen</span></button>
                    </div>
                </template>
                <label class="df-tool" title="Upload file ke folder ini"><i class="fa-solid fa-circle-up"></i><span>Upload</span>
                    <input type="file" multiple class="sr-only" accept="{{ collect(AuditDocument::FILE_TYPES)->map(fn ($type) => '.'.$type)->implode(',') }}" @change="upload($event.target.files); $event.target.value = ''">
                </label>
                <div class="df-search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" x-model="search" placeholder="Search documents..." aria-label="Cari dokumen"></div>
            </div>
        </header>

        <nav class="df-tabs" role="tablist">
            @foreach (['all' => 'All Files', 'recent' => 'Recent Files', 'starred' => 'Starred', 'trash' => 'Trash'] as $key => $label)
                <button type="button" role="tab" :class="view === '{{ $key }}' && 'is-active'" @click="setView('{{ $key }}')">{{ $label }}</button>
            @endforeach
        </nav>

        @if (session('status'))
            <p class="df-flash"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</p>
        @endif
        <p class="df-flash" :class="flash.tone === 'bad' && 'is-bad'" x-show="flash.text" x-cloak x-text="flash.text" role="status"></p>
        <p class="df-flash" x-show="progress" x-cloak><i class="fa-solid fa-spinner fa-spin"></i> <span x-text="progress"></span></p>

        <div class="df-body">
            <!-- Pohon folder -->
            <aside class="df-tree" x-show="view === 'all'">
                <button type="button" class="df-node" :class="isPlace('root') && 'is-active'" @click="go('root')"><i class="fa-solid fa-folder-open"></i><span>Files</span></button>
                <p class="df-tree-label">Folder</p>
                <template x-for="node in folderTree" :key="'f' + node.id">
                    <button type="button" class="df-node" :class="isPlace('folder', node.id) && 'is-active'" :style="`padding-left:${1.4 + node.depth}rem`" @click="go('folder', node.id)">
                        <i class="fa-regular fa-folder"></i><span x-text="node.name"></span>
                    </button>
                </template>
                <button type="button" class="df-node is-add" @click="askFolder()"><i class="fa-solid fa-plus"></i><span>Folder baru</span></button>
                <p class="df-tree-label">Dokumen Audit</p>
                <template x-for="category in categories" :key="category.name">
                    <button type="button" class="df-node" :class="isPlace('category', category.name) && 'is-active'" @click="go('category', category.name)" :title="category.hint">
                        <i class="fa-regular fa-folder"></i><span x-text="category.name"></span><small x-text="category.count"></small>
                    </button>
                </template>
            </aside>

            <section class="df-list">
                <div class="df-crumbs" x-show="view === 'all'">
                    <template x-for="(crumb, index) in crumbs" :key="index">
                        <span><button type="button" @click="go(crumb.type, crumb.id)" x-text="crumb.name"></button><i class="fa-solid fa-chevron-right" x-show="index < crumbs.length - 1"></i></span>
                    </template>
                    <small x-show="search.trim()" x-cloak>Pencarian di seluruh dokumen</small>
                </div>
                <div class="df-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th class="w-check"><input type="checkbox" :checked="allChecked" @change="toggleAll($event.target.checked)" aria-label="Pilih semua di halaman ini"></th>
                                <th class="w-star"></th>
                                <th class="w-icon"></th>
                                @foreach (['name' => 'NAME', 'type' => 'TYPE', 'by' => 'CREATED BY', 'modified' => 'LAST MODIFIED'] as $key => $label)
                                    <th class="is-{{ $key }}" :aria-sort="sortKey === '{{ $key }}' ? (sortDir > 0 ? 'ascending' : 'descending') : 'none'">
                                        <button type="button" @click="sortBy('{{ $key }}')" :class="sortKey === '{{ $key }}' && 'is-sorted'">@if ($key === 'modified')<span x-text="view === 'trash' ? 'DELETED' : (view === 'recent' ? 'LAST OPENED' : 'LAST MODIFIED')">LAST MODIFIED</span>@else{{ $label }}@endif
                                            <i class="fa-solid" x-show="sortKey === '{{ $key }}'" :class="sortDir > 0 ? 'fa-caret-up' : 'fa-caret-down'"></i></button>
                                    </th>
                                @endforeach
                                <th class="w-menu"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="item in pager.slice(filtered)" :key="item.key">
                                <tr :class="selected.includes(item.key) && 'is-selected'" @dblclick="open(item)">
                                    <td><input type="checkbox" :checked="selected.includes(item.key)" @change="toggle(item.key)" :aria-label="'Pilih ' + item.title" :disabled="item.kind === 'folder' || item.kind === 'category'"></td>
                                    <td>
                                        <button type="button" class="df-star" :class="item.starred && 'is-on'" x-show="item.kind !== 'folder' && item.kind !== 'category' && view !== 'trash'" @click="star(item)" :aria-label="item.starred ? 'Hapus bintang' : 'Beri bintang'" :title="item.starred ? 'Hapus bintang' : 'Beri bintang'">
                                            <i :class="item.starred ? 'fa-solid fa-star' : 'fa-regular fa-star'"></i>
                                        </button>
                                    </td>
                                    <td><span class="df-icon" :class="'is-' + iconOf(item)[1]"><i class="fa-solid" :class="iconOf(item)[0]"></i></span></td>
                                    <td class="is-name">
                                        <a :href="item.url || '#'" @click="clickName($event, item)" :title="item.tip" x-text="item.title"></a>
                                        <span class="df-lock" x-show="item.locked_by" x-cloak :title="'Sedang diedit ' + item.locked_by"><i class="fa-solid fa-pen"></i> <span x-text="item.locked_by"></span></span>
                                    </td>
                                    <td class="is-type"><span x-text="item.type"></span><small class="df-status" :class="'is-' + (item.status || '').toLowerCase().replace(' ', '-')" x-show="item.status" x-text="item.status"></small></td>
                                    <td class="is-by" x-text="item.by"></td>
                                    <td class="is-modified"><span x-text="when(item)"></span><small x-show="item.modified_by && view !== 'recent'" x-text="': ' + item.modified_by"></small></td>
                                    <td class="df-tool-wrap" @click.stop>
                                        <button type="button" class="df-more" @click="menu = menu === item.key ? null : item.key" x-show="item.kind !== 'category'" :aria-label="'Menu ' + item.title"><i class="fa-solid fa-caret-down"></i></button>
                                        <div class="df-menu is-right" x-show="menu === item.key" x-cloak>
                                            <template x-if="view !== 'trash'">
                                                <div>
                                                    <button type="button" @click="open(item)"><i class="fa-regular fa-folder-open"></i> Buka</button>
                                                    <a x-show="item.url" :href="item.url" target="_blank" @click="markOpened(item); menu = null"><i class="fa-solid fa-up-right-from-square"></i> Buka di tab baru</a>
                                                    <a x-show="item.download" :href="item.download" :target="item.id ? null : '_blank'" @click="menu = null"><i class="fa-solid fa-download"></i> <span x-text="item.id ? 'Unduh' : 'Unduh / cetak'"></span></a>
                                                    <a x-show="item.details" :href="item.details"><i class="fa-solid fa-circle-info"></i> Detail &amp; versi</a>
                                                    <button type="button" x-show="item.can" @click="askRename(item)"><i class="fa-solid fa-i-cursor"></i> Ganti nama</button>
                                                    <button type="button" x-show="item.can && item.id" @click="askMove([item.id])"><i class="fa-solid fa-file-export"></i> Pindahkan</button>
                                                    <button type="button" class="is-danger" x-show="item.can && item.id" @click="trash([item.id])"><i class="fa-regular fa-trash-can"></i> Buang ke Trash</button>
                                                    <button type="button" class="is-danger" x-show="item.can && item.kind === 'folder'" @click="removeFolder(item)"><i class="fa-regular fa-trash-can"></i> Hapus folder</button>
                                                </div>
                                            </template>
                                            <template x-if="view === 'trash'">
                                                <div>
                                                    <button type="button" @click="restore([item.id])"><i class="fa-solid fa-rotate-left"></i> Kembalikan</button>
                                                    <button type="button" class="is-danger" x-show="isAdmin" @click="purge([item.id])"><i class="fa-solid fa-trash"></i> Hapus permanen</button>
                                                </div>
                                            </template>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <div class="df-empty" x-show="!filtered.length" x-cloak>
                        <i class="fa-regular fa-folder-open"></i>
                        <p x-text="emptyText"></p>
                    </div>
                </div>
                <x-table-pager items="filtered" label="item" />
            </section>
        </div>

        <!-- Lapisan seret & lepas -->
        <div class="df-drop" x-show="dragging" x-cloak><i class="fa-solid fa-cloud-arrow-up"></i><p x-text="dropText"></p></div>

        <!-- Dialog: nama / folder tujuan -->
        <div class="df-dialog" x-show="dialog" x-cloak @click.self="dialog = null" @keydown.escape.stop="dialog = null">
            <form class="df-dialog-card" :method="dialog?.native ? 'POST' : null" :action="dialog?.native || null" @submit="submitDialog($event)">
                <template x-if="dialog?.native"><div>@csrf<input type="hidden" name="type" :value="dialog.type"><input type="hidden" name="folder_id" :value="dialog.folder || ''"></div></template>
                <h2 x-text="dialog?.title"></h2>
                <template x-if="dialog && dialog.kind !== 'move'">
                    <div><label for="df-name" x-text="dialog.label"></label><input id="df-name" type="text" name="title" x-model="dialog.value" maxlength="200" required></div>
                </template>
                <template x-if="dialog?.kind === 'move'">
                    <div class="df-targets">
                        <label><input type="radio" value="" x-model="dialog.target"> <i class="fa-solid fa-folder-open"></i> Files (tanpa folder)</label>
                        <template x-for="node in folderTree" :key="'m' + node.id">
                            <label :style="`padding-left:${0.5 + node.depth}rem`"><input type="radio" :value="String(node.id)" x-model="dialog.target"> <i class="fa-regular fa-folder"></i> <span x-text="node.name"></span></label>
                        </template>
                    </div>
                </template>
                <p class="df-dialog-error" x-show="dialog?.error" x-text="dialog?.error"></p>
                <div class="df-dialog-actions">
                    <button type="button" class="dw-btn" @click="dialog = null">Batal</button>
                    <button type="submit" class="dw-btn is-primary" :disabled="busy" x-text="dialog?.ok"></button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
