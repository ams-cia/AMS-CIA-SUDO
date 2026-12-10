// Editor Word (docx-editor, Apache-2.0) untuk .docx. Seluruh proses berjalan di browser pengguna; isi file hanya
// dikirim ke server AMS, dan huruf pengganti (Carlito, Liberation, ...) dilayani dari AMS sendiri.
// Bagian dokumen yang tidak disentuh dipertahankan apa adanya saat disimpan.
import { createElement, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { DocxEditor, useFonts } from '@docx-editor.dev/react';
import { packagedFonts } from '@docx-editor.dev/fonts';
import { id as bahasa } from '@docx-editor.dev/i18n';
import '@docx-editor.dev/core/styles/editor.css';

export function mount({ el, bytes, author, canEdit, onDirty, onSave, note }) {
    return new Promise((resolve, reject) => {
        const ref = { current: null };
        const source = new Uint8Array(bytes);
        let settled = false;
        let ready = false;
        const dark = () => (document.documentElement.classList.contains('dark') ? 'dark' : 'light');

        function Host() {
            const fonts = useFonts(packagedFonts());
            const [colorMode, setColorMode] = useState(dark());
            Host.setColorMode = setColorMode;

            return createElement(DocxEditor, {
                ref, document: source, fonts, author, i18n: bahasa, locale: 'id-ID', colorMode,
                mode: canEdit ? 'edit' : 'view',
                onSave: canEdit ? onSave : undefined,
                menu: { reportIssue: false },
                onChange: () => { if (ready && canEdit) onDirty(); },
                onReady: () => {
                    if (settled) return;
                    settled = true;
                    setTimeout(() => { ready = true; }, 800); // perubahan awal saat tata letak disusun bukan suntingan pengguna
                    resolve({
                        async getBytes() {
                            const out = await ref.current?.save();
                            if (!out) throw new Error('Isi dokumen tidak dapat disimpan.');

                            return out;
                        },
                        ref,
                    });
                },
            });
        }

        createRoot(el, { onUncaughtError: (error) => { if (!settled) { settled = true; reject(error); } } }).render(createElement(Host));
        new MutationObserver(() => Host.setColorMode?.(dark())).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        note('');
    });
}
