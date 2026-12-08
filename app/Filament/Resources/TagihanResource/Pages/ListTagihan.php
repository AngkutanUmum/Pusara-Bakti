<?php

namespace App\Filament\Resources\TagihanResource\Pages;

use App\Filament\Resources\TagihanResource;
use App\Services\TagihanService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use RuntimeException;

class ListTagihan extends ListRecords
{
    protected static string $resource = TagihanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('buatTagihan')
                ->label('Buat tagihan tahun …')
                ->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()?->bisaUbah() ?? false)
                ->form([
                    TextInput::make('tahun')->label('Tahun')->numeric()->required()
                        ->minValue(2000)->maxValue(2100)->default((int) date('Y')),
                ])
                ->action(function (array $data) {
                    abort_unless(auth()->user()?->bisaUbah(), 403);

                    try {
                        $n = app(TagihanService::class)->buatUntukTahun((int) $data['tahun']);
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title("{$n} tagihan tahun {$data['tahun']} dibuat")->send();
                }),
        ];
    }
}
