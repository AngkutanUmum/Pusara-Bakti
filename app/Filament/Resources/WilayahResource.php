<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\WilayahResource\Pages;
use App\Models\Wilayah;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WilayahResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'wilayah';

    protected static ?string $model = Wilayah::class;

    protected static ?string $modelLabel = 'Wilayah';

    protected static ?string $pluralModelLabel = 'Wilayah';

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    public static function labelWilayah(?Wilayah $w): string
    {
        if (! $w) {
            return '-';
        }

        $kode = "RW {$w->rw}".($w->rt ? " RT {$w->rt}" : '');

        // Nama hasil impor sering sama dengan kodenya ("RW 15 RT 02", "Sigma"); tampilkan hanya bila menambah informasi.
        return in_array(mb_strtolower(trim((string) $w->nama)), ['', mb_strtolower($kode), mb_strtolower((string) $w->rw)], true)
            ? $kode
            : "{$kode} - {$w->nama}";
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('rw')->label('RW')->required()->maxLength(10),
            TextInput::make('rt')->label('RT')->maxLength(10),
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            TextInput::make('korwil_nama')->label('Nama korwil')->required()->maxLength(255),
            TextInput::make('korwil_telepon')->label('Telepon korwil')->tel()->maxLength(50),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('rw')->label('RW')->sortable()->searchable(),
                TextColumn::make('rt')->label('RT')->sortable(),
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('korwil_nama')->label('Korwil')->searchable(),
                TextColumn::make('korwil_telepon')->label('Telepon'),
            ])
            ->actions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('rw');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWilayahs::route('/'),
            'create' => Pages\CreateWilayah::route('/create'),
            'edit' => Pages\EditWilayah::route('/{record}/edit'),
        ];
    }
}
