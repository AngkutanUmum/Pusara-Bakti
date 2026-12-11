<?php

namespace App\Filament\Resources\KasusResource\Pages;

use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Filament\Resources\KasusResource;
use App\Filament\Resources\KasusResource\Widgets\StatusStepper;
use App\Models\Kasus;
use App\Services\KasusService;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use LogicException;

class ViewKasus extends ViewRecord
{
    protected static string $resource = KasusResource::class;

    protected function getHeaderWidgets(): array
    {
        return [StatusStepper::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lanjut')
                ->label(fn (Kasus $record) => 'Lanjut ke '.KasusResource::opsiStatus()[KasusResource::statusBerikut($record)?->value ?? 'dilaporkan'])
                ->icon('heroicon-o-arrow-right-circle')
                ->color('primary')
                ->size('xl')
                ->visible(fn (Kasus $record) => (auth()->user()?->bisaUbah() ?? false) && KasusResource::statusBerikut($record) !== null)
                ->modalHeading(fn (Kasus $record) => 'Lanjut ke '.KasusResource::opsiStatus()[KasusResource::statusBerikut($record)?->value ?? 'dilaporkan'])
                ->form([Textarea::make('catatan')->label('Catatan (opsional)')])
                ->action(function (array $data, Kasus $record) {
                    $berikut = KasusResource::statusBerikut($record);
                    try {
                        app(KasusService::class)->ubahStatus($record, $berikut, $data['catatan'] ?? null);
                    } catch (LogicException|ValidationException $e) {
                        Notification::make()->danger()->title('Status gagal diubah')->body($e->getMessage())->send();

                        return;
                    }
                    $record->refresh();
                    $this->dispatch('kasus-diubah');
                    Notification::make()->success()->title('Status diubah ke '.KasusResource::opsiStatus()[$berikut->value])->send();
                }),
            Action::make('penutupan')
                ->label('Penutupan kasus')
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->size('xl')
                ->url(fn (Kasus $record) => KasusResource::getUrl('penutupan', ['record' => $record]))
                ->visible(fn (Kasus $record) => (auth()->user()?->bisaUbah() ?? false) && $record->status !== StatusKasus::Ditutup),
            Action::make('ajukanPemutihan')
                ->label('Ajukan pemutihan')
                ->icon('heroicon-o-document-check')
                ->color('warning')
                ->visible(function (Kasus $record) {
                    $svc = app(KasusService::class);

                    return (auth()->user()?->bisaUbah() ?? false) && $record->status_ekonomi === StatusEkonomi::TidakMampu
                        && $svc->tunggakanAlmarhum($record)->isNotEmpty() && $svc->pemutihanMenunggu($record) === null;
                })
                ->requiresConfirmation()
                ->modalDescription(fn (Kasus $record) => 'Ajukan pemutihan tunggakan almarhum sebesar '
                    .Rupiah::format((int) app(KasusService::class)->tunggakanAlmarhum($record)->sum->sisa())
                    .' ke pimpinan? Begitu disetujui, tagihan itu dianggap lunas.')
                ->action(function (Kasus $record) {
                    try {
                        app(KasusService::class)->ajukanPemutihan($record, auth()->user());
                        Notification::make()->success()->title('Pemutihan diajukan ke pimpinan')->send();
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Pemutihan tidak diajukan')->body(collect($e->errors())->flatten()->implode("\n"))->send();
                    }
                }),
            Action::make('koreksiStatusEkonomi')
                ->label('Koreksi status ekonomi')
                ->icon('heroicon-o-scale')
                ->color('gray')
                ->visible(fn () => auth()->user()?->bisaKelolaKas() ?? false)
                ->form([
                    Select::make('status_ekonomi')->label('Status ekonomi')
                        ->options(['biasa' => 'Biasa', 'tidak_mampu' => 'Tidak mampu'])->required(),
                ])
                ->fillForm(fn (Kasus $record) => ['status_ekonomi' => $record->status_ekonomi->value])
                ->action(function (array $data, Kasus $record) {
                    app(KasusService::class)->koreksiStatusEkonomi($record, StatusEkonomi::from($data['status_ekonomi']));
                    $record->refresh();
                    Notification::make()->success()->title('Status ekonomi kasus dikoreksi')->send();
                }),
            EditAction::make(),
            DeleteAction::make()->failureNotification(null)->using(fn (Kasus $record) => KasusResource::hapusKasus($record)),
        ];
    }
}
