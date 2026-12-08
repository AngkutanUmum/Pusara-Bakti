<?php

namespace App\Filament\Resources\AnggotaResource\RelationManagers;

use App\Enums\StatusKeluarga;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class KeluargaRelationManager extends RelationManager
{
    protected static string $relationship = 'keluarga';

    protected static ?string $title = 'Keluarga';

    protected static ?string $modelLabel = 'Keluarga';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            Select::make('hubungan')->label('Hubungan')->options([
                'istri' => 'Istri',
                'suami' => 'Suami',
                'anak' => 'Anak',
                'orang_tua' => 'Orang tua',
                'lainnya' => 'Lainnya',
            ])->required(),
            Toggle::make('ditanggung')->label('Ditanggung')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('hubungan')->label('Hubungan'),
                IconColumn::make('ditanggung')->label('Ditanggung')->boolean(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (?StatusKeluarga $state) => $state === StatusKeluarga::Meninggal ? 'Meninggal' : 'Aktif')
                    ->color(fn (?StatusKeluarga $state) => $state === StatusKeluarga::Meninggal ? 'gray' : 'success'),
            ])
            ->headerActions([CreateAction::make()])
            ->actions([EditAction::make(), DeleteAction::make()]);
    }
}
