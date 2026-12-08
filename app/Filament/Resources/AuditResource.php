<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\AuditResource\Pages\ListAudits;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use OwenIt\Auditing\Models\Audit;

class AuditResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'audit';

    protected static ?string $model = Audit::class;

    protected static ?string $modelLabel = 'Log Audit';

    protected static ?string $pluralModelLabel = 'Log Audit';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    private const EVENT = [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'restored' => 'Dipulihkan',
    ];

    private const MODEL = [
        'App\Models\Anggota' => 'Anggota',
        'App\Models\Tagihan' => 'Tagihan',
        'App\Models\Pembayaran' => 'Pembayaran',
        'App\Models\KasTransaksi' => 'KasTransaksi',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('user.name')->label('Pengguna')->placeholder('-'),
                TextColumn::make('event')->label('Event')->badge()
                    ->formatStateUsing(fn (string $state) => self::EVENT[$state] ?? $state),
                TextColumn::make('auditable_type')->label('Model')
                    ->formatStateUsing(fn (string $state) => class_basename($state)),
                TextColumn::make('auditable_id')->label('ID'),
            ])
            ->filters([
                SelectFilter::make('event')->label('Event')->options(self::EVENT),
                SelectFilter::make('auditable_type')->label('Model')->options(self::MODEL),
            ])
            ->actions([ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            TextEntry::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s'),
            TextEntry::make('user.name')->label('Pengguna')->placeholder('-'),
            TextEntry::make('event')->label('Event')
                ->formatStateUsing(fn (string $state) => self::EVENT[$state] ?? $state),
            TextEntry::make('auditable_type')->label('Model')
                ->formatStateUsing(fn (string $state) => class_basename($state)),
            KeyValueEntry::make('old_values')->label('Nilai lama')->placeholder('-'),
            KeyValueEntry::make('new_values')->label('Nilai baru')->placeholder('-'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAudits::route('/')];
    }
}
