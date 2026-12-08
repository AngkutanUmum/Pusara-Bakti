import preset from '../../../../vendor/filament/filament/tailwind.config.preset'

export default {
    presets: [preset],
    // Gaya hover hanya untuk perangkat yang bisa hover; di HP hover tidak tertinggal setelah diketuk.
    future: { hoverOnlyWhenSupported: true },
    content: [
        './app/Filament/Anggota/**/*.php',
        './resources/views/filament/anggota/**/*.blade.php',
        './resources/views/components/anggota/**/*.blade.php',
        './vendor/filament/**/*.blade.php',
    ],
}
