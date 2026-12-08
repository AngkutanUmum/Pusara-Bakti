<?php

namespace App\Filament\Resources\PembayaranResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PembayaranResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPembayaran extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PembayaranResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->using(fn ($record) => PembayaranResource::hapusLewatService($record))];
    }
}
