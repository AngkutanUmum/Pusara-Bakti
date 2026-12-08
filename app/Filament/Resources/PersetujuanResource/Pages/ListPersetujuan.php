<?php

namespace App\Filament\Resources\PersetujuanResource\Pages;

use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Filament\Concerns\KeputusanPersetujuan;
use App\Filament\Resources\PersetujuanResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/** Pimpinan: kartu besar di semua lebar layar (tanpa tabel); peran lain: tabel. Keputusan lewat trait bersama widget. */
class ListPersetujuan extends ListRecords
{
    use KeputusanPersetujuan;

    protected static string $resource = PersetujuanResource::class;

    protected static string $view = 'filament.pimpinan.kartu-persetujuan';

    protected function getHeaderActions(): array
    {
        return [PersetujuanResource::aksiPengingat()];
    }

    public function getTabs(): array
    {
        $tabs = [
            'menunggu' => Tab::make('Menunggu')->modifyQueryUsing(fn (Builder $query) => $query->where('status', StatusPersetujuan::Menunggu->value)),
            'riwayat' => Tab::make('Riwayat')->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', StatusPersetujuan::Menunggu->value)),
        ];

        return $this->pimpinan() ? $tabs : ['semua' => Tab::make('Semua')] + $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return $this->pimpinan() ? 'menunggu' : 'semua';
    }
}
