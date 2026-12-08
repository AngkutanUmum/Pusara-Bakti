<?php

namespace App\Filament\Resources\KasusResource\Widgets;

use App\Filament\Resources\KasusResource;
use App\Models\Kasus;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;

class StatusStepper extends Widget
{
    protected static string $view = 'filament.resources.kasus-resource.widgets.status-stepper';

    protected int|string|array $columnSpan = 'full';

    public ?Kasus $record = null;

    #[On('kasus-diubah')]
    public function muat(): void
    {
        $this->record?->refresh();
    }

    protected function getViewData(): array
    {
        $sekarang = $this->record?->status->urutan();

        return [
            'langkah' => collect(KasusResource::opsiStatus())->keys()->values()->map(fn ($kode, $i) => [
                'label' => KasusResource::opsiStatus()[$kode],
                'nomor' => $i + 1,
                'selesai' => $sekarang !== null && $i < $sekarang,
                'sekarang' => $sekarang === $i,
            ])->all(),
        ];
    }
}
