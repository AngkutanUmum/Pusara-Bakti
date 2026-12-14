<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — Pusara Bakti</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,600,700|fraunces:600&display=optional">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem;
            background: #F2E8CF; color: #0F172A; font: 16px/1.5 'Plus Jakarta Sans', system-ui, sans-serif; }
        main { width: 100%; max-width: 28rem; text-align: center; }
        img { width: 72px; height: 72px; }
        h1 { font: italic 600 2rem/1.2 'Fraunces', Georgia, serif; margin: .75rem 0 .25rem; }
        p { color: #475569; margin: 0 0 2rem; }
        a { display: block; min-height: 44px; padding: 1rem 1.25rem; margin-bottom: 1rem; border-radius: .75rem;
            text-decoration: none; text-align: left; background: #FFFFFF; color: #0F172A; border: 2px solid #4F6B1B; }
        a.utama { background: #4F6B1B; color: #FFFFFF; }
        a strong { display: block; font-size: 1.125rem; }
        a:hover { filter: brightness(.95); }
        a:focus-visible { outline: 3px solid #17583A; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('images/logo.png') }}" alt="" width="72" height="72">
    <h1>Pusara Bakti</h1>
    <p>Pilih cara masuk sesuai peran Anda.</p>
    <a class="utama" href="{{ filament()->getPanel('anggota')->getLoginUrl() }}">
        <strong>Anggota</strong>Lihat tagihan, keluarga, dan ajukan perubahan data.
    </a>
    <a href="{{ filament()->getPanel('admin')->getLoginUrl() }}">
        <strong>Pengurus</strong>Kelola anggota, keuangan, layanan duka, dan inventaris.
    </a>
</main>
</body>
</html>
