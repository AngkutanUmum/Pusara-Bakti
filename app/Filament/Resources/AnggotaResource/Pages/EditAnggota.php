<?php

namespace App\Filament\Resources\AnggotaResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\AnggotaResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAnggota extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = AnggotaResource::class;

    protected function getHeaderActions(): array
    {
        return [AnggotaResource::aksiHapus(DeleteAction::make())];
    }
}
