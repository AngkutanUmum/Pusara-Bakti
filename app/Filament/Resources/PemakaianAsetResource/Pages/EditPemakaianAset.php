<?php

namespace App\Filament\Resources\PemakaianAsetResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PemakaianAsetResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPemakaianAset extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PemakaianAsetResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
