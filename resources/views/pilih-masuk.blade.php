<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — Pusara Bakti</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    @include('partials.pwa')
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,600,700|fraunces:600&display=optional">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem;
            background: #F2E8CF; color: #0F172A; font: 16px/1.5 'Plus Jakarta Sans', system-ui, sans-serif; }
        main { width: 100%; max-width: 28rem; text-align: center; }
        img { width: 72px; height: 72px; mix-blend-mode: multiply; } /* logo tanpa transparansi: putihnya menyatu dengan latar */
        h1 { font: italic 600 2rem/1.2 'Fraunces', Georgia, serif; margin: .75rem 0 .25rem; }
        p { color: #475569; margin: 0 0 2rem; }
        a { display: block; min-height: 44px; padding: 1rem 1.25rem; margin-bottom: 1rem; border-radius: .75rem;
            text-decoration: none; text-align: center; background: #FFFFFF; color: #0F172A; border: 2px solid #4F6B1B; }
        a strong { display: block; font-size: 1.125rem; }
        /* Di HP tidak ada hover: warna hijau juga muncul saat ditekan dan saat dipilih lewat keyboard. */
        a:hover, a:active, a:focus-visible { background: #4F6B1B; color: #FFFFFF; }
        a:focus-visible { outline: 3px solid #17583A; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('images/logo.png') }}" alt="" width="72" height="72">
    <h1>Pusara Bakti</h1>
    <p>Pilih cara masuk sesuai peran Anda.</p>
    <a href="{{ filament()->getPanel('anggota')->getLoginUrl() }}">
        <strong>Anggota</strong>
    </a>
    <a href="{{ filament()->getPanel('admin')->getLoginUrl() }}">
        <strong>Pengurus</strong>
    </a>
</main>
</body>
</html>
