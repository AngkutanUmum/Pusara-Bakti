<?php

namespace App\Filament\Resources\WilayahResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\WilayahResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditWilayah extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = WilayahResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
