<?php

namespace App\Filament\Resources\AnggotaResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\AnggotaResource;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAnggota extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = AnggotaResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        if (blank($data['kartu_keluarga_id'] ?? null)) {
            unset($data['kartu_keluarga_id'], $data['hubungan']);

            return KartuKeluarga::buatDengan($data);
        }

        return Anggota::create($data);
    }

    // Kawasan baru (bukan salah ketik dari yang sudah ada) dikonfirmasi dulu agar tidak lahir kawasan ganda.
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->requiresConfirmation(fn () => AnggotaResource::pesanKawasanBaru($this->data['kawasan'] ?? null) !== null)
            ->modalHeading('Buat kawasan baru?')
            ->modalDescription(fn () => AnggotaResource::pesanKawasanBaru($this->data['kawasan'] ?? null))
            ->modalSubmitActionLabel('Ya, buat kawasan baru')
            ->action(fn () => $this->create());
    }
}
