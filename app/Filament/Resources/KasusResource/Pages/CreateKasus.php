<?php

namespace App\Filament\Resources\KasusResource\Pages;

use App\Filament\Resources\KasusResource;
use App\Services\KasusService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateKasus extends CreateRecord
{
    protected static string $resource = KasusResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        // Galat service tampil di kolom yang bersangkutan (mis. anggota_id untuk kasus ganda).
        try {
            return app(KasusService::class)->buat($data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.$k" => $m])->all()
            );
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
