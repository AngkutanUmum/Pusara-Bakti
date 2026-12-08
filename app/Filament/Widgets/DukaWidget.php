<?php

namespace App\Filament\Widgets;

use App\Enums\Peran;
use App\Services\DasborService;
use Filament\Widgets\Widget;

class DukaWidget extends Widget
{
    protected static ?int $sort = 4;

    protected static string $view = 'filament.widgets.duka';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->peran instanceof Peran;
    }

    protected function getViewData(): array
    {
        return ['d' => app(DasborService::class)->duka()];
    }
}
