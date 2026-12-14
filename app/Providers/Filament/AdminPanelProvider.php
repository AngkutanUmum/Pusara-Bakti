<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfil;
use App\Filament\Pages\Auth\Masuk;
use App\Filament\Pages\Beranda;
use App\Filament\Support\Kembali;
use App\Filament\Widgets\AmbulansWidget;
use App\Filament\Widgets\AsetPerbaikanWidget;
use App\Filament\Widgets\BahanWidget;
use App\Filament\Widgets\DukaWidget;
use App\Filament\Widgets\KepatuhanWidget;
use App\Filament\Widgets\PenunggakWidget;
use App\Filament\Widgets\PerluTindakanWidget;
use App\Filament\Widgets\PersetujuanWidget;
use App\Filament\Widgets\SaldoKasWidget;
use App\Filament\Widgets\TitipanYayasanWidget;
use App\Livewire\AjukanPersetujuan;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // Label kolom pada setiap sel panel pengurus: di layar < 768px tabel ditumpuk dan label tampil di atas nilainya (theme.css).
        Column::configureUsing(fn (Column $kolom) => $kolom->extraCellAttributes(
            fn () => Filament::getCurrentPanel()?->getId() === 'admin' ? ['data-label' => $kolom->getLabel()] : [],
            merge: true,
        ));
        // Di HP setiap daftar pengurus tampil sebagai kartu ringkas (theme.css .kartu-hp); di PC tetap tabel.
        Table::configureUsing(fn (Table $tabel) => Filament::getCurrentPanel()?->getId() === 'admin' ? $tabel->recordClasses('kartu-hp') : null);
        // Sel kosong tampil "-": tanpa ini sel menjadi tautan baris tanpa teks (pembaca layar: "tautan" kosong).
        TextColumn::configureUsing(fn (TextColumn $kolom) => Filament::getCurrentPanel()?->getId() === 'admin' ? $kolom->placeholder('-') : null);
    }

    public function panel(Panel $panel): Panel
    {
        $t = config('tema_staff');

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Masuk::class) // tanpa tabindex positif bawaan Filament
            ->profile(EditProfil::class) // ganti nama, email, dan sandi sendiri
            ->brandName('Pusara Bakti')
            ->brandLogo(fn () => view('filament.merek'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('images/favicon.png'))
            ->colors([
                'primary' => Color::hex($t['warna']['utama']),
                'success' => Color::hex($t['warna']['sukses']),
                'warning' => Color::hex($t['warna']['peringatan']),
                'danger' => Color::hex($t['warna']['bahaya']),
                'info' => Color::hex($t['warna']['info']),
                'gray' => Color::hex($t['warna']['teks']),
            ])
            // display=optional: font yang datang terlambat tidak ditukar, jadi teks tidak bergeser saat dimuat.
            ->font($font = trim(explode(',', $t['font']['keluarga'])[0], "' \""),
                'https://fonts.bunny.net/css?family='.str($font)->slug().':400,500,600,700&display=optional')
            ->sidebarWidth('18rem') // bawaan 20rem ikut membesar dengan huruf 18px dan menyempitkan tabel
            ->darkMode(false) // palet "buku kas" hanya terang; kontras terukur hanya untuk mode terang
            ->unsavedChangesAlerts()
            ->viteTheme('resources/css/filament/admin/theme.css')
            // Urutan grup menu; Beranda tanpa grup selalu paling atas. Isinya: lang/id/menu_pengurus.php.
            ->navigationGroups(collect(__('menu_pengurus.grup'))->map(fn (string $label) => NavigationGroup::make($label))->values()->all())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Beranda::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                PerluTindakanWidget::class,
                SaldoKasWidget::class,
                KepatuhanWidget::class,
                TitipanYayasanWidget::class,
                PersetujuanWidget::class,
                PenunggakWidget::class,
                AmbulansWidget::class,
                AsetPerbaikanWidget::class,
                BahanWidget::class,
                DukaWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Token tema_staff sebagai CSS variable; satu ukuran huruf dan area sentuh untuk semua peran.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString('<style>:root{'
                .collect($t['warna'])->map(fn ($hex, $kunci) => '--warna-'.str_replace('_', '-', $kunci).':'.$hex.';')->implode('')
                .'--ukuran-dasar:'.$t['font']['dasar_px'] / 16 .'rem;--ukuran-sentuh:max(44px, '.$t['ukuran']['sentuh_px'] / 16 .'rem)}</style>'))
            // Fraunces miring hanya untuk judul halaman masuk, jadi hanya dimuat di halaman itu.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString(
                '<link rel="stylesheet" href="https://fonts.bunny.net/css?family=fraunces:500i&display=optional">'
            ), scopes: Masuk::class)
            // Di HP laci menu tertutup saat halaman dibuka (bawaan Filament: terbuka pada kunjungan pertama, menutupi Beranda).
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): HtmlString => new HtmlString(
                '<script>document.addEventListener("alpine:init",()=>{if(matchMedia("(max-width: 1023.98px)").matches)window.Alpine.store("sidebar")?.close()})</script>'
            ))
            // Pendengar tombol "Ajukan persetujuan" pada notifikasi PersetujuanDiperlukanException (satu per halaman).
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => auth()->check() ? Livewire::mount(AjukanPersetujuan::class) : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => Filament::auth()->check() ? view('filament.sesi-per-tab', ['logout' => route('filament.admin.auth.logout'), 'masuk' => route('filament.admin.auth.login')])->render() : '')
            ->renderHook(PanelsRenderHook::PAGE_START, fn (array $scopes): string => Kembali::keDaftar($scopes))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('partials.pwa')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('partials.tanpa-validasi-browser')->render())
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn (): string => Kembali::keHalamanDepan(), scopes: Masuk::class);
    }
}
