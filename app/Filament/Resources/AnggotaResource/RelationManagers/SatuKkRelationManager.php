<?php

namespace App\Filament\Resources\AnggotaResource\RelationManagers;

use App\Filament\Resources\AnggotaResource;
use App\Models\Anggota;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Semua orang di KK yang sama. Ubah data lengkap lewat halaman anggota masing-masing. */
class SatuKkRelationManager extends RelationManager
{
    protected static string $relationship = 'satuKk';

    protected static ?string $title = 'Isi kartu keluarga';

    protected static ?string $modelLabel = 'anggota keluarga';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            Select::make('jenis_kelamin')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->required(),
            Select::make('hubungan')->label('Hubungan dengan kepala keluarga')->options(AnggotaResource::opsiHubungan(false))->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('hubungan')->label('Hubungan')
                    ->formatStateUsing(fn ($state) => AnggotaResource::opsiHubungan()[$state] ?? $state),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Anggota $record) => $record->meninggal() ? 'Meninggal' : AnggotaResource::opsiStatus()[$record->status_keanggotaan->value])
                    ->color(fn (string $state) => $state === 'Aktif' ? 'success' : 'gray'),
            ])
            ->headerActions([CreateAction::make()])
            ->actions([AnggotaResource::aksiHapus(DeleteAction::make())]);
    }
}
