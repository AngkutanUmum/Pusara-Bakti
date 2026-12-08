<?php

namespace App\Filament\Resources\AsetResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\AsetResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAset extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = AsetResource::class;
}
