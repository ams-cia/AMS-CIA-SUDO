// Ruang kerja review SPT, Audit Program, KKP, DTS, dan Laporan Audit (resources/views/components/review/workspace.blade.php).
// Hanya tampilan: pilih item, tab, zoom, halaman, thumbnail, pencarian, dan penunjuk letak isian pada dokumen.
// Isi dokumen tidak pernah diubah di sini — penanda digambar di lapisan terpisah (.rvw-overlay) dan hasil pencarian
// memakai CSS Custom Highlight — sehingga komentar, "Edit di Review", dan pembagian halaman A4 tidak terganggu.
const STORE = 'ams-review';
const PAGES = ':scope > .lhp-page, :scope > .kkp-page, :scope > .dtsr-page, :scope > .ap-page, :scope > .fmt-page';
const SHEETS = ':scope > .lhp-sheet, :scope > .kkp-paper, :scope > .dtsr, :scope > .ap-paper, :scope > .fmt-sheet, :scope > .spt-paper, :scope .fmt-sheet, :scope > .spt-legacy';
const MIN_ZOOM = 0.25;
const MAX_ZOOM = 3;

const readStore = (storage, key) => { try { return JSON.parse(storage.getItem(key)) || {}; } catch (e) { return {}; } };
const writeStore = (storage, key, value) => { try { storage.setItem(key, JSON.stringify(value)); } catch (e) { /* mode privat */ } };
const clean = (text) => text.replace(/ /g, ' ').toLowerCase();

