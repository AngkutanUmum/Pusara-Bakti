<?php

namespace App\Filament\Concerns;

use App\Enums\Peran;

/** Label, grup, urutan, dan penyembunyian menu panel pengurus dari lang/id/menu_pengurus.php. Hanya tampilan menu. */
trait MenuPengurus
{
    private static function menu(): array
    {
        return __('menu_pengurus.item.'.static::$kunciMenu);
    }

    public static function getNavigationLabel(): string
    {
        return static::menu()['label'];
    }

    public static function getNavigationGroup(): ?string
    {
        $grup = static::menu()['grup'];

        return $grup ? __('menu_pengurus.grup.'.$grup) : null;
    }

    public static function getNavigationSort(): ?int
    {
        return static::menu()['urutan'];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (static::menu()['pimpinan'] ?? true) || auth()->user()?->peran !== Peran::Pimpinan;
    }

    /** Lencana angka hanya bila ada yang menunggu; nol tidak ditampilkan. */
    protected static function angkaLencana(int $jumlah): ?string
    {
        return $jumlah > 0 ? (string) $jumlah : null;
    }
}
