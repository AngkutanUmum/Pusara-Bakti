<?php

namespace App\Filament\Resources;

use App\Enums\AkunKas;
use App\Enums\StatusPerbaikan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\PerbaikanResource\Pages;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\Aset;
use App\Models\Perbaikan;
use App\Services\PerbaikanService;
use App\Support\Rupiah;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use LogicException;

class PerbaikanResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'perbaikan';

    protected static ?string $model = Perbaikan::class;

    protected static ?string $modelLabel = 'Perbaikan';

    protected static ?string $pluralModelLabel = 'Perbaikan';

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('aset_id')->label('Aset')->required()->searchable()
                ->options(fn () => Aset::where('lacak_kondisi', true)->orderBy('nama')->pluck('nama', 'id')->all())
                ->disabledOn('edit'),
            FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
            TextInput::make('uraian')->label('Uraian')->required()->maxLength(255),
            TextInput::make('jumlah_unit')->label('Jumlah unit')->integer()->minValue(1)->default(1)->required(),
            FormPengurus::rupiah('biaya', 0)->label('Biaya')->default(0)->required()
                ->disabled(fn (?Perbaikan $record) => $record?->kas_transaksi_id !== null)
                ->helperText('Contoh: 150000 atau 150.000. Bila sudah tercatat di kas, koreksi lewat menu Kas.'),
            Select::make('status')->label('Status')->required()
                ->options([StatusPerbaikan::Direncanakan->value => 'Direncanakan', StatusPerbaikan::Dikerjakan->value => 'Dikerjakan'])
                ->default(StatusPerbaikan::Direncanakan->value)
                ->visible(fn (?Perbaikan $record) => $record?->status !== StatusPerbaikan::Selesai)
                ->dehydrated(fn (?Perbaikan $record) => $record?->status !== StatusPerbaikan::Selesai),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->columns([
                TabelPengurus::tanggal('tanggal')->label('Tanggal')->sortable(),
                TabelPengurus::nama('aset.nama')->label('Aset')->searchable(),
                TabelPengurus::sekunder(TabelPengurus::nama('uraian')->label('Uraian')->searchable()),
                TabelPengurus::sekunder(TextColumn::make('jumlah_unit')->label('Unit')),
                TabelPengurus::rupiah('biaya')->label('Biaya'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (StatusPerbaikan $state) => ucfirst($state->value)),
                TabelPengurus::sekunder(TextColumn::make('kas_transaksi_id')->label('Kas')
                    ->formatStateUsing(fn ($state) => $state ? 'Tercatat' : '-')),
            ])
            ->actions([
                FormPengurus::labelLangkah(Action::make('selesaikan')->label('Selesaikan')->icon('heroicon-o-check-circle')
                    ->visible(fn (Perbaikan $r) => auth()->user()->bisaUbah() && $r->status !== StatusPerbaikan::Selesai)
                    ->steps(FormPengurus::langkah([
                        Checkbox::make('catat_kas')->label('Catat biaya ke kas')->live()
                            ->default(fn (Perbaikan $r) => $r->biaya > 0),
                        Select::make('akun')->label('Akun kas')
                            ->options(['bsi' => 'BSI', 'tunai' => 'Tunai'])
                            ->required(fn (Get $get) => (bool) $get('catat_kas'))
                            ->visible(fn (Get $get) => (bool) $get('catat_kas')),
                        FormPengurus::bukti()->required(fn (Get $get) => (bool) $get('catat_kas'))
                            ->visible(fn (Get $get) => (bool) $get('catat_kas')),
                    ], fn (array $d, ?Perbaikan $r) => ($d['catat_kas'] ?? false)
                        ? 'Selesaikan perbaikan dan catat uang keluar '.Rupiah::format($r?->biaya).' ke kas '.strtoupper((string) ($d['akun'] ?? '')).'?'
                        : 'Tandai perbaikan selesai tanpa mencatat uang ke kas?'))
                    ->action(function (Perbaikan $r, array $data) {
                        try {
                            app(PerbaikanService::class)->ubahStatus(
                                $r, StatusPerbaikan::Selesai,
                                ! empty($data['akun']) ? AkunKas::from($data['akun']) : null,
                                (bool) ($data['catat_kas'] ?? false),
                                bukti: $data['bukti'] ?? null,
                            );
                            Notification::make()->title('Perbaikan diselesaikan')->success()->send();
                        } catch (PersetujuanDiperlukanException $e) {
                            TawarkanPersetujuan::kirim($e);
                        } catch (LogicException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    })),
                EditAction::make(),
                DeleteAction::make()->using(fn (Perbaikan $record) => self::hapusLewatService($record)),
            ])
            ->defaultSort('tanggal', 'desc');
    }

    /** Hapus lewat PerbaikanService; false (tanpa menghapus) bila kasnya butuh persetujuan koreksi_kas. */
    public static function hapusLewatService(Perbaikan $record): bool
    {
        try {
            app(PerbaikanService::class)->hapus($record);

            return true;
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e, judul: 'Perbaikan belum dihapus', awalan: '');

            return false;
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPerbaikan::route('/'),
            'create' => Pages\CreatePerbaikan::route('/create'),
            'edit' => Pages\EditPerbaikan::route('/{record}/edit'),
        ];
    }
}
