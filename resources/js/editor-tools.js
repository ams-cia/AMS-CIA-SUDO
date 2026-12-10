// Alat tambahan editor TinyMCE (form KKP & LHP), dipanggil dari setup(editor): window.amsEditorSetup(editor).
//  1. Penggaris (ruler) ala Word di bawah toolbar: indent baris pertama, hanging indent, indent kiri, indent kanan
//     untuk paragraf yang dipilih (disimpan sebagai style cm: text-indent / margin-left / margin-right).
//  2. Penomoran lanjut ala Word: daftar bernomor yang dipisah paragraf melanjutkan nomor (kelas ams-continue,
//     atribut start dihitung ulang otomatis), plus menu Lanjutkan / Mulai ulang dari 1 / Atur nomor awal.
//  3. Tempel chart / gambar dari Excel, Word, PowerPoint (editor yang menerima gambar: DTS, LHP).
// Ditulis tanpa import agar juga dapat dimuat sebagai <script> biasa (uji di browser).

(function () {
    const CM = 96 / 2.54; // px per cm (CSS)
    const SNAP = 0.25; // cm
    const CONTINUE = 'ams-continue';
    const BLOCKS = 'p,h1,h2,h3,h4,h5,h6,li,blockquote,div';
    const STORE_KEY = 'ams-editor-ruler';

    const rulerEnabled = () => {
        try { return localStorage.getItem(STORE_KEY) !== 'off'; } catch (e) { return true; }
    };
    const rememberRuler = (on) => {
        try { localStorage.setItem(STORE_KEY, on ? 'on' : 'off'); } catch (e) { /* abaikan */ }
    };
    const cmLabel = (px) => (Math.round((px / CM) * 100) / 100).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' cm';
    const toCm = (px) => {
        const cm = Math.round((px / CM) * 100) / 100;
        return Math.abs(cm) < 0.01 ? '' : cm + 'cm';
    };

    /* ======================================================= Penomoran lanjut */

    // Daftar bernomor sebelumnya pada level yang sama (melewati paragraf / elemen lain di antaranya)
    function previousList(ol) {
        let node = ol.previousElementSibling;
        while (node) {
            if (node.nodeName === 'OL') return node;
            node = node.previousElementSibling;
        }
        return null;
    }

    const itemCount = (ol) => Array.from(ol.children).filter((child) => child.nodeName === 'LI').length;
    const startOf = (ol) => parseInt(ol.getAttribute('start') || '1', 10) || 1;

    // Hitung ulang atribut start seluruh daftar "lanjutan" (urut dokumen, sehingga rantai lanjutan ikut benar)
    function renumber(editor) {
        const body = editor.getBody();
        if (!body) return false;
        let changed = false;
        body.querySelectorAll('ol.' + CONTINUE).forEach((ol) => {
            const prev = previousList(ol);
            const start = prev ? startOf(prev) + itemCount(prev) : 1;
            const current = ol.getAttribute('start');
            if (start > 1 && current !== String(start)) {
                ol.setAttribute('start', String(start));
                changed = true;
            } else if (start <= 1 && current !== null) {
                ol.removeAttribute('start');
                changed = true;
            }
        });
        return changed;
    }

    function setupNumbering(editor) {
        const listAt = (node) => editor.dom.getParent(node || editor.selection.getNode(), 'ol', editor.getBody());
        const commit = (fn) => {
            editor.undoManager.transact(() => {
                fn();
                renumber(editor);
            });
            editor.nodeChanged();
            editor.dispatch('change');
        };

        const actions = {
            continue: () => {
                const ol = listAt();
                if (ol) commit(() => ol.classList.add(CONTINUE));
            },
            restart: () => {
                const ol = listAt();
                if (ol) commit(() => {
                    ol.classList.remove(CONTINUE);
                    if (!ol.classList.length) ol.removeAttribute('class');
                    ol.removeAttribute('start');
                });
            },
            startAt: () => {
                const ol = listAt();
                if (!ol) return;
                editor.windowManager.open({
                    title: 'Atur Nomor Awal',
                    body: { type: 'panel', items: [{ type: 'input', name: 'start', label: 'Mulai dari nomor', inputMode: 'numeric' }] },
                    initialData: { start: String(startOf(ol)) },
                    buttons: [{ type: 'cancel', text: 'Batal' }, { type: 'submit', text: 'Terapkan', primary: true }],
                    onSubmit(api) {
                        const value = parseInt(api.getData().start, 10);
                        if (!(value >= 1)) {
                            editor.notificationManager.open({ text: 'Nomor awal harus angka 1 atau lebih.', type: 'warning', timeout: 2500 });
                            return;
                        }
                        commit(() => {
                            ol.classList.remove(CONTINUE);
                            if (!ol.classList.length) ol.removeAttribute('class');
                            if (value > 1) ol.setAttribute('start', String(value)); else ol.removeAttribute('start');
                        });
                        api.close();
                    },
                });
            },
        };

        const items = [
            ['amscontinue', 'Lanjutkan penomoran', 'continue'],
            ['amsrestart', 'Mulai ulang dari 1', 'restart'],
            ['amsstartat', 'Atur nomor awal…', 'startAt'],
        ];
        items.forEach(([name, text, action]) => editor.ui.registry.addMenuItem(name, { text, onAction: actions[action] }));

        editor.ui.registry.addMenuButton('amsnumbering', {
            text: 'Penomoran',
            tooltip: 'Penomoran daftar: lanjutkan, mulai ulang, atau atur nomor awal',
            fetch: (callback) => callback(items.map(([name, text, action]) => ({ type: 'menuitem', text, onAction: actions[action] }))),
            onSetup: (api) => {
                const update = () => api.setEnabled(!!listAt());
                update();
                editor.on('NodeChange', update);
                return () => editor.off('NodeChange', update);
            },
        });
        editor.ui.registry.addContextMenu('amsnumbering', {
            update: (element) => (listAt(element) ? 'amscontinue amsrestart amsstartat' : ''),
        });

        // Daftar bernomor baru di bawah daftar bernomor lain → otomatis melanjutkan nomor (perilaku Word)
        editor.on('ExecCommand', (e) => {
            if (!/OrderedList/i.test(e.command)) return;
            const ol = listAt();
            if (ol && !ol.classList.contains(CONTINUE) && !ol.hasAttribute('start') && previousList(ol)) {
                ol.classList.add(CONTINUE);
            }
            if (renumber(editor)) editor.dispatch('change');
        });
        // Menambah / menghapus butir di daftar atas → nomor daftar lanjutan ikut diperbarui
        editor.on('NodeChange SetContent Undo Redo', () => {
            if (renumber(editor)) editor.dispatch('change');
        });
    }

    /* ======================================================= Penggaris (ruler) */

    function setupRuler(editor) {
        let ruler = null;
        let guide = null;
        let tip = null;
        let geometry = null; // { origin, width, scale } — posisi dalam koordinat ruler
        let markers = {};
        let visible = rulerEnabled();
        let toggleApi = null;

        editor.ui.registry.addIcon('ams-ruler', '<svg width="24" height="24" viewBox="0 0 24 24"><path fill="currentColor" d="M2 8h20v8H2V8Zm2 2v4h16v-4h-1v2h-1.5v-2H16v3h-1.5v-3H13v2h-1.5v-2H10v3H8.5v-3H7v2H5.5v-2H4Z"/></svg>');
        editor.ui.registry.addToggleButton('amsruler', {
            icon: 'ams-ruler',
            tooltip: 'Tampilkan / sembunyikan penggaris (indent paragraf)',
            onAction: () => {
                visible = !visible;
                rememberRuler(visible);
                applyVisibility();
            },
            onSetup: (api) => {
                toggleApi = api;
                api.setActive(visible);
                return () => { toggleApi = null; };
            },
        });

        function applyVisibility() {
            if (ruler) ruler.style.display = visible ? '' : 'none';
            toggleApi?.setActive(visible);
            if (visible) refresh();
        }

        // Blok yang diatur: blok terpilih, atau blok tempat kursor berada
        function selectedBlocks() {
            const blocks = editor.selection.getSelectedBlocks().filter((node) => node.matches?.(BLOCKS) && node !== editor.getBody());
            if (blocks.length) return blocks;
            const block = editor.dom.getParent(editor.selection.getNode(), BLOCKS, editor.getBody());
            return block ? [block] : [];
        }

        // Ukuran area teks dalam iframe + posisinya terhadap ruler
        function measure() {
            const iframe = editor.iframeElement;
            const body = editor.getBody();
            if (!iframe || !body || !ruler) return null;
            const win = editor.getWin();
            const style = win.getComputedStyle(body);
            const bodyRect = body.getBoundingClientRect();
            const iframeRect = iframe.getBoundingClientRect();
            const rulerRect = ruler.getBoundingClientRect();
            const padLeft = parseFloat(style.paddingLeft) || 0;
            const padRight = parseFloat(style.paddingRight) || 0;
            const contentLeft = bodyRect.left + padLeft; // koordinat iframe
            const contentRight = bodyRect.right - padRight;

            return {
                origin: iframeRect.left - rulerRect.left + contentLeft,
                width: Math.max(0, contentRight - contentLeft),
                contentLeft,
                contentRight,
                rulerLeft: rulerRect.left,
                iframeLeft: iframeRect.left,
            };
        }

        // Posisi indent satu blok (px dari tepi kiri area teks)
        function blockIndents(block, geo) {
            const win = editor.getWin();
            const style = win.getComputedStyle(block);
            const rect = block.getBoundingClientRect();
            const textIndent = parseFloat(style.textIndent) || 0;
            const left = rect.left - geo.contentLeft;

            return {
                left,
                first: left + textIndent,
                right: geo.contentRight - rect.right,
                marginLeft: parseFloat(style.marginLeft) || 0,
                marginRight: parseFloat(style.marginRight) || 0,
                textIndent,
            };
        }

        function build() {
            const container = editor.getContainer();
            const header = container?.querySelector('.tox-editor-header');
            if (!header || ruler) return;

            ruler = document.createElement('div');
            ruler.className = 'ams-ruler';
            ruler.setAttribute('aria-label', 'Penggaris indent paragraf');
            ruler.innerHTML = '<div class="ams-ruler-track"></div><div class="ams-ruler-ticks"></div>'
                + '<span class="ams-ruler-marker ams-ruler-first" data-marker="first" title="Indent baris pertama"></span>'
                + '<span class="ams-ruler-marker ams-ruler-hanging" data-marker="hanging" title="Hanging indent"></span>'
                + '<span class="ams-ruler-marker ams-ruler-left" data-marker="left" title="Indent kiri"></span>'
                + '<span class="ams-ruler-marker ams-ruler-right" data-marker="right" title="Indent kanan"></span>';
            header.insertAdjacentElement('afterend', ruler);

            guide = document.createElement('div');
            guide.className = 'ams-ruler-guide';
            tip = document.createElement('div');
            tip.className = 'ams-ruler-tip';
            container.appendChild(guide);
            container.appendChild(tip);

            ruler.querySelectorAll('[data-marker]').forEach((el) => {
                markers[el.dataset.marker] = el;
                el.addEventListener('pointerdown', (event) => startDrag(event, el.dataset.marker));
            });
            applyVisibility();
        }

        function drawTicks(geo) {
            const ticks = ruler.querySelector('.ams-ruler-ticks');
            const track = ruler.querySelector('.ams-ruler-track');
            track.style.left = geo.origin + 'px';
            track.style.width = geo.width + 'px';

            const total = ruler.clientWidth;
            const html = [];
            const first = Math.ceil(-geo.origin / (CM * SNAP));
            const last = Math.floor((total - geo.origin) / (CM * SNAP));
            for (let i = first; i <= last; i++) {
                const x = geo.origin + i * CM * SNAP;
                if (i % 4 === 0) {
                    if (i !== 0) html.push('<span class="ams-ruler-num" style="left:' + x + 'px">' + Math.abs(i / 4) + '</span>');
                } else {
                    html.push('<span class="ams-ruler-tick' + (i % 2 === 0 ? ' is-half' : '') + '" style="left:' + x + 'px"></span>');
                }
            }
            ticks.innerHTML = html.join('');
        }

        function placeMarkers(indents) {
            const geo = geometry;
            const at = (px) => (geo.origin + px) + 'px';
            const disabled = !indents;
            const values = indents || { left: 0, first: 0, right: 0 };
            markers.first.style.left = at(values.first);
            markers.hanging.style.left = at(values.left);
            markers.left.style.left = at(values.left);
            markers.right.style.left = at(geo.width - values.right);
            Object.values(markers).forEach((el) => el.classList.toggle('is-disabled', disabled));
        }

        function refresh() {
            if (!ruler || !visible) return;
            geometry = measure();
            if (!geometry) return;
            drawTicks(geometry);
            const block = selectedBlocks()[0];
            placeMarkers(block ? blockIndents(block, geometry) : null);
        }

        // Geser penanda: posisi baru (px dari tepi kiri area teks) diterapkan ke setiap blok terpilih
        function startDrag(event, marker) {
            if (event.button !== 0) return;
            const blocks = selectedBlocks();
            if (!blocks.length) return;
            event.preventDefault();
            refresh();
            const geo = geometry;
            const el = markers[marker];
            try { el.setPointerCapture(event.pointerId); } catch (e) { /* pointer sintetis / tidak aktif */ }
            const startState = blocks.map((block) => ({ block, ...blockIndents(block, geo) }));
            const bookmark = editor.selection.getBookmark(2, true);
            let changed = false;

            // Snap 0,25 cm (tahan Alt untuk halus); indent kanan di-snap dari tepi kanan area teks seperti Word
            const position = (clientX, alt) => {
                const step = CM * SNAP;
                let x = clientX - geo.rulerLeft - geo.origin;
                if (marker === 'right') {
                    let fromRight = geo.width - x;
                    if (!alt) fromRight = Math.round(fromRight / step) * step;
                    return Math.max(CM * 0.5, Math.min(geo.width, geo.width - Math.max(0, fromRight)));
                }
                if (!alt) x = Math.round(x / step) * step;
                return Math.max(-geo.origin + 2, Math.min(geo.width - CM * 0.5, x));
            };

            const apply = (x) => {
                startState.forEach((s) => {
                    const styles = {};
                    if (marker === 'first') {
                        styles['text-indent'] = toCm(x - s.left);
                    } else if (marker === 'left') {
                        styles['margin-left'] = toCm(s.marginLeft + (x - s.left));
                    } else if (marker === 'hanging') {
                        styles['margin-left'] = toCm(s.marginLeft + (x - s.left));
                        styles['text-indent'] = toCm(s.first - x);
                    } else {
                        const rightPx = geo.width - x;
                        styles['margin-right'] = toCm(Math.max(0, s.marginRight + (rightPx - s.right)));
                    }
                    editor.dom.setStyles(s.block, styles);
                });
                changed = true;
            };

            const showGuide = (x) => {
                const containerRect = editor.getContainer().getBoundingClientRect();
                const left = geo.rulerLeft + geo.origin + x - containerRect.left;
                guide.style.left = left + 'px';
                guide.style.top = (ruler.getBoundingClientRect().bottom - containerRect.top) + 'px';
                guide.style.display = 'block';
                tip.textContent = cmLabel(marker === 'right' ? geo.width - x : x);
                tip.style.left = left + 'px';
                tip.style.top = (ruler.getBoundingClientRect().top - containerRect.top - 22) + 'px';
                tip.style.display = 'block';
            };

            const move = (e) => {
                const x = position(e.clientX, e.altKey);
                el.style.left = (geo.origin + x) + 'px';
                if (marker === 'left') markers.first.style.left = (geo.origin + x + (startState[0].first - startState[0].left)) + 'px';
                if (marker === 'left' || marker === 'hanging') (marker === 'left' ? markers.hanging : markers.left).style.left = (geo.origin + x) + 'px';
                showGuide(x);
            };

            const up = (e) => {
                document.removeEventListener('pointermove', move);
                document.removeEventListener('pointerup', up);
                guide.style.display = 'none';
                tip.style.display = 'none';
                const x = position(e.clientX, e.altKey);
                editor.undoManager.transact(() => apply(x));
                editor.selection.moveToBookmark(bookmark);
                if (changed) {
                    editor.nodeChanged();
                    editor.dispatch('change');
                }
                refresh();
            };

            document.addEventListener('pointermove', move);
            document.addEventListener('pointerup', up);
            showGuide(position(event.clientX, event.altKey));
        }

        editor.on('init', () => {
            build();
            refresh();
            const container = editor.getContainer();
            if (window.ResizeObserver && container) new ResizeObserver(() => refresh()).observe(container);
        });
        editor.on('NodeChange ResizeEditor FullscreenStateChanged SetContent', () => refresh());
        window.addEventListener('resize', () => refresh());
    }

    /* ======================================================= Tempel chart / gambar dari Office */

    const readDataUrl = (file) => new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => resolve(null);
        reader.readAsDataURL(file);
    });

    // Office menaruh chart / gambar di HTML clipboard sebagai file:///…/clip_image001.png (tidak dapat dibuka browser),
    // sedangkan gambarnya sendiri ikut sebagai berkas clipboard. Berkas itulah yang disisipkan, lalu diunggah ke server
    // oleh automatic_uploads. Tempelan tabel / teks biasa (mis. sel Excel yang juga membawa bitmap) tidak diubah.
    function setupImagePaste(editor) {
        editor.on('paste', (event) => {
            if (!editor.options.get('paste_data_images')) return;
            const data = event.clipboardData;
            const html = data?.getData('text/html');
            const files = [...(data?.files || [])].filter((file) => /^image\//.test(file.type));
            if (!files.length || !html) return; // gambar saja (tangkapan layar): ditangani TinyMCE
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const local = [...doc.querySelectorAll('img')].filter((img) => !/^(https?:|data:|blob:)/i.test(img.getAttribute('src') || ''));
            const vml = doc.getElementsByTagName('v:imagedata').length;
            if (!local.length && !vml) return;
            event.preventDefault();
            Promise.all(files.map(readDataUrl)).then((found) => {
                const urls = found.filter(Boolean);
                const picture = (url) => '<p><img src="' + url + '" alt="Gambar"></p>';
                let content;
                if (!doc.body.textContent.replace(/\s+/g, '')) {
                    content = urls.map(picture).join(''); // chart / gambar saja
                } else {
                    // Teks + gambar (mis. dari Word): gambar lokal diganti gambar clipboard sesuai urutan, sisanya dibuang
                    local.forEach((img, index) => (urls[index] ? img.setAttribute('src', urls[index]) : img.remove()));
                    window.amsCleanPaste?.(doc.body);
                    content = doc.body.innerHTML + (local.length ? '' : urls.map(picture).join(''));
                }
                editor.undoManager.transact(() => editor.insertContent(content));
                editor.uploadImages();
            });
        });
    }

    window.amsEditorSetup = function (editor) {
        setupNumbering(editor);
        setupRuler(editor);
        setupImagePaste(editor);
    };
})();
