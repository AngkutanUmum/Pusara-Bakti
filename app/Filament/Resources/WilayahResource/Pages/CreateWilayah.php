<?php

namespace App\Filament\Resources\WilayahResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\WilayahResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWilayah extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = WilayahResource::class;
}