function initWorkspace(root) {
    const $ = (selector) => root.querySelector(selector);
    const $$ = (selector) => [...root.querySelectorAll(selector)];
    const canvas = $('[data-rvw-canvas]');
    const stage = $('[data-rvw-stage]');
    const holder = $('[data-rvw-doc]');
    const overlay = $('[data-rvw-overlay]');
    const thumbs = $('[data-rvw-thumbs]');
    const doc = holder.querySelector('[data-kkp-document], [data-dts-document], [data-lhp-document], [data-ap-document], [data-spt-document]');
    if (!doc) return;

    const smooth = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    const itemStore = STORE + ':' + window.location.pathname;
    let scale = 1;
    let fit = 'width';
    let page = 0;
    let focus = null;
    let ready = false;

    /* ---------------- Panel & tab ---------------- */
    const saved = readStore(localStorage, STORE);
    const wide = root.clientWidth;
    // Bawaan menyesuaikan lebar layar; pilihan pengguna diingat per browser
    const panels = { left: wide >= 980, right: true, thumbs: wide >= 1240, fields: true, ...saved };
    const applyPanels = () => Object.entries(panels).forEach(([name, shown]) => {
        root.classList.toggle('no-' + name, !shown);
        $$('[data-rvw-toggle="' + name + '"]').forEach((button) => {
            button.classList.toggle('is-active', shown && name === 'thumbs');
            button.setAttribute('aria-expanded', String(shown));
        });
    });
    const setPanel = (name, shown) => {
        panels[name] = shown;
        writeStore(localStorage, STORE, { ...readStore(localStorage, STORE), [name]: shown });
        applyPanels();
        if (name === 'thumbs' && shown) buildThumbs();
    };
    const setView = (view) => {
        root.dataset.view = view;
        $$('[data-rvw-view-btn]').forEach((button) => button.classList.toggle('is-active', button.dataset.rvwViewBtn === view));
    };
    const openRight = () => {
        if (!panels.right) setPanel('right', true);
        if (window.matchMedia('(max-width: 1023px)').matches) setView('right');
    };
    const setTab = (key) => {
        $$('[data-rvw-tab]').forEach((tab) => {
            tab.classList.toggle('is-active', tab.dataset.rvwTab === key);
            tab.setAttribute('aria-selected', String(tab.dataset.rvwTab === key));
        });
        $$('[data-rvw-pane]').forEach((pane) => {
            pane.hidden = pane.dataset.rvwPane !== key;
            // Berkas pada tab dimuat saat tab pertama kali dibuka
            if (!pane.hidden) pane.querySelectorAll('[data-src]').forEach((el) => { el.src = el.dataset.src; el.removeAttribute('data-src'); });
        });
        $('[data-rvw-fields]').hidden = key !== 'doc';
    };
    const showDoc = () => {
        if ($('[data-rvw-pane="doc"]').hidden) setTab('doc');
        if (root.dataset.view !== 'doc') setView('doc');
    };

    /* ---------------- Item yang ditinjau ---------------- */
    const chips = $$('[data-rvw-chip]');
    const activeIndex = () => Math.max(0, chips.findIndex((chip) => chip.classList.contains('is-active')));
    const updatePager = () => {
        const index = activeIndex();
        $('[data-rvw-pager]').textContent = chips.length ? (index + 1) + ' / ' + chips.length : '0 / 0';
        $('[data-rvw-step="-1"]').disabled = index <= 0;
        $('[data-rvw-step="1"]').disabled = index >= chips.length - 1;
        const list = chips[index]?.parentElement;
        if (list) list.scrollLeft = chips[index].offsetLeft - list.offsetLeft - list.clientWidth / 2;
    };
    const select = (key, jumpTo = true) => {
        const chip = chips.find((item) => item.dataset.rvwChip === key);
        if (!chip) return;
        chips.forEach((item) => {
            item.classList.toggle('is-active', item === chip);
            item.setAttribute('aria-selected', String(item === chip));
        });
        $$('[data-rvw-item]').forEach((el) => { el.hidden = el.dataset.rvwItem !== key; });
        writeStore(sessionStorage, itemStore, { item: key });
        updatePager();
        $('[data-rvw-left-scroll]').scrollTop = 0;
        if (jumpTo && chip.dataset.target) {
            followHold = Date.now() + 1500; // selama dokumen bergulir ke item yang dipilih, item tidak diganti oleh followItem
            jump(chip.dataset.target, { top: true, box: false });
        }
    };
    /*
     * data-rvw-follow-page (mis. KKP): item aktif mengikuti bagian dokumen yang sedang dibaca (scroll / klik thumbnail).
     * Item = penanda terakhir (urutan dokumen) yang sudah melewati garis baca; sebelum penanda pertama = item pertama.
     */
    const followPage = root.hasAttribute('data-rvw-follow-page');
    let followHold = 0;
    const followItem = (line) => {
        if (!followPage || Date.now() < followHold) return;
        let key = null;
        chips.forEach((chip) => {
            const el = !chip.dataset.url && chip.dataset.target ? doc.querySelector(chip.dataset.target) : null;
            if (!el) return;
            if (key === null || el.getBoundingClientRect().top <= line) key = chip.dataset.rvwChip;
        });
        const current = chips[activeIndex()];
        if (key !== null && (!current || current.dataset.rvwChip !== key)) select(key, false);
    };
    const openItem = (chip) => {
        if (!chip) return;
        if (chip.dataset.url) window.location.href = chip.href; else select(chip.dataset.rvwChip);
    };

    /* ---------------- Skala & halaman ---------------- */
    const pageEls = () => {
        const list = [...doc.querySelectorAll(PAGES)];
        return list.length ? list : [...doc.querySelectorAll(SHEETS)];
    };
    const relTop = (el) => el.getBoundingClientRect().top - canvas.getBoundingClientRect().top + canvas.scrollTop;
    const syncStage = () => {
        stage.style.width = holder.offsetWidth * scale + 'px';
        stage.style.height = holder.offsetHeight * scale + 'px';
        $('[data-rvw-zoomno]').textContent = Math.round(scale * 100) + '%';
    };
    const centerX = () => { canvas.scrollLeft = Math.max(0, (canvas.scrollWidth - canvas.clientWidth) / 2); };
    const setScale = (value) => {
        const before = scale;
        const next = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, value));
        const pad = parseFloat(getComputedStyle(canvas).paddingTop) || 0;
        const anchor = (canvas.scrollTop + canvas.clientHeight / 2 - pad) / before; // titik tengah layar dipertahankan
        scale = next;
        holder.style.transform = 'scale(' + scale + ')';
        syncStage();
        canvas.scrollTop = anchor * scale + pad - canvas.clientHeight / 2;
        centerX();
        drawFocus();
        updatePage();
    };
    const applyFit = () => {
        if (!fit || !canvas.clientWidth) return;
        const el = pageEls()[page] || pageEls()[0];
        if (!el) return;
        const style = getComputedStyle(canvas);
        const width = canvas.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const height = canvas.clientHeight - parseFloat(style.paddingTop) - 16;
        const byWidth = width / el.offsetWidth;
        const value = fit === 'page' ? Math.min(byWidth, height / el.offsetHeight) : Math.min(byWidth, 1.35);
        const keep = el;
        setScale(value);
        if (fit === 'page') canvas.scrollTop = relTop(keep) - parseFloat(style.paddingTop);
    };
    const updatePage = () => {
        const list = pageEls();
        const line = canvas.getBoundingClientRect().top + canvas.clientHeight * 0.4;
        let index = 0;
        list.forEach((el, i) => { if (el.getBoundingClientRect().top <= line) index = i; });
        page = index;
        if (ready) followItem(line);
        $('[data-rvw-pageno]').textContent = list.length ? (index + 1) + ' / ' + list.length : '–';
        $('[data-rvw-page="-1"]').disabled = index <= 0;
        $('[data-rvw-page="1"]').disabled = index >= list.length - 1;
        [...thumbs.children].forEach((thumb, i) => {
            const on = i === index;
            if (on && !thumb.classList.contains('is-active')) {
                const top = thumb.offsetTop - thumbs.offsetTop;
                if (top < thumbs.scrollTop || top + thumb.offsetHeight > thumbs.scrollTop + thumbs.clientHeight) thumbs.scrollTop = top - 12;
            }
            thumb.classList.toggle('is-active', on);
        });
    };
    const glide = (top, behavior = smooth) => {
        canvas.scrollTo({ top: Math.max(0, top), behavior });
        [60, 400, 900].forEach((delay) => setTimeout(updatePage, delay)); // tidak bergantung pada event scroll saja
    };
    const goPage = (index) => {
        const list = pageEls();
        const el = list[Math.max(0, Math.min(list.length - 1, index))];
        if (el) glide(relTop(el) - 48);
    };

    /* ---------------- Thumbnail ---------------- */
    let thumbWatch = null;
    const fillThumb = (button, source) => {
        const frame = button.querySelector('.rvw-thumb-page');
        if (frame.dataset.filled) return;
        frame.dataset.filled = '1';
        const copy = source.cloneNode(true);
        // Salinan gambar kanvas (lampiran PDF) & atribut dibersihkan: thumbnail hanya gambar, bukan bagian dokumen
        const from = source.querySelectorAll('canvas');
        copy.querySelectorAll('canvas').forEach((target, i) => {
            const ratio = Math.min(1, 240 / (from[i].width || 1));
            target.style.aspectRatio = from[i].width + ' / ' + from[i].height;
            target.width = Math.max(1, Math.round(from[i].width * ratio));
            target.height = Math.max(1, Math.round(from[i].height * ratio));
            target.getContext('2d').drawImage(from[i], 0, 0, target.width, target.height);
        });
        copy.querySelectorAll('form, button, input, iframe').forEach((el) => el.remove());
        [copy, ...copy.querySelectorAll('*')].forEach((el) => [...el.attributes].forEach((attr) => {
            if (attr.name === 'id' || attr.name === 'contenteditable' || attr.name.startsWith('data-') || attr.name.startsWith('x-')) el.removeAttribute(attr.name);
        }));
        const wrap = document.createElement('span');
        wrap.className = 'rvw-thumb-doc theme-light ' + doc.className.replace('inline-edit-active', '');
        wrap.style.width = source.offsetWidth + 'px';
        wrap.style.transform = 'scale(' + frame.clientWidth / source.offsetWidth + ')';
        wrap.inert = true;
        wrap.appendChild(copy);
        frame.appendChild(wrap);
    };
    const buildThumbs = () => {
        thumbWatch?.disconnect();
        if (!ready || !panels.thumbs) return;
        const list = pageEls();
        thumbs.replaceChildren(...list.map((el, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'rvw-thumb';
            button.title = 'Halaman ' + (index + 1);
            button.innerHTML = '<span class="rvw-thumb-page"></span><span class="rvw-thumb-no">' + (index + 1) + '</span>';
            button.firstElementChild.style.aspectRatio = el.offsetWidth + ' / ' + el.offsetHeight;
            button.addEventListener('click', () => goPage(index));

            return button;
        }));
        const fill = (button) => fillThumb(button, list[[...thumbs.children].indexOf(button)]);
        if (window.IntersectionObserver) {
            thumbWatch = new IntersectionObserver((entries) => entries.forEach((entry) => { if (entry.isIntersecting) fill(entry.target); }), { root: thumbs, rootMargin: '300px' });
            [...thumbs.children].forEach((button) => thumbWatch.observe(button));
        } else {
            [...thumbs.children].forEach(fill);
        }
        updatePage();
    };

    /* ---------------- Cari teks ---------------- */
    // Rentang teks (Range) yang cocok di dalam elemen-elemen; spasi & huruf besar/kecil diabaikan
    const findRanges = (els, query, limit = 500) => {
        const needle = clean(query).replace(/\s+/g, ' ').trim();
        if (!needle) return [];
        let text = '';
        const map = [];
        els.forEach((el) => {
            const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const node = walker.currentNode;
                const value = clean(node.nodeValue);
                for (let i = 0; i < value.length; i++) {
                    const space = /\s/.test(value[i]);
                    if (space && (text === '' || text.endsWith(' '))) continue;
                    text += space ? ' ' : value[i];
                    map.push([node, i]);
                }
            }
        });
        const ranges = [];
        for (let at = text.indexOf(needle); at >= 0 && ranges.length < limit; at = text.indexOf(needle, at + needle.length)) {
            const range = document.createRange();
            const [startNode, start] = map[at];
            const [endNode, end] = map[at + needle.length - 1];
            range.setStart(startNode, start);
            range.setEnd(endNode, end + 1);
            ranges.push(range);
        }

        return ranges;
    };
    const search = { ranges: [], index: 0 };
    const searchBox = $('[data-rvw-search]');
    const searchInput = $('[data-rvw-search-input]');
    const paintSearch = (scroll = true) => {
        const current = search.ranges[search.index];
        $('[data-rvw-search-count]').textContent = searchInput.value.trim() ? (search.ranges.length ? (search.index + 1) + ' / ' + search.ranges.length : 'Nihil') : '';
        if (window.CSS?.highlights && window.Highlight) {
            CSS.highlights.set('rvw-find', new Highlight(...search.ranges));
            CSS.highlights.set('rvw-find-active', new Highlight(...(current ? [current] : [])));
        }
        if (current && scroll) {
            const rect = current.getBoundingClientRect();
            glide(rect.top - canvas.getBoundingClientRect().top + canvas.scrollTop - canvas.clientHeight / 3);
        }
    };
    const runSearch = (scroll = true) => {
        search.ranges = searchBox.hidden ? [] : findRanges([doc], searchInput.value);
        search.index = Math.min(search.index, Math.max(0, search.ranges.length - 1));
        paintSearch(scroll);
    };
    const toggleSearch = (open) => {
        searchBox.hidden = !open;
        $('[data-rvw-search-toggle]').classList.toggle('is-active', open);
        search.index = 0;
        if (open) { showDoc(); searchInput.focus(); searchInput.select(); }
        runSearch();
    };
    const stepSearch = (step) => {
        if (!search.ranges.length) return;
        search.index = (search.index + step + search.ranges.length) % search.ranges.length;
        paintSearch();
    };

    /* ---------------- Tunjukkan isian pada dokumen ---------------- */
    const targets = (selector) => { try { return selector ? [...doc.querySelectorAll(selector)] : []; } catch (e) { return []; } };
    // Kotak penanda: elemen isian, atau potongan teks yang dikutip di dalamnya
    const focusRects = () => {
        const els = targets(focus.target);
        if (focus.text) {
            const inside = findRanges(els, focus.text, 1);
            const range = (inside.length ? inside : findRanges([doc], focus.text, 1))[0];
            if (range) return [...range.getClientRects()].filter((rect) => rect.width > 1);
        }
        return els.map((el) => el.getBoundingClientRect()).filter((rect) => rect.width && rect.height);
    };
    const drawFocus = () => {
        overlay.replaceChildren();
        if (!focus || !focus.box) return;
        const base = stage.getBoundingClientRect();
        const pad = focus.text ? 1 : 3;
        focusRects().forEach((rect, index) => {
            const box = document.createElement('div');
            box.className = 'rvw-hit' + (focus.text ? ' is-text' : '');
            box.style.cssText = `left:${rect.left - base.left - pad}px;top:${rect.top - base.top - pad}px;width:${rect.width + pad * 2}px;height:${rect.height + pad * 2}px`;
            if (index === 0) {
                const mark = document.createElement('span');
                mark.className = 'rvw-mark is-info';
                const letter = document.createElement('b');
                letter.textContent = chips[activeIndex()]?.querySelector('.rvw-mark b')?.textContent || '•';
                mark.appendChild(letter);
                box.appendChild(mark);
            }
            overlay.appendChild(box);
        });
    };
    function jump(target, { text = '', top = false, box = true, behavior = smooth } = {}) {
        if (!target && !text) return false;
        showDoc();
        focus = { target, text, box };
        const rect = focusRects()[0];
        if (!rect) { focus = null; drawFocus(); return false; }
        drawFocus();
        const offset = top ? 56 : Math.max(64, canvas.clientHeight / 3 - Math.min(rect.height, 160) / 2);
        glide(rect.top - canvas.getBoundingClientRect().top + canvas.scrollTop - offset, behavior);

        return true;
    }

    /* ---------------- Alat: geser & layar penuh ---------------- */
    let drag = null;
    const setTool = (tool) => {
        canvas.classList.toggle('is-pan', tool === 'pan');
        $$('[data-rvw-tool]').forEach((button) => button.classList.toggle('is-active', button.dataset.rvwTool === tool));
    };
    canvas.addEventListener('pointerdown', (event) => {
        if (!canvas.classList.contains('is-pan') || event.button !== 0) return;
        drag = { x: event.clientX, y: event.clientY, left: canvas.scrollLeft, top: canvas.scrollTop };
        canvas.setPointerCapture(event.pointerId);
        canvas.classList.add('is-panning');
        event.preventDefault();
    });
    canvas.addEventListener('pointermove', (event) => {
        if (!drag) return;
        canvas.scrollLeft = drag.left - (event.clientX - drag.x);
        canvas.scrollTop = drag.top - (event.clientY - drag.y);
    });
    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drag = null; canvas.classList.remove('is-panning'); }));
    const setFull = (full) => {
        root.classList.toggle('is-full', full);
        $('[data-rvw-full]').classList.toggle('is-active', full);
    };

    /* ---------------- Kejadian ---------------- */
    root.addEventListener('click', (event) => {
        const hit = (selector) => event.target.closest(selector);
        let el;
        if ((el = hit('[data-rvw-chip]'))) { if (!el.dataset.url) { event.preventDefault(); openItem(el); } return; }
        if ((el = hit('[data-rvw-step]'))) { openItem(chips[activeIndex() + Number(el.dataset.rvwStep)]); return; }
        if ((el = hit('[data-rvw-toggle]'))) { setPanel(el.dataset.rvwToggle, !panels[el.dataset.rvwToggle]); return; }
        if ((el = hit('[data-rvw-view-btn]'))) { setView(el.dataset.rvwViewBtn); return; }
        if ((el = hit('[data-rvw-tab]'))) { setTab(el.dataset.rvwTab); return; }
        if ((el = hit('[data-rvw-open-tab]'))) { setTab(el.dataset.rvwOpenTab); return; }
        if ((el = hit('[data-rvw-tool]'))) { setTool(el.dataset.rvwTool); return; }
        if ((el = hit('[data-rvw-fit]'))) { fit = el.dataset.rvwFit; applyFit(); return; }
        if ((el = hit('[data-rvw-zoom]'))) { fit = null; setScale(scale * (Number(el.dataset.rvwZoom) > 0 ? 1.15 : 1 / 1.15)); return; }
        if ((el = hit('[data-rvw-page]'))) { goPage(page + Number(el.dataset.rvwPage)); return; }
        if (hit('[data-rvw-full]')) { setFull(!root.classList.contains('is-full')); return; }
        if (hit('[data-rvw-search-toggle]')) { toggleSearch(searchBox.hidden); return; }
        if ((el = hit('[data-rvw-search-step]'))) { stepSearch(Number(el.dataset.rvwSearchStep)); return; }
        if (hit('[data-rvw-open-right]')) { openRight(); return; }
        if ((el = hit('[data-rvw-cite]'))) { jump(el.closest('[data-target]')?.dataset.target || '', { text: el.textContent }); return; }
        if ((el = hit('[data-rvw-more]'))) {
            const folded = el.closest('.rvw-block').classList.toggle('is-folded');
            el.textContent = folded ? 'Selengkapnya' : 'Ringkas';
            return;
        }
        if ((el = hit('[data-rvw-jump]'))) { jump(el.closest('[data-target]')?.dataset.target || ''); return; }
        if (hit('[data-rvw-doc]')) {
            if (event.target.closest('mark.spt-mark')) openRight();
            // Klik isi sebuah item di dokumen: item itu yang terbuka di panel
            const chip = chips.find((item) => !item.dataset.url && item.dataset.target && event.target.closest(item.dataset.target));
            if (chip && !chip.classList.contains('is-active')) select(chip.dataset.rvwChip, false);
        }
    });
    searchInput.addEventListener('input', () => { search.index = 0; runSearch(); });
    root.addEventListener('keydown', (event) => {
        if (event.target === searchInput && event.key === 'Enter') { event.preventDefault(); stepSearch(event.shiftKey ? -1 : 1); }
        if (event.key === 'Escape' && !searchBox.hidden && root.contains(event.target)) { event.stopPropagation(); toggleSearch(false); }
    });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && root.classList.contains('is-full') && !event.defaultPrevented) setFull(false); });
    canvas.addEventListener('scroll', updatePage, { passive: true });
    canvas.addEventListener('wheel', (event) => {
        if (!event.ctrlKey) return;
        event.preventDefault();
        fit = null;
        setScale(scale * (event.deltaY < 0 ? 1.1 : 1 / 1.1));
    }, { passive: false });
    // Menulis komentar baru: panel kanan dibuka
    root.closest('.rvw-host')?.addEventListener('rvw-open-right', openRight);

    let lastWidth = 0;
    if (window.ResizeObserver) {
        // Ditunda satu frame: perubahan skala di dalam ResizeObserver memicu peringatan "ResizeObserver loop"
        new ResizeObserver(() => requestAnimationFrame(() => {
            if (!ready || !canvas.clientWidth) return;
            if (Math.abs(canvas.clientWidth - lastWidth) > 2) { lastWidth = canvas.clientWidth; applyFit(); } else if (fit === 'page') applyFit();
            updatePage();
        })).observe(canvas);
        new ResizeObserver(() => requestAnimationFrame(() => { if (ready) { syncStage(); drawFocus(); } })).observe(holder);
    }

    /* ---------------- Mulai ---------------- */
    const refresh = () => {
        const first = !ready;
        ready = true;
        root.classList.add('is-ready');
        syncStage();
        if (first) {
            lastWidth = canvas.clientWidth;
            applyFit();
            canvas.scrollTop = 0;
            // Dibuka dari tautan komentar (#comment-…): posisi mengikuti komentar
            const chip = chips[activeIndex()];
            if (!/^#comment-/.test(window.location.hash) && chip?.dataset.target && activeIndex() > 0) jump(chip.dataset.target, { top: true, box: false, behavior: 'auto' });
        }
        buildThumbs();
        drawFocus();
        if (!searchBox.hidden) runSearch(false);
        updatePage();
    };
    applyPanels();
    const remembered = readStore(sessionStorage, itemStore).item;
    if (remembered && chips.some((chip) => chip.dataset.rvwChip === remembered && !chip.dataset.url)) select(remembered, false);
    updatePager();
    doc.addEventListener('doc-paginated', refresh);
    // Pembagian halaman bisa selesai lebih dulu (gambar & huruf sudah ada di cache browser)
    if (/(^|\s)\w+-paginated(\s|$)/.test(doc.className)) refresh();
    // Dokumen tanpa pembagian halaman (SPT: satu lembar A4 tetap) langsung ditampilkan
    if (doc.hasAttribute('data-rvw-static')) requestAnimationFrame(() => refresh());
    // Pembagian halaman gagal / terlalu lama: dokumen tetap ditampilkan
    setTimeout(() => { if (!ready) refresh(); }, 15000);
}

document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-rvw]').forEach(initWorkspace));
