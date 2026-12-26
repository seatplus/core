import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import run from 'vite-plugin-run';

export default defineConfig(({mode}) => {
    return {
        server: {
            cors: mode === "development",
            watch: {
                ignored: [
                    '**/node_modules/**',
                    '**/vendor/**',
                    '**/public/**',
                ],
            },
        },
        plugins: [
            laravel({
                input: 'resources/js/app.js',
                refresh: ['resources/js/**'],
            }),
            tailwindcss(),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
            run([
                {
                    // `vite build` must stay free of php, so the build expects wayfinder:generate to have run.
                    startup: true,
                    build: false,
                    name: 'wayfinder generate',
                    run: ['php', 'artisan', 'wayfinder:generate'],
                    pattern: [
                        'routes/**',
                        'modules/*/routes/**',
                        'modules/*/src/Http/Controllers/**',
                    ],
                }
            ])
        ],
        resolve: {
            alias: {
                '@': '/resources/js',
            },
        },
    }
});
