<?php

namespace App\Filament\Widgets;

use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Filament\Concerns\KeputusanPersetujuan;
use App\Filament\Resources\PersetujuanResource;
use App\Models\Persetujuan;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Widgets\Widget;

/** Pimpinan: antrean menunggu + Setujui/Tolak. Staff/Admin: pengajuan miliknya. */
class PersetujuanWidget extends Widget implements HasActions, HasForms
{
    use InteractsWithActions, InteractsWithForms, KeputusanPersetujuan;

    protected static ?int $sort = 9;

    protected static string $view = 'filament.widgets.persetujuan';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->peran instanceof Peran;
    }

    protected function getViewData(): array
    {
        $q = Persetujuan::with(['subjek', 'kasus', 'pemohon']);
        $pimpinan = $this->pimpinan();
        $q = $pimpinan
            ? $q->where('status', StatusPersetujuan::Menunggu->value)->orderBy('diajukan_pada')
            : $q->where('diajukan_oleh', auth()->id())->orderByDesc('diajukan_pada')->limit(10);

        return [
            'pimpinan' => $pimpinan,
            'daftar' => $q->get()->map(fn (Persetujuan $p) => ['p' => $p, 'untuk' => PersetujuanResource::subjekLabel($p)]),
        ];
    }
}
