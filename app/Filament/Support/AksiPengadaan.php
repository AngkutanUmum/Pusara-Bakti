<?php

namespace App\Filament\Support;

use App\Enums\JenisPersetujuan;
use App\Exceptions\PersetujuanException;
use App\Models\Aset;
use App\Models\Bahan;
use App\Services\PersetujuanService;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;

/**
 * Pengajuan pengadaan/perbaikan berbiaya dari daftar Aset/Bahan (ERD Inventaris): barang + jumlah + perkiraan biaya ke
 * pimpinan. Setelah disetujui, bendahara menekan "Catat belanja" di menu Persetujuan.
 */
class AksiPengadaan
{
    public static function pembelian(): Action
    {
        return self::aksi('ajukanPembelian', 'Ajukan pembelian', 'heroicon-o-shopping-cart', JenisPersetujuan::Pengadaan, 'Jumlah dibeli',
            fn (Aset|Bahan $b) => "Pembelian {$b->nama}");
    }

    public static function perbaikan(): Action
    {
        return self::aksi('ajukanPerbaikan', 'Ajukan perbaikan', 'heroicon-o-wrench-screwdriver', JenisPersetujuan::Perbaikan, 'Jumlah unit diperbaiki',
            fn (Aset|Bahan $b) => "Perbaikan {$b->nama}")
            ->visible(fn (Aset $record) => (auth()->user()?->bisaUbah() ?? false) && $record->lacak_kondisi && $record->jumlah_rusak > 0);
    }

    private static function aksi(string $nama, string $label, string $ikon, JenisPersetujuan $jenis, string $labelJumlah, \Closure $uraian): Action
    {
        return Action::make($nama)->label($label)->icon($ikon)
            ->visible(fn () => auth()->user()?->bisaUbah() ?? false)
            ->modalDescription('Diajukan ke pimpinan. Setelah disetujui, bendahara mencatat belanjanya di menu Persetujuan; saat itu barang ikut bertambah atau perbaikan dimulai.')
            ->form([
                TextInput::make('jumlah_barang')->label($labelJumlah)->integer()->minValue(1)->required()
                    ->maxValue(fn ($record) => $jenis === JenisPersetujuan::Perbaikan ? $record->jumlah_rusak : null),
                FormPengurus::rupiah('jumlah')->label('Perkiraan biaya')->required(),
                Textarea::make('uraian')->label('Uraian')->required()->default(fn ($record) => $uraian($record)),
            ])
            ->action(function (Aset|Bahan $record, array $data) use ($jenis) {
                try {
                    app(PersetujuanService::class)->ajukan($jenis, FormPengurus::angka($data['jumlah']), $data['uraian'], auth()->user(),
                        $record, jumlahBarang: (int) $data['jumlah_barang']);
                    Notification::make()->success()->title('Diajukan ke pimpinan')->send();
                } catch (PersetujuanException $e) {
                    Notification::make()->danger()->title('Pengajuan gagal')->body($e->getMessage())->send();
                }
            });
    }
}
