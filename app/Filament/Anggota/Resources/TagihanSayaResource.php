<?php

namespace App\Filament\Anggota\Resources;

use App\Filament\Anggota\Concerns\TerbatasPadaKkSendiri;
use App\Filament\Anggota\Resources\TagihanSayaResource\Pages;
use App\Models\Tagihan;
use App\Support\Rupiah;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TagihanSayaResource extends Resource
{
    use TerbatasPadaKkSendiri;

    protected static ?string $model = Tagihan::class;

    protected static ?string $slug = 'tagihan';

    protected static ?string $modelLabel = 'Iuran';

    protected static ?string $pluralModelLabel = 'Iuran';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 1;

    public static function status(Tagihan $t): string
    {
        return match (true) {
            $t->diputihkan() => 'Diputihkan',
            $t->lunas() => 'Lunas',
            default => 'Belum lunas',
        };
    }

    /** Status untuk `x-anggota.kartu-status`: lunas (termasuk diputihkan), sebagian, atau belum. */
    public static function statusKartu(Tagihan $t): string
    {
        return match (true) {
            $t->lunas() => 'lunas',
            $t->terbayar() > 0 => 'sebagian',
            default => 'belum',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false) // data satu KK kecil; kartu layar kecil memuat semua baris yang sama
            ->modifyQueryUsing(fn ($query) => $query->denganTerbayar()->with('anggota'))
            ->defaultSort('tahun', 'desc')
            ->columns([
                TextColumn::make('tahun')->label('Tahun'),
                TextColumn::make('anggota.nama')->label('Atas nama'),
                TextColumn::make('nominal')->label('Tagihan')->state(fn (Tagihan $record) => Rupiah::format($record->nominal())),
                TextColumn::make('sisa')->label('Sisa')->state(fn (Tagihan $record) => Rupiah::format($record->sisa())),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Tagihan $record) => self::status($record))
                    ->color(fn (string $state) => $state === 'Belum lunas' ? 'warning' : 'success'),
            ])
            ->actions([ViewAction::make()->label('Riwayat')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Tagihan')->schema([
                TextEntry::make('tahun')->label('Tahun'),
                TextEntry::make('anggota.nama')->label('Atas nama'),
                TextEntry::make('nominal')->label('Tagihan')->state(fn (Tagihan $record) => Rupiah::format($record->nominal())),
                TextEntry::make('sisa')->label('Sisa')->state(fn (Tagihan $record) => Rupiah::format($record->sisa())),
                TextEntry::make('status')->label('Status')->state(fn (Tagihan $record) => self::status($record)),
            ])->columns(['default' => 2, 'md' => 4]),
            Section::make('Riwayat pembayaran')->schema([
                RepeatableEntry::make('kas')->label('')->schema([
                    TextEntry::make('tanggal')->label('Tanggal')->date('d M Y'),
                    TextEntry::make('masuk')->label('Jumlah')->formatStateUsing(fn ($state) => Rupiah::format((int) $state)),
                    TextEntry::make('kode_pembayaran')->label('Kode')->placeholder('-'),
                ])->columns(3)->placeholder('Belum ada pembayaran.'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTagihanSaya::route('/'),
            'view' => Pages\ViewTagihanSaya::route('/{record}'),
        ];
    }
}
