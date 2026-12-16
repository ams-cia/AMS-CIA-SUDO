import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            // Warna merek mengikuti portal (variabel di resources/css/app.css): hijau Reguler, merah Audit Khusus (Riksus)
            colors: {
                citilinkGreen: 'rgb(var(--ams-brand-accent) / <alpha-value>)',
                citilinkDarkGreen: 'rgb(var(--ams-brand-dark) / <alpha-value>)',
                emerald: Object.fromEntries(
                    [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((step) => [step, `rgb(var(--ams-emerald-${step}) / <alpha-value>)`]),
                ),
                bgMockup: '#1a2b25'
            },
            // Utilitas bergaya Tailwind v4 yang dipakai di views (tidak ada bawaan di v3)
            boxShadow: {
                '2xs': '0 1px rgb(0 0 0 / 0.05)',
                xs: '0 1px 2px 0 rgb(0 0 0 / 0.05)',
            },
            backdropBlur: {
                xs: '4px',
            },
        },
    },

    plugins: [forms],
};
