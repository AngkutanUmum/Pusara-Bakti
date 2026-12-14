{{-- Tata letak semua halaman galat Laravel (404, 403, 419, 500, 503, ...): bergaya halaman depan, berbahasa Indonesia (lang/id.json). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — Pusara Bakti</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,600,700|fraunces:600&display=optional">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem;
            background: #F2E8CF; color: #0F172A; font: 18px/1.5 'Plus Jakarta Sans', system-ui, sans-serif; text-align: center; }
        main { max-width: 28rem; }
        img { width: 72px; height: 72px; mix-blend-mode: multiply; }
        .kode { margin: 1rem 0 0; color: #475569; font-weight: 600; letter-spacing: .05em; }
        h1 { font: italic 600 1.75rem/1.25 'Fraunces', Georgia, serif; margin: .25rem 0 .75rem; }
        p { color: #475569; margin: 0 0 1.5rem; }
        a { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: .75rem 1.5rem; border-radius: .75rem;
            background: #4F6B1B; color: #FFFFFF; font-weight: 600; text-decoration: none; }
        a:focus-visible { outline: 3px solid #17583A; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('images/logo.png') }}" alt="" width="72" height="72">
    <p class="kode">Galat @yield('code')</p>
    <h1>@yield('message')</h1>
    @php($kode = trim($__env->yieldContent('code')))
    <p>{{ match ($kode) {
        '404' => 'Alamat yang Anda buka tidak ada atau sudah dipindah.',
        '419' => 'Anda terlalu lama tidak beraktivitas, jadi Anda dikeluarkan demi keamanan. Silakan masuk lagi.',
        '403' => 'Jika menurut Anda ini keliru, hubungi pengurus.',
        '503' => 'Aplikasi sedang diperbarui. Silakan coba lagi beberapa menit lagi.',
        default => 'Silakan coba lagi. Jika masalah berlanjut, hubungi pengurus.',
    } }}</p>
    <a href="{{ url('/') }}">Kembali ke halaman depan</a>
</main>
</body>
</html>
