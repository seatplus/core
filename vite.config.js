import { readFileSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import run from 'vite-plugin-run';

// Only packages of this type become part of the build, not everything that ships a Pages directory.
function seatplusPlugins() {
    const { packages } = JSON.parse(readFileSync(new URL('vendor/composer/installed.json', import.meta.url)));
    const directories = packages
        .filter(({ type }) => type === 'seatplus-plugin')
        .map(({ name }) => `/vendor/${name}/resources/js`);
    const pagesModule = 'virtual:seatplus-plugin-pages';

    return {
        name: 'seatplus-plugins',
        enforce: 'pre',
        resolveId: (id) => (id === pagesModule ? `\0${id}` : null),
        load(id) {
            if (id !== `\0${pagesModule}`) {
                return null;
            }

            const patterns = directories.map((directory) => `${directory}/Pages/**/*.vue`);

            return `export default import.meta.glob(${JSON.stringify(patterns)});`;
        },
        transform(code, id) {
            if (!id.endsWith('/resources/css/app.css')) {
                return null;
            }

            const sources = directories.map((directory) => `@source "../..${directory}/**/*.{vue,js}";`);

            return { code: [code, ...sources].join('\n'), map: null };
        },
    };
}

export default defineConfig(({mode}) => {
    return {
        build: {
            // Not a .md file, because docker/smoke.sh allows none in the image.
            license: { fileName: 'licenses.txt' },
        },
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
            // Before Tailwind, which has to see the added sources.
            seatplusPlugins(),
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
