<?php

namespace App\Filament\Anggota\Resources;

use App\Enums\StatusKasus;
use App\Filament\Anggota\Concerns\TerbatasPadaKkSendiri;
use App\Filament\Anggota\Resources\KasusSayaResource\Pages;
use App\Filament\Resources\KasusResource;
use App\Models\Kasus;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Kasus milik KK ini: hanya nomor, nama almarhum, tahap, dan tanggal. Tanpa uang dan tanpa catatan petugas. */
class KasusSayaResource extends Resource
{
    use TerbatasPadaKkSendiri;

    protected static ?string $model = Kasus::class;

    protected static ?string $slug = 'kasus';

    protected static ?string $modelLabel = 'Layanan';

    protected static ?string $pluralModelLabel = 'Layanan';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 3;

    public static function tahap(StatusKasus $s): string
    {
        return KasusResource::opsiStatus()[$s->value] ?? $s->value;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false) // data satu KK kecil; kartu layar kecil memuat semua baris yang sama
            ->defaultSort('tanggal_lapor', 'desc')
            ->columns([
                TextColumn::make('nomor')->label('Nomor'),
                TextColumn::make('nama_almarhum')->label('Almarhum'),
                TextColumn::make('status')->label('Tahap')->badge()->formatStateUsing(fn (StatusKasus $state) => self::tahap($state)),
                TextColumn::make('tanggal_meninggal')->label('Tanggal meninggal')->date('d M Y'),
            ])
            ->actions([ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Layanan')->schema([
                TextEntry::make('nomor')->label('Nomor'),
                TextEntry::make('nama_almarhum')->label('Almarhum'),
                TextEntry::make('status')->label('Tahap')->formatStateUsing(fn (StatusKasus $state) => self::tahap($state)),
                TextEntry::make('tanggal_meninggal')->label('Tanggal meninggal')->date('d M Y'),
                TextEntry::make('tanggal_lapor')->label('Tanggal lapor')->date('d M Y'),
                TextEntry::make('jadwal_pemakaman')->label('Jadwal pemakaman')->dateTime('d M Y H:i')->placeholder('-'),
            ])->columns(['default' => 1, 'md' => 3]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKasusSaya::route('/'),
            'view' => Pages\ViewKasusSaya::route('/{record}'),
        ];
    }
}
