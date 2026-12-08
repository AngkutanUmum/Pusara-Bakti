<?php

namespace App\Filament\Resources\PemakaianAsetResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PemakaianAsetResource;
use App\Models\Aset;
use App\Services\PemakaianAsetService;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreatePemakaianAset extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PemakaianAsetResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        // ValidationException dari service tampil di kolom jumlah.
        try {
            return app(PemakaianAsetService::class)->catat(
                Aset::findOrFail($data['aset_id']),
                (int) $data['jumlah'],
                $data['pemakai'],
                $data['keperluan'],
                Carbon::parse($data['tanggal_mulai']),
                $data['catatan'] ?? null,
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.$k" => $m])->all()
            );
        }
    }
}
