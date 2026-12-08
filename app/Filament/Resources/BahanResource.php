<?php

namespace App\Filament\Resources;

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\BahanResource\Pages;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\Bahan;
use App\Services\StokService;
use App\Support\Rupiah;
use Carbon\Carbon;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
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

    protected static ?string $modelLabel = 'Bahan';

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
            ->actions([
                FormPengurus::labelLangkah(Action::make('masuk')->label('Masuk')->icon('untitledui-package-plus')
                    ->visible(fn () => auth()->user()->bisaUbah())
                    ->steps(FormPengurus::langkah([
                        TextInput::make('jumlah')->label('Jumlah')->integer()->minValue(1)->required(),
                        FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                        FormPengurus::rupiah('harga_total', 0)->label('Harga total')->helperText('Boleh ditulis 400000 atau 400.000.'),
                        Checkbox::make('catat_kas')->label('Catat ke kas')->live(),
                        Select::make('akun')->label('Akun kas')
                            ->options(collect(AkunKas::cases())->reject(fn (AkunKas $a) => $a === AkunKas::Lama)
                                ->mapWithKeys(fn (AkunKas $a) => [$a->value => strtoupper($a->value) === 'BSI' ? 'BSI' : ucfirst($a->value)])->all())
                            ->required(fn (Get $get) => (bool) $get('catat_kas'))
                            ->visible(fn (Get $get) => (bool) $get('catat_kas')),
                        FormPengurus::bukti()->required(fn (Get $get) => (bool) $get('catat_kas'))
                            ->visible(fn (Get $get) => (bool) $get('catat_kas')),
                    ], fn (array $d, ?Bahan $b) => ($d['catat_kas'] ?? false)
                        ? 'Catat '.($b?->nama ?? 'stok').' masuk dan uang keluar '.Rupiah::format(FormPengurus::angka($d['harga_total'] ?? 0)).' ke kas?'
                        : 'Catat stok masuk tanpa mencatat uang ke kas?'))
                    ->action(fn (Bahan $record, array $data) => self::jalankan(
                        fn () => app(StokService::class)->catat(
                            $record, JenisMutasi::Masuk, (int) $data['jumlah'], Carbon::parse($data['tanggal']),
                            $data['keterangan'] ?? null,
                            ! empty($data['harga_total']) ? (int) $data['harga_total'] : null,
                            ! empty($data['akun']) ? AkunKas::from($data['akun']) : null,
                            (bool) ($data['catat_kas'] ?? false),
                            bukti: $data['bukti'] ?? null,
                        ), 'Stok masuk dicatat'))),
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
                EditAction::make(),
            ])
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
