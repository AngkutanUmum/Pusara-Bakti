<?php

namespace App\Filament\Anggota\Resources;

use App\Filament\Anggota\Concerns\TerbatasPadaKkSendiri;
use App\Filament\Anggota\Resources\KeluargaSayaResource\Pages;
use App\Filament\Resources\AnggotaResource;
use App\Models\Anggota;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class KeluargaSayaResource extends Resource
{
    use TerbatasPadaKkSendiri;

    protected static ?string $model = Anggota::class;

    protected static ?string $slug = 'keluarga';

    protected static ?string $modelLabel = 'keluarga';

    protected static ?string $pluralModelLabel = 'Keluarga';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 2;

    public static function status(Anggota $a): string
    {
        return $a->meninggal() ? 'Meninggal' : AnggotaResource::opsiStatus()[$a->status_keanggotaan->value];
    }

    public static function hubungan(?string $h): string
    {
        return AnggotaResource::opsiHubungan()[$h] ?? (string) $h;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false) // data satu KK kecil; kartu layar kecil memuat semua baris yang sama
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('hubungan')->label('Hubungan')->weight(FontWeight::Bold)->formatStateUsing(fn ($state) => self::hubungan($state)),
                TextColumn::make('status')->label('Status')->weight(FontWeight::Bold)->state(fn (Anggota $record) => self::status($record)),
            ])
            ->actions([ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Anggota keluarga')->schema([
                TextEntry::make('nama')->label('Nama'),
                TextEntry::make('hubungan')->label('Hubungan')->formatStateUsing(fn ($state) => self::hubungan($state)),
                TextEntry::make('status')->label('Status')->state(fn (Anggota $record) => self::status($record)),
            ])->columns(['default' => 1, 'md' => 3]),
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
