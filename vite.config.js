import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // The four stack variants are not shipped in the APK; these two
                // entries exist so `npm run build` proves each Inertia page
                // compiles and imports the plugins' JavaScript clients.
                'stacks/inertia-vue/resources/js/app.js',
                'stacks/inertia-react/resources/js/app.tsx',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
        vue(),
        react(),
    ],
    // The React page is `.tsx` and the variants ship no tsconfig, so ask esbuild
    // for the automatic JSX runtime instead of relying on `import React`.
    esbuild: {
        jsx: 'automatic',
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
