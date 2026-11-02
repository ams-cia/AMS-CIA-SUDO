import './bootstrap';
import './table-pager';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Pustaka pratinjau lampiran (Excel / Word) dimuat hanya saat popup pratinjau membutuhkannya
window.amsLazy = {
    xlsx: () => import('xlsx'),
    docx: () => import('docx-preview'),
};

Alpine.start();
