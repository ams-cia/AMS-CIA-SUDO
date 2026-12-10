{{-- Nama & jabatan penanda tangan SPT. Parameter: $name, $title (jabatan), $dots (jumlah titik bila nama kosong). --}}
{{-- Nama "Ditugaskan Oleh" dan jabatan penanda tangan dibuat sama lebar selama masih enak dibaca:
     nama pendek direnggangkan antarhurufnya (paling banyak 0,2 × ukuran huruf); untuk nama panjang, nama
     dirapatkan tipis dan jabatan direnggangkan (paling banyak 0,32 ×). Huruf tidak pernah dipersempit. SPT lama tanpa nama tetap titik-titik. --}}
@if ($name)
    <p class="spt-signer-name" style="font-weight: 700"><span data-signer-name>{{ $name }}</span></p>
    <p style="font-weight: 700"><span data-signer-title style="display: inline-block; white-space: nowrap">{{ $title }}</span></p>
    <script>
        (function (script) {
            const box = script.previousElementSibling.previousElementSibling; // <p class="spt-signer-name">
            const name = box.querySelector('[data-signer-name]');
            const title = script.previousElementSibling.querySelector('[data-signer-title]');
            const MAX_SPREAD = 0.2;        // nama direnggangkan paling banyak (× ukuran huruf)
            const MAX_TITLE_SPREAD = 0.32; // jabatan (huruf kapital) direnggangkan paling banyak
            const MAX_TIGHTEN = 0.03;      // nama dirapatkan paling banyak

            const fit = () => {
                // Kembalikan ke ukuran asli, lalu ukur
                [name, title].forEach(el => Object.assign(el.style, { display: 'inline-block', whiteSpace: 'nowrap', letterSpacing: '0', marginRight: '0', transform: '' }));
                Object.assign(box.style, { width: 'auto', borderBottom: '0', overflow: 'visible' });

                // Rasio zoom halaman (kertas diperkecil di layar sempit), diukur dengan batang 1000px
                const probe = document.createElement('span');
                probe.style.cssText = 'position:absolute;visibility:hidden;display:block;width:1000px;height:0';
                box.appendChild(probe);
                const zoom = probe.getBoundingClientRect().width / 1000 || 1;
                probe.remove();

                const fontSize = parseFloat(getComputedStyle(name).fontSize) || 16;
                const width = el => el.getBoundingClientRect().width / zoom;
                const gaps = el => Math.max(1, Array.from(el.textContent.trim()).length - 1);
                const space = (el, value) => {
                    el.style.letterSpacing = value + 'px';
                    el.style.marginRight = -value + 'px'; // jarak setelah huruf terakhir tidak ikut dihitung
                    return value * gaps(el);
                };
                let nameWidth = width(name), titleWidth = width(title);
                if (!nameWidth || !titleWidth) return;

                if (nameWidth < titleWidth) {
                    // Nama pendek: direnggangkan menuju lebar jabatan
                    nameWidth += space(name, Math.min((titleWidth - nameWidth) / gaps(name), MAX_SPREAD * fontSize));
                } else if (nameWidth > titleWidth) {
                    // Nama panjang: dirapatkan tipis, lalu jabatan direnggangkan menuju lebar nama
                    nameWidth += space(name, Math.max((titleWidth - nameWidth) / gaps(name), -MAX_TIGHTEN * fontSize));
                    if (nameWidth > titleWidth) {
                        titleWidth += space(title, Math.min((nameWidth - titleWidth) / gaps(title), MAX_TITLE_SPREAD * fontSize));
                    }
                }

                // Garis bawah selebar baris terpanjang
                Object.assign(box.style, { width: Math.max(nameWidth, titleWidth) + 'px', borderBottom: '0.75pt solid #000', overflow: 'hidden', whiteSpace: 'nowrap', lineHeight: '1.05' });
            };

            fit();
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
            window.addEventListener('load', fit);
            window.addEventListener('beforeprint', fit);
        })(document.currentScript);
    </script>
@else
    <p style="font-weight: 700; text-decoration: underline">{{ str_repeat('.', $dots) }}</p>
    <p style="font-weight: 700">{{ $title }}</p>
@endif
