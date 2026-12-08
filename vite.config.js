import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'

// Vite untuk tema dua panel: anggota (/anggota) dan pengurus (/admin).
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/filament/anggota/theme.css', 'resources/css/filament/admin/theme.css'],
            refresh: true,
        }),
    ],
})
