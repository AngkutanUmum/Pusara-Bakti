<?php

namespace App\Filament\Resources;

use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\AnggotaResource\Pages;
use App\Filament\Resources\AnggotaResource\RelationManagers\KeluargaRelationManager;
use App\Filament\Support\TabelPengurus;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Wilayah;
use App\Support\NomorWa;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;

class AnggotaResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'anggota';

    protected static ?string $model = Anggota::class;

    protected static ?string $modelLabel = 'Anggota';

    protected static ?string $pluralModelLabel = 'Anggota';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    public static function getGloballySearchableAttributes(): array
    {
        return ['nama', 'legacy_name'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            Select::make('wilayah_id')->label('Wilayah')
                ->relationship('wilayah', 'nama')
                ->getOptionLabelFromRecordUsing(fn ($record) => WilayahResource::labelWilayah($record))
                ->searchable()->preload()->required(),
            Select::make('status')->label('Status')
                ->options(self::opsiStatus())
                ->default(StatusAnggota::Aktif->value)->required(),
            TextInput::make('tahun_gabung')->label('Tahun gabung')->numeric()->minValue(2000)->maxValue(2100),
            TextInput::make('legacy_name')->label('Nama lama')->maxLength(255),
            TextInput::make('no_wa')->label('Nomor WhatsApp')->tel()->maxLength(20)
                ->helperText('Contoh: 0812-3456-789; disimpan sebagai +62…')
                ->rule(fn (?Anggota $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                    if (blank($value)) {
                        return;
                    }
                    $norm = NomorWa::normalisasi($value);
                    if ($norm === null) {
                        $fail('Nomor WhatsApp tidak valid.');
                    } elseif (Anggota::where('no_wa', $norm)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Nomor WhatsApp sudah dipakai anggota lain.');
                    } elseif (AkunAnggota::nomorDipakaiAnggotaAktifLain($norm, $record?->getKey())) {
                        $fail('Nomor WhatsApp masih dipakai akun anggota aktif lain.');
                    }
                })
                ->dehydrateStateUsing(fn (?string $state) => NomorWa::normalisasi($state)),
            Textarea::make('alamat')->label('Alamat')->columnSpanFull(),
            Textarea::make('catatan')->label('Catatan')->columnSpanFull(),
            Section::make('Status ekonomi')
                ->description('Ditetapkan korwil / ketua RT sebelum kejadian.')
                ->schema([
                    Select::make('status_ekonomi')->label('Status ekonomi')
                        ->options(['biasa' => 'Biasa', 'tidak_mampu' => 'Tidak mampu'])
                        ->default(StatusEkonomi::Biasa->value)->required()->live()
                        ->afterStateUpdated(function ($state, $get, $set) {
                            if ($state === StatusEkonomi::TidakMampu->value && blank($get('status_ekonomi_oleh')) && $get('wilayah_id')) {
                                $set('status_ekonomi_oleh', Wilayah::find($get('wilayah_id'))?->korwil_nama);
                            }
                        }),
                    TextInput::make('status_ekonomi_oleh')->label('Ditetapkan oleh')
                        ->maxLength(255)
                        ->required(fn ($get) => $get('status_ekonomi') === StatusEkonomi::TidakMampu->value),
                    DatePicker::make('status_ekonomi_tanggal')->label('Tanggal penetapan')
                        ->required(fn ($get) => $get('status_ekonomi') === StatusEkonomi::TidakMampu->value),
                ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->columns([
                TabelPengurus::nama('nama')->label('Nama')
                    ->searchable(['nama', 'legacy_name'])->sortable(),
                TextColumn::make('wilayah.nama')->label('Wilayah')
                    ->formatStateUsing(fn ($record) => WilayahResource::labelWilayah($record->wilayah)),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => self::opsiStatus()[$state instanceof StatusAnggota ? $state->value : $state] ?? $state),
                TabelPengurus::sekunder(TextColumn::make('tahun_gabung')->label('Tahun gabung')->sortable()),
                TabelPengurus::sekunder(TabelPengurus::cariNomorWa(TextColumn::make('no_wa')->label('Nomor WA')->placeholder('-'))),
                TabelPengurus::sekunder(TextColumn::make('alamat')->label('Alamat')->searchable()->limit(60)->placeholder('-')),
                TextColumn::make('status_ekonomi')->label('Status ekonomi')->badge()
                    ->formatStateUsing(fn ($state) => ($state instanceof StatusEkonomi ? $state : StatusEkonomi::tryFrom((string) $state)) === StatusEkonomi::TidakMampu ? 'Tidak mampu' : 'Biasa')
                    ->color(fn ($state) => ($state instanceof StatusEkonomi ? $state->value : $state) === 'tidak_mampu' ? 'danger' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('wilayah_id')->label('Wilayah')
                    ->relationship('wilayah', 'nama')
                    ->getOptionLabelFromRecordUsing(fn ($record) => WilayahResource::labelWilayah($record)),
                SelectFilter::make('status')->label('Status')->options(self::opsiStatus()),
                TabelPengurus::filterTahun('tahun_gabung', 'tahun_gabung', Anggota::class, 'Tahun gabung'),
                Filter::make('tidak_mampu')->label('Tidak mampu')
                    ->query(fn ($query) => $query->where('status_ekonomi', StatusEkonomi::TidakMampu->value)),
            ])
            ->actions([
                EditAction::make(),
                self::aksiHapus(DeleteAction::make()),
            ])
            ->defaultSort('nama');
    }

    /**
     * Anggota yang sudah punya riwayat (tagihan, keluarga, kasus, akun, kas) dikunci foreign key database: hapus ditolak
     * dengan pesan, bukan galat 500. Hapus massal sengaja tidak ada (gagal di tengah jalan). Tombol tabel dan halaman ubah.
     */
    public static function aksiHapus(\Filament\Actions\DeleteAction|DeleteAction $aksi): \Filament\Actions\DeleteAction|DeleteAction
    {
        return $aksi->failureNotificationTitle('Anggota ini sudah punya riwayat (tagihan, keluarga, atau kasus) dan tidak bisa dihapus. Ubah statusnya menjadi Nonaktif.')
            ->using(function (Anggota $record): bool {
                try {
                    return (bool) $record->delete();
                } catch (QueryException $e) {
                    if ($e->getCode() !== '23000') { // 23000 = pelanggaran integritas (foreign key)
                        throw $e;
                    }

                    return false;
                }
            });
    }

    /** @return array<string, string> */
    public static function opsiStatus(): array
    {
        return [
            'aktif' => 'Aktif',
            'pindah' => 'Pindah',
            'meninggal' => 'Meninggal',
            'nonaktif' => 'Nonaktif',
        ];
    }

    public static function getRelations(): array
    {
        return [KeluargaRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAnggotas::route('/'),
            'create' => Pages\CreateAnggota::route('/create'),
            'edit' => Pages\EditAnggota::route('/{record}/edit'),
        ];
    }
}
