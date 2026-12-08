<?php

namespace App\Filament\Resources\PerbaikanResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PerbaikanResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePerbaikan extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PerbaikanResource::class;
}
