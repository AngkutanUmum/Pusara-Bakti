<?php

namespace App\Filament\Resources\AkunAnggotaResource\Pages;

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Resources\AkunAnggotaResource;
use App\Filament\Resources\WilayahResource;
use App\Models\Anggota;
use App\Services\AkunAnggotaService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListAkunAnggota extends ListRecords
{
    protected static string $resource = AkunAnggotaResource::class;

    public function getTabs(): array
    {
        return [
            'semua' => Tab::make('Semua'),
            'menunggu' => Tab::make('Menunggu')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', StatusAkunAnggota::Menunggu->value))
                ->badge(fn () => AkunAnggotaResource::getModel()::where('status', StatusAkunAnggota::Menunggu->value)->count() ?: null),
            'minta_reset' => Tab::make('Minta reset')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('minta_reset_pada'))
                ->badge(fn () => AkunAnggotaResource::getModel()::whereNotNull('minta_reset_pada')->count() ?: null),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('buatAkun')->label('Buat akun')->icon('heroicon-o-plus')
                ->visible(fn () => AkunAnggotaResource::bisaKelola())
                ->modalDescription('Akun langsung aktif dengan sandi sementara. Pilihan hanya berisi anggota aktif yang punya nomor WA dan belum punya akun.')
                ->form([
                    Select::make('anggota_id')->label('Anggota')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Anggota::with('wilayah')
                            ->where('status', StatusAnggota::Aktif->value)->whereNotNull('no_wa')
                            ->whereDoesntHave('akun')
                            ->where('nama', 'like', "%{$search}%")->orderBy('nama')->limit(50)->get()
                            ->mapWithKeys(fn (Anggota $a) => [$a->id => self::labelAnggota($a)])->all())
                        ->getOptionLabelUsing(fn ($value) => ($a = Anggota::with('wilayah')->find($value)) ? self::labelAnggota($a) : null),
                ])
                ->action(function (array $data) {
                    $hasil = AkunAnggotaResource::jalankan(
                        fn (AkunAnggotaService $svc, $user) => $svc->buatAkun(Anggota::findOrFail($data['anggota_id']), $user),
                        'Akun tidak dibuat',
                    );
                    if ($hasil) {
                        AkunAnggotaResource::kirimSandi('Sandi sementara dibuat', $hasil);
                    }
                }),
        ];
    }

    private static function labelAnggota(Anggota $a): string
    {
        return "{$a->nama} — ".WilayahResource::labelWilayah($a->wilayah)." — {$a->no_wa}";
    }
}
