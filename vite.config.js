import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import fs from 'node:fs';

const ADMIN_CSS = /\/resources\/css\/((ui|media-library)\/|pages\/(customers|settings|dashboard)\.css$)/;

const tailwindOutsideAdmin = () => tailwindcss().map((plugin) => {
    if (!plugin.transform) {
        return plugin;
    }

    const id = plugin.transform.filter?.id ?? {};

    return {
        ...plugin,
        transform: {
            ...plugin.transform,
            filter: { ...plugin.transform.filter, id: { ...id, exclude: [...(id.exclude ?? []), ADMIN_CSS] } },
        },
    };
});

const candidateInputs = [
    'resources/css/app.css',
    'resources/css/pages/print-lists.css',
    'extensions/installer/assets/install.css',
    'resources/js/app.js',
    'resources/js/alpine-start.js',
    'resources/css/ui/admin.css',
    'resources/js/ui/admin.js',
    'resources/css/media-library/media-library.css',
    'resources/js/media-library/index.js',
    'resources/css/pages/customers.css',
    'resources/css/pages/settings.css',
    'resources/css/pages/dashboard.css',
];

export default defineConfig({
    plugins: [
        tailwindOutsideAdmin(),
        laravel({
            input: candidateInputs.filter((p) => fs.existsSync(p)),
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
