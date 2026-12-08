<?php

namespace App\Filament\Resources;

use App\Enums\JenisMutasi;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\MutasiStokResource\Pages;
use App\Models\MutasiStok;
use App\Services\StokService;
use App\Support\Rupiah;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class MutasiStokResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'mutasi_stok';

    protected static ?string $model = MutasiStok::class;

    protected static ?string $modelLabel = 'Riwayat stok';

    protected static ?string $pluralModelLabel = 'Riwayat stok';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('bahan.nama')->label('Bahan')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge()
                    ->formatStateUsing(fn (JenisMutasi $state) => ucfirst($state->value))
                    ->color(fn (JenisMutasi $state) => $state === JenisMutasi::Masuk ? 'success' : 'warning'),
                TextColumn::make('jumlah')->label('Jumlah'),
                TextColumn::make('harga_total')->label('Harga')
                    ->formatStateUsing(fn ($state) => $state ? Rupiah::format($state) : '-'),
                TextColumn::make('keterangan')->label('Keterangan')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('bahan_id')->label('Bahan')->relationship('bahan', 'nama'),
            ])
            ->actions([
                DeleteAction::make()->using(function (MutasiStok $record) {
                    try {
                        app(StokService::class)->hapus($record);

                        return true;
                    } catch (PersetujuanDiperlukanException $e) {
                        TawarkanPersetujuan::kirim($e, judul: 'Mutasi belum dihapus', awalan: '');

                        return false;
                    } catch (ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                        return false;
                    }
                }),
            ])
            ->defaultSort('tanggal', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMutasiStok::route('/')];
    }
}
