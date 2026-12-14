<?php

namespace App\Filament\Resources;

use App\Enums\JenisMutasi;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\BahanResource\Pages;
use App\Filament\Support\AksiPengadaan;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\Bahan;
use App\Services\StokService;
use Carbon\Carbon;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use LogicException;

class BahanResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'bahan';

    protected static ?string $model = Bahan::class;

    protected static ?string $modelLabel = 'bahan';

    protected static ?string $pluralModelLabel = 'Bahan habis pakai';

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255)->unique(ignoreRecord: true),
            TextInput::make('satuan')->label('Satuan')->maxLength(50)
                ->datalist(fn () => Bahan::whereNotNull('satuan')->distinct()->orderBy('satuan')->pluck('satuan')->all()),
            TextInput::make('stok_minimum')->label('Stok minimum')->integer()->minValue(0),
            Toggle::make('aktif')->label('Aktif')->default(true),
        ]);
    }

    private static function jalankan(callable $fn, string $judul): void
    {
        try {
            $fn();
            Notification::make()->title($judul)->success()->send();
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e);
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->columns([
                TabelPengurus::nama('nama')->label('Nama')->searchable()->sortable(),
                TabelPengurus::sekunder(TextColumn::make('satuan')->label('Satuan')),
                TextColumn::make('stok')->label('Stok')->state(fn (Bahan $record) => $record->stok()),
                TabelPengurus::sekunder(TextColumn::make('stok_minimum')->label('Min')),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Bahan $record) => $record->status())
                    ->color(fn (?string $state) => match ($state) {
                        'aman' => 'success',
                        'menipis' => 'warning',
                        'habis' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Filter::make('menipis')->label('Menipis / habis')
                    ->query(fn ($query) => $query->menipis()),
            ])
            ->actions([ActionGroup::make([
                // Stok masuk tanpa uang (sumbangan/koreksi); pembelian lewat "Ajukan pembelian".
                Action::make('masuk')->label('Masuk')->icon('untitledui-package-plus')
                    ->visible(fn () => auth()->user()->bisaUbah())
                    ->modalDescription('Untuk sumbangan atau koreksi. Pembelian dengan uang diajukan lewat "Ajukan pembelian".')
                    ->form([
                        TextInput::make('jumlah')->label('Jumlah')->integer()->minValue(1)->required(),
                        FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])
                    ->action(fn (Bahan $record, array $data) => self::jalankan(
                        fn () => app(StokService::class)->catat(
                            $record, JenisMutasi::Masuk, (int) $data['jumlah'], Carbon::parse($data['tanggal']),
                            $data['keterangan'] ?? null,
                        ), 'Stok masuk dicatat')),
                Action::make('keluar')->label('Keluar')->icon('untitledui-package-minus')
                    ->visible(fn () => auth()->user()->bisaUbah())
                    ->form([
                        TextInput::make('jumlah')->label('Jumlah')->integer()->minValue(1)->required(),
                        FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])
                    ->action(fn (Bahan $record, array $data) => self::jalankan(
                        fn () => app(StokService::class)->catat(
                            $record, JenisMutasi::Keluar, (int) $data['jumlah'], Carbon::parse($data['tanggal']),
                            $data['keterangan'] ?? null,
                        ), 'Stok keluar dicatat')),
                Action::make('riwayat')->label('Riwayat')->icon('heroicon-o-clock')
                    ->url(fn (Bahan $record) => MutasiStokResource::getUrl('index', ['tableFilters' => ['bahan_id' => ['value' => $record->id]]])),
                AksiPengadaan::pembelian(),
                EditAction::make(),
            ])->label('Kelola')->button()]) // lima aksi sebaris memakan dua baris di HP
            ->defaultSort('nama');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBahan::route('/'),
            'create' => Pages\CreateBahan::route('/create'),
            'edit' => Pages\EditBahan::route('/{record}/edit'),
        ];
    }
}
