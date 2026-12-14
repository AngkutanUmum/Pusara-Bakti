<?php

namespace App\Filament\Resources;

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
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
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

    protected static ?string $modelLabel = 'perbaikan';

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
            TextInput::make('jumlah_unit')->label('Jumlah unit')->integer()->minValue(1)->default(1)->required()->disabledOn('edit')
                ->helperText('Perbaikan tanpa biaya (mis. relawan). Yang berbiaya diajukan lewat "Ajukan perbaikan" di menu Aset.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::kartuHp(TabelPengurus::bawaan($table))
            ->columns([
                TabelPengurus::tanggal('tanggal')->label('Tanggal')->sortable(),
                TabelPengurus::nama('aset.nama')->label('Aset')->searchable(),
                TabelPengurus::sekunder(TabelPengurus::nama('uraian')->label('Uraian')->searchable()),
                TabelPengurus::sekunder(TextColumn::make('jumlah_unit')->label('Unit')),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (StatusPerbaikan $state) => $state === StatusPerbaikan::Selesai ? 'Selesai' : 'Sedang diperbaiki'),
                TabelPengurus::sekunder(TextColumn::make('kas_transaksi_id')->label('Kas')
                    ->formatStateUsing(fn ($state) => $state ? 'Tercatat' : '-')),
            ])
            ->actions([
                Action::make('selesaikan')->label('Selesaikan')->icon('heroicon-o-check-circle')
                    ->visible(fn (Perbaikan $r) => auth()->user()->bisaUbah() && $r->status !== StatusPerbaikan::Selesai)
                    ->requiresConfirmation()->modalDescription('Jumlah rusak aset berkurang sebanyak unit yang diperbaiki.')
                    ->action(function (Perbaikan $r) {
                        try {
                            app(PerbaikanService::class)->selesai($r);
                            Notification::make()->title('Perbaikan diselesaikan')->success()->send();
                        } catch (LogicException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                TabelPengurus::aksiDesktop(EditAction::make()),
                TabelPengurus::aksiDesktop(DeleteAction::make()->using(fn (Perbaikan $record) => self::hapusLewatService($record))),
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
