<?php

namespace App\Filament\Resources\BahanResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\BahanResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBahan extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = BahanResource::class;
}
