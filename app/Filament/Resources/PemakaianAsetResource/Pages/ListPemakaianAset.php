<?php

namespace App\Filament\Resources\PemakaianAsetResource\Pages;

use App\Filament\Resources\PemakaianAsetResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPemakaianAset extends ListRecords
{
    protected static string $resource = PemakaianAsetResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
