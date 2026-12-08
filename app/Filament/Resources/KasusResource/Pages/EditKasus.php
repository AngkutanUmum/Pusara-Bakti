<?php

namespace App\Filament\Resources\KasusResource\Pages;

use App\Filament\Resources\KasusResource;
use App\Models\Kasus;
use App\Services\KasusService;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;

class EditKasus extends EditRecord
{
    protected static string $resource = KasusResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()->failureNotification(null)->using(fn (Kasus $record) => KasusResource::hapusKasus($record))];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(KasusService::class)->perbarui($record, $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.$k" => $m])->all()
            );
        } catch (LogicException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
