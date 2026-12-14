<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\PemakaianAsetResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\Aset;
use App\Models\PemakaianAset;
use App\Services\PemakaianAsetService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class PemakaianAsetResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'pemakaian_aset';

    protected static ?string $model = PemakaianAset::class;

    protected static ?string $modelLabel = 'pemakaian aset';

    protected static ?string $pluralModelLabel = 'Pemakaian aset';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    public static function form(Form $form): Form
    {
        // Aset, jumlah, dan tanggal mulai tidak bisa diubah setelah dicatat (agar cek ketersediaan tidak terlewati).
        return $form->schema([
            Select::make('aset_id')->label('Aset')->required()->searchable()
                ->options(fn () => Aset::orderBy('nama')->pluck('nama', 'id')->all())
                ->disabledOn('edit'),
            TextInput::make('jumlah')->label('Jumlah')->integer()->minValue(1)->default(1)->required()
                ->disabledOn('edit'),
            TextInput::make('pemakai')->label('Pemakai')->required()->maxLength(255),
            TextInput::make('keperluan')->label('Keperluan')->required()->maxLength(255),
            DatePicker::make('tanggal_mulai')->label('Tanggal mulai')->default(now())->required()
                ->disabledOn('edit'),
            Textarea::make('catatan')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::kartuHp($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('aset'))
            ->columns([
                TextColumn::make('tanggal_mulai')->label('Mulai')->date('d M Y')->sortable(),
                TextColumn::make('tanggal_kembali')->label('Kembali')->date('d M Y')->placeholder('-')->sortable(),
                TextColumn::make('aset.nama')->label('Aset')->searchable(),
                TextColumn::make('jumlah')->label('Jumlah'),
                TextColumn::make('pemakai')->label('Pemakai')->searchable(),
                TextColumn::make('keperluan')->label('Keperluan')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (PemakaianAset $r) => match (true) {
                        $r->tanggal_kembali !== null => 'Riwayat',
                        $r->tanggal_mulai->toDateString() > now()->toDateString() => 'Terjadwal',
                        default => 'Berlangsung',
                    }),
            ])
            ->filters([
                Filter::make('berlangsung')->label('Berlangsung')
                    ->query(fn (Builder $query) => $query->whereNull('tanggal_kembali')->whereDate('tanggal_mulai', '<=', now()->toDateString())),
                Filter::make('terjadwal')->label('Terjadwal')
                    ->query(fn (Builder $query) => $query->whereNull('tanggal_kembali')->whereDate('tanggal_mulai', '>', now()->toDateString())),
                Filter::make('riwayat')->label('Riwayat')
                    ->query(fn (Builder $query) => $query->whereNotNull('tanggal_kembali')),
            ])
            ->actions([
                Action::make('kembalikan')->label('Kembalikan')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn (PemakaianAset $r) => auth()->user()->bisaUbah() && $r->tanggal_kembali === null && ! $r->milikKasus())
                    ->form([DatePicker::make('tanggal_kembali')->label('Tanggal kembali')->default(now())->required()])
                    ->action(function (PemakaianAset $r, array $data) {
                        try {
                            app(PemakaianAsetService::class)->kembalikan($r, Carbon::parse($data['tanggal_kembali']));
                        } catch (ValidationException $e) {
                            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Aset dikembalikan')->success()->send();
                    }),
                TabelPengurus::aksiDesktop(EditAction::make()),
                TabelPengurus::aksiDesktop(DeleteAction::make()),
            ])
            ->defaultSort('tanggal_mulai', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPemakaianAset::route('/'),
            'create' => Pages\CreatePemakaianAset::route('/create'),
            'edit' => Pages\EditPemakaianAset::route('/{record}/edit'),
        ];
    }
}
