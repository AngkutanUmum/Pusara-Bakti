<?php

namespace App\Filament\Resources\AsetResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\AsetResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAset extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = AsetResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
