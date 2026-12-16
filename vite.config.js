import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/documents/editor.js', 'resources/js/documents/compare.js'],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                // Worker pdf.js (.mjs) disalin sebagai .js: server PHP (artisan serve) menyajikan .mjs sebagai
                // application/octet-stream sehingga browser menolak memuat worker dan thumbnail/pratinjau PDF gagal.
                assetFileNames: (asset) => ((asset.names?.[0] ?? asset.name ?? '').endsWith('.mjs')
                    ? 'assets/[name]-[hash].js'
                    : 'assets/[name]-[hash][extname]'),
            },
        },
    },
});
