<?php

namespace App\Filament\Anggota\Resources;

use App\Enums\JenisPerubahan;
use App\Enums\StatusPermintaan;
use App\Filament\Anggota\Concerns\TerbatasPadaKkSendiri;
use App\Filament\Anggota\Resources\PermintaanSayaResource\Pages;
use App\Models\PermintaanPerubahan;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PermintaanSayaResource extends Resource
{
    use TerbatasPadaKkSendiri;

    protected static ?string $model = PermintaanPerubahan::class;

    protected static ?string $slug = 'permintaan';

    protected static ?string $modelLabel = 'permintaan perubahan';

    protected static ?string $pluralModelLabel = 'Permintaan perubahan';

    protected static ?string $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?int $navigationSort = 5;

    /** Hanya baca, ditambah membuat permintaan (selalu untuk anggota akun yang masuk, lihat halaman buat). */
    public static function can(string $action, ?Model $record = null): bool
    {
        return $action === 'create' || in_array($action, ['viewAny', 'view'], true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->paginated(false) // riwayat satu KK kecil; kartu layar kecil memuat semua baris yang sama
            ->columns([
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d M Y H:i'),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (JenisPerubahan $state) => $state->label()),
                TextColumn::make('catatan')->label('Catatan saya')->placeholder('-')->wrap(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (StatusPermintaan $state) => $state->label())
                    ->color(fn (StatusPermintaan $state) => match ($state) {
                        StatusPermintaan::Menunggu => 'warning',
                        StatusPermintaan::Disetujui => 'success',
                        StatusPermintaan::Ditolak => 'danger',
                    }),
                TextColumn::make('catatan_penanganan')->label('Catatan pengurus')->placeholder('-')->wrap(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPermintaanSaya::route('/'),
            'create' => Pages\CreatePermintaanSaya::route('/buat'),
        ];
    }
}
