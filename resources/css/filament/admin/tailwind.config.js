import preset from '../../../../vendor/filament/filament/tailwind.config.preset'

export default {
    presets: [preset],
    // Gaya hover hanya untuk perangkat yang bisa hover; di HP hover tidak tertinggal setelah diketuk.
    future: { hoverOnlyWhenSupported: true },
    // Huruf dasar >= 16px (Pimpinan 18px): Filament memakai text-sm untuk sel tabel, tombol, label, dan menu,
    // jadi di panel pengurus text-sm = ukuran dasar; text-xs (lencana, keterangan) 14px. Panel anggota tidak terpengaruh.
    theme: {
        extend: {
            fontSize: {
                sm: ['1rem', { lineHeight: '1.5rem' }],
                xs: ['0.875rem', { lineHeight: '1.25rem' }],
            },
        },
    },
    content: [
        './app/Filament/**/*.php',
        './resources/views/filament/**/*.blade.php',
        './resources/views/components/**/*.blade.php',
        './resources/views/livewire/**/*.blade.php',
        './vendor/filament/**/*.blade.php',
    ],
}
