<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\AsetResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\Aset;
use App\Support\Rupiah;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\RestoreAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class AsetResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'aset';

    protected static ?string $model = Aset::class;

    protected static ?string $modelLabel = 'Aset';

    protected static ?string $pluralModelLabel = 'Aset';

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    public static function form(Form $form): Form
    {
        // Jumlah − rusak baru tidak boleh membuat sisa tersedia (sekarang dan terjadwal) negatif.
        $cukupUntukPemakaian = fn (Get $get, ?Aset $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record) {
            if (! $record) {
                return;
            }
            $baru = (int) $get('jumlah') - ($get('lacak_kondisi') ? (int) $get('jumlah_rusak') : 0);
            $lama = $record->jumlah - $record->jumlah_rusak;
            if ($record->tersediaMinimum(now()) + ($baru - $lama) < 0) {
                $fail('Jumlah dikurangi rusak tidak boleh kurang dari yang sedang dipinjam atau dijadwalkan.');
            }
        };

        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255)
                ->unique(ignoreRecord: true),
            TextInput::make('jumlah')->label('Jumlah')->integer()->minValue(1)->required()->live(onBlur: true)
                ->rules([$cukupUntukPemakaian]),
            Toggle::make('lacak_kondisi')->label('Lacak kondisi (rusak)')->default(true)->live(),
            TextInput::make('jumlah_rusak')->label('Jumlah rusak')->integer()->minValue(0)
                ->maxValue(fn (Get $get) => (int) $get('jumlah'))
                ->default(0)->required()
                ->rules([$cukupUntukPemakaian])
                ->visible(fn (Get $get) => (bool) $get('lacak_kondisi')),
            TextInput::make('lokasi')->label('Lokasi')->maxLength(255),
            DatePicker::make('tanggal_beli')->label('Tanggal beli'),
            TextInput::make('harga_beli')->label('Harga beli (Rp)')->integer()->minValue(0)
                ->helperText('Tanpa titik, mis. 125000.'),
            Textarea::make('catatan')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->columns([
                TabelPengurus::nama('nama')->label('Nama')->searchable()->sortable(),
                TextColumn::make('jumlah')->label('Jumlah')->sortable(),
                TextColumn::make('jumlah_rusak')->label('Rusak')
                    ->formatStateUsing(fn ($state, Aset $record) => $record->lacak_kondisi ? $state : '-'),
                TextColumn::make('tersedia')->label('Tersedia')
                    ->state(fn (Aset $record) => $record->tersedia()),
                TabelPengurus::sekunder(TextColumn::make('lokasi')->label('Lokasi')),
                TabelPengurus::sekunder(TabelPengurus::rupiah('harga_beli')->label('Harga beli')
                    ->formatStateUsing(fn ($state) => $state === null ? '-' : Rupiah::format($state))),
            ])
            ->filters([
                TrashedFilter::make()->label('Dihapus'),
                Filter::make('ada_rusak')->label('Ada yang rusak')
                    ->query(fn ($query) => $query->where('jumlah_rusak', '>', 0)),
            ])
            ->actions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->defaultSort('nama');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAset::route('/'),
            'create' => Pages\CreateAset::route('/create'),
            'edit' => Pages\EditAset::route('/{record}/edit'),
        ];
    }
}
