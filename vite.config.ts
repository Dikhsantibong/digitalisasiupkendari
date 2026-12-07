import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    publicDir: 'public',
    build: {
        emptyOutDir: false,
        // Open on more than the newest Chrome (user, 2026-12-07): lower the JS
        // syntax (e.g. Inertia's class static blocks) for Safari / iOS 15,
        // older Firefox, Edge and Samsung Internet. Missing methods are added
        // by resources/js/lib/polyfills.ts. Vite's default is Safari 16.4+.
        target: [
            'es2020',
            'chrome100',
            'edge100',
            'firefox100',
            'safari15',
            'ios15',
        ],
    },
    // Pre-bundle ExcelJS (used by the HAR jadwal Excel exports) so the dev
    // server does not hit a mid-session re-optimize when a jadwal page is
    // first opened, which surfaces as "Failed to fetch dynamically imported
    // module".
    optimizeDeps: {
        include: ['exceljs'],
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react({
            babel: {
                plugins: ['babel-plugin-react-compiler'],
            },
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ],
});
