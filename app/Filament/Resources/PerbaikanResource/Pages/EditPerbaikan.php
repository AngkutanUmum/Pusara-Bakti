<?php

namespace App\Filament\Resources\PerbaikanResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PerbaikanResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPerbaikan extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PerbaikanResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->using(fn ($record) => PerbaikanResource::hapusLewatService($record))];
    }
}
