// Paginasi tabel di sisi browser: setiap tabel menampilkan 10 baris per halaman.
// Pencarian/filter tetap berlaku ke seluruh data, lalu hasilnya dibagi per halaman.
// Tampilan navigasinya: resources/views/components/table-pager.blade.php

export const TABLE_PER_PAGE = 10;

// State halaman; dipakai sebagai properti `pager` pada komponen Alpine tabel
window.amsPager = function (perPage = TABLE_PER_PAGE) {
    return {
        page: 1,
        perPage,

        pageCount(total) {
            return Math.max(1, Math.ceil(total / this.perPage));
        },

        // Halaman aktif tidak pernah melewati halaman terakhir (mis. setelah data tersaring)
        current(total) {
            return Math.min(Math.max(1, this.page), this.pageCount(total));
        },

        slice(items) {
            const start = (this.current(items.length) - 1) * this.perPage;

            return items.slice(start, start + this.perPage);
        },

        from(total) {
            return total ? (this.current(total) - 1) * this.perPage + 1 : 0;
        },

        to(total) {
            return Math.min(total, this.current(total) * this.perPage);
        },

        go(page, total) {
            this.page = Math.min(Math.max(1, page), this.pageCount(total));
        },

        // Nomor halaman yang ditampilkan, mis. [1, '…', 4, 5, 6, '…', 12]
        pages(total) {
            const last = this.pageCount(total);
            const current = this.current(total);

            if (last <= 7) {
                return Array.from({ length: last }, (_, index) => index + 1);
            }

            const start = Math.max(2, Math.min(current - 1, last - 4));
            const end = Math.min(last - 1, Math.max(current + 1, 5));
            const list = [1];

            if (start > 2) list.push('…');
            for (let page = start; page <= end; page++) list.push(page);
            if (end < last - 1) list.push('…');
            list.push(last);

            return list;
        },
    };
};

// Kunci baris untuk $watch di <x-table-pager>: Alpine membandingkan nilai lewat JSON.stringify,
// padahal baris hasil render server berupa elemen DOM (bisa melingkar lewat _x_dataStack).
// Elemen diganti nomor tetap; data biasa (objek/array) dikembalikan apa adanya.
const pagerRowKeys = new WeakMap();
let pagerRowSeq = 0;
window.amsPagerKeys = function (items) {
    return Array.from(items || [], (item) => {
        if (!(item instanceof Element)) return item;
        if (!pagerRowKeys.has(item)) pagerRowKeys.set(item, ++pagerRowSeq);

        return pagerRowKeys.get(item);
    });
};

// Tabel yang barisnya dirender server (Blade): baris di dalam [data-pager-rows] disembunyikan
// atau ditampilkan sesuai pencarian dan halaman aktif. Baris [data-pager-skip] (mis. pesan kosong) diabaikan.
window.amsRowTable = function () {
    return {
        search: '',
        rows: [],
        pager: window.amsPager(),

        init() {
            // Pencarian awal dari URL (?q=...), mis. tautan VIEW MTL dari Audit Bank ke menu Follow Up
            this.search = new URLSearchParams(window.location.search).get('q') || '';

            const body = this.$el.querySelector('[data-pager-rows]');
            this.rows = body ? Array.from(body.children).filter(row => !row.hasAttribute('data-pager-skip')) : [];

            window.Alpine.effect(() => this.render());
        },

        get matches() {
            const query = this.search.trim().toLowerCase();
            if (!query) return this.rows;

            return this.rows.filter(row => row.textContent.replace(/\s+/g, ' ').toLowerCase().includes(query));
        },

        render() {
            const visible = new Set(this.pager.slice(this.matches));
            this.rows.forEach(row => { row.style.display = visible.has(row) ? '' : 'none'; });
        },
    };
};
