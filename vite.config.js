import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

/*
 * As fontes são baixadas na compilação e servidas pelo próprio site
 * (o visitante não acessa nenhum serviço de fontes de terceiros).
 * No protótipo do M2 há três opções de títulos; depois da aprovação
 * ficam só as escolhidas.
 */
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', { weights: [400, 500, 600] }),
                bunny('Inter', { weights: [400, 500, 600, 700] }),
                bunny('Bebas Neue', { weights: [400] }),
                bunny('Oswald', { weights: [500, 600, 700], preload: false }),
                bunny('Barlow Condensed', { weights: [600, 700, 800], preload: false }),
                bunny('Barlow', { weights: [400, 500, 600, 700], preload: false }),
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
