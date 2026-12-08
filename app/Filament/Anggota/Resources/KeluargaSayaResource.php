<?php

namespace App\Filament\Anggota\Resources;

use App\Enums\StatusKeluarga;
use App\Filament\Anggota\Concerns\TerbatasPadaKkSendiri;
use App\Filament\Anggota\Resources\KeluargaSayaResource\Pages;
use App\Models\Keluarga;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class KeluargaSayaResource extends Resource
{
    use TerbatasPadaKkSendiri;

    protected static ?string $model = Keluarga::class;

    protected static ?string $slug = 'keluarga';

    protected static ?string $modelLabel = 'Keluarga';

    protected static ?string $pluralModelLabel = 'Keluarga';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 2;

    public static function status(?StatusKeluarga $s): string
    {
        return $s === StatusKeluarga::Meninggal ? 'Meninggal' : 'Aktif';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false) // data satu KK kecil; kartu layar kecil memuat semua baris yang sama
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('hubungan')->label('Hubungan'),
                TextColumn::make('ditanggung')->label('Ditanggung')->formatStateUsing(fn ($state) => $state ? 'Ya' : 'Tidak'),
                TextColumn::make('status')->label('Status')->formatStateUsing(fn ($state) => self::status($state)),
            ])
            ->actions([ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Anggota keluarga')->schema([
                TextEntry::make('nama')->label('Nama'),
                TextEntry::make('hubungan')->label('Hubungan'),
                TextEntry::make('ditanggung')->label('Ditanggung')->formatStateUsing(fn ($state) => $state ? 'Ya' : 'Tidak'),
                TextEntry::make('status')->label('Status')->formatStateUsing(fn ($state) => self::status($state)),
            ])->columns(['default' => 1, 'md' => 4]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKeluargaSaya::route('/'),
            'view' => Pages\ViewKeluargaSaya::route('/{record}'),
        ];
    }
}
