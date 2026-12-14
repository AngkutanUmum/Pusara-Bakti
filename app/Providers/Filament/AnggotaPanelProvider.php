<?php

namespace App\Providers\Filament;

use App\Filament\Anggota\Pages\Daftar;
use App\Filament\Anggota\Pages\LupaSandi;
use App\Filament\Anggota\Pages\Masuk;
use App\Filament\Support\Kembali;
use App\Http\Middleware\AkunAnggotaAktif;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Panel anggota (KK): hanya baca, terbatas pada data KK sendiri, guard `anggota` terpisah dari pengurus. */
class AnggotaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $t = config('tema_anggota');

        return $panel
            ->id('anggota')
            ->path('anggota')
            ->authGuard('anggota')
            ->login(Masuk::class)
            ->registration(Daftar::class)
            ->brandName('Pusara Bakti')
            ->brandLogo(fn () => view('filament.merek'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('images/favicon.png'))
            ->colors([
                'primary' => Color::hex($t['warna']['utama']),
                'success' => Color::hex($t['warna']['sukses']),
                'warning' => Color::hex($t['warna']['peringatan']),
                'danger' => Color::hex($t['warna']['bahaya']),
                'gray' => Color::hex($t['warna']['teks']),
            ])
            // Nama keluarga diambil dari tumpukan font di config (Bunny Fonts butuh nama saja).
            // display=optional: font yang datang terlambat tidak ditukar, jadi teks tidak bergeser saat dimuat.
            ->font($font = trim(explode(',', $t['font']['keluarga'])[0], "' \""),
                'https://fonts.bunny.net/css?family='.str($font)->slug().':400,500,600,700&display=optional')
            ->darkMode(false)
            ->topNavigation()
            ->maxContentWidth('3xl')
            ->viteTheme('resources/css/filament/anggota/theme.css')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<link rel="stylesheet" href="https://fonts.bunny.net/css?family=fraunces:600&display=optional">'
                .'<style>:root{--font-judul:'.$t['font']['keluarga_judul'].';'
                .collect($t['warna'])->map(fn ($hex, $kunci) => '--warna-'.str_replace('_', '-', $kunci).':'.$hex.';')->implode('')
                .'--ukuran-dasar:'.$t['font']['dasar_px'] / 16 .'rem;--ukuran-input:'.$t['font']['input_px'] / 16 .'rem;'
                .'--ukuran-judul:'.$t['font']['judul_px'] / 16 .'rem;--ukuran-sentuh:max(44px, '.$t['ukuran']['sentuh_px'] / 16 .'rem);'
                .'--jarak-sentuh:'.$t['ukuran']['jarak_px'] / 16 .'rem}</style>'
            ))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => Filament::auth()->check() ? view('filament.sesi-per-tab', ['logout' => route('filament.anggota.auth.logout'), 'masuk' => route('filament.anggota.auth.login')])->render() : '')
            ->renderHook(PanelsRenderHook::PAGE_START, fn (array $scopes): string => Kembali::keDaftar($scopes))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('partials.pwa')->render())
            // Di HP laci menu tertutup saat halaman dibuka (bawaan Filament: terbuka pada kunjungan pertama, menutupi Beranda).
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => '<script>document.addEventListener("alpine:init",()=>{if(matchMedia("(max-width: 1023.98px)").matches)window.Alpine.store("sidebar")?.close()})</script>')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('partials.tanpa-validasi-browser')->render())
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn (): string => Kembali::keHalamanDepan(), scopes: [Masuk::class, Daftar::class, LupaSandi::class])
            ->discoverResources(in: app_path('Filament/Anggota/Resources'), for: 'App\\Filament\\Anggota\\Resources')
            ->discoverPages(in: app_path('Filament/Anggota/Pages'), for: 'App\\Filament\\Anggota\\Pages')
            ->routes(fn () => Route::get('/lupa-sandi', LupaSandi::class)->name('lupa-sandi'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // AuthenticateSession sesudah Authenticate: baru di situ guard bawaan menjadi `anggota`, sehingga yang
            // dibandingkan adalah password_hash_anggota (reset sandi oleh pengurus mengakhiri sesi yang berjalan).
            ->authMiddleware([
                Authenticate::class,
                AuthenticateSession::class,
                AkunAnggotaAktif::class,
            ], isPersistent: true);
    }
}
