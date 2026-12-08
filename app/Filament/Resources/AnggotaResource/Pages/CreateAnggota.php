<?php

namespace App\Filament\Resources\AnggotaResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\AnggotaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAnggota extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = AnggotaResource::class;
}
