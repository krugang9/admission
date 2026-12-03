import {defineConfig} from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import prefix from 'postcss-prefix-selector';
export default defineConfig({
    plugins:[laravel({input:['resources/js/app.js'],refresh:true}),vue()],
    css:{postcss:{plugins:[prefix({
        prefix:'.legacy-page',includeFiles:[/legacy\.css$/,/admin-workspace\.css$/],
        transform:(prefix,selector,prefixed)=>selector===':root'||selector==='body'?prefix:prefixed,
    })]}},
});
