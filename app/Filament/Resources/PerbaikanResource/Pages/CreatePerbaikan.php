<?php

namespace App\Filament\Resources\PerbaikanResource\Pages;

use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PerbaikanResource;
use App\Models\Aset;
use App\Services\PerbaikanService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CreatePerbaikan extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PerbaikanResource::class;

    /** Perbaikan manual tanpa biaya lewat service (cek unit rusak yang belum diperbaiki). */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(PerbaikanService::class)->catat(Aset::findOrFail($data['aset_id']), (int) $data['jumlah_unit'], $data['uraian'], Carbon::parse($data['tanggal']));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.$k" => $m])->all());
        }
    }
}
