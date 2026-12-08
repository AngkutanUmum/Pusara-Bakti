<?php

namespace App\Filament\Resources\PerbaikanResource\Pages;

use App\Filament\Resources\PerbaikanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPerbaikan extends ListRecords
{
    protected static string $resource = PerbaikanResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
