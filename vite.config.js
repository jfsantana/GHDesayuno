import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/caja.js', 'resources/js/puesto.js', 'resources/js/cajero.js'],
            refresh: true,
            // Se descarga de Google Fonts al compilar y se sirve desde el propio dominio.
            fonts: [
                google('Nunito', {
                    weights: [400, 600, 700, 800],
                    variable: '--font-nunito',
                    optimizedFallbacks: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
