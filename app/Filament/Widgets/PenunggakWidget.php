<?php

namespace App\Filament\Widgets;

use App\Enums\Peran;
use App\Exports\PenunggakExport;
use App\Services\DasborService;
use Filament\Widgets\Widget;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PenunggakWidget extends Widget
{
    protected static ?int $sort = 5;

    protected static string $view = 'filament.widgets.penunggak';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->peran instanceof Peran;
    }

    protected function getViewData(): array
    {
        return ['penunggak' => app(DasborService::class)->penunggak(), 'tahun' => (int) now()->year];
    }

    public function ekspor(): StreamedResponse
    {
        $isi = Excel::raw(new PenunggakExport(app(DasborService::class)->penunggak()), ExcelFormat::XLSX);

        return response()->streamDownload(fn () => print ($isi), 'penunggak-iuran-'.now()->toDateString().'.xlsx');
    }
}
