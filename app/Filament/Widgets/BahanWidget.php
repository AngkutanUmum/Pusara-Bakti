<?php

namespace App\Filament\Widgets;

use App\Enums\Peran;
use App\Models\MutasiStok;
use App\Services\DasborService;
use Filament\Widgets\Widget;

class BahanWidget extends Widget
{
    protected static ?int $sort = 6;

    protected static string $view = 'filament.widgets.bahan';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->peran instanceof Peran;
    }

    protected function getViewData(): array
    {
        $d = app(DasborService::class)->bahan();
        // Satu query untuk stok semua bahan menipis (hindari 4 query per bahan di tampilan).
        $stok = MutasiStok::whereIn('bahan_id', $d['menipis']->modelKeys())
            ->selectRaw("bahan_id, sum(case when jenis = 'masuk' then jumlah else -jumlah end) as stok")
            ->groupBy('bahan_id')->pluck('stok', 'bahan_id');

        return ['d' => $d, 'stok' => $stok];
    }
}
