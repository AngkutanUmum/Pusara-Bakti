<?php

namespace App\Filament\Resources;

use App\Enums\JenisPerubahan;
use App\Enums\Peran;
use App\Enums\StatusPermintaan;
use App\Exceptions\PermintaanPerubahanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\PermintaanPerubahanResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\PermintaanPerubahan;
use App\Services\PermintaanPerubahanService;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Penanganan permintaan perubahan data dari anggota. Pimpinan hanya melihat; tindakan untuk bisaUbah(). */
class PermintaanPerubahanResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'permintaan_perubahan';

    public static function getNavigationBadge(): ?string
    {
        return static::angkaLencana(PermintaanPerubahan::where('status', StatusPermintaan::Menunggu->value)->count());
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static ?string $model = PermintaanPerubahan::class;

    protected static ?string $slug = 'permintaan-perubahan';

    protected static ?string $modelLabel = 'permintaan perubahan';

    protected static ?string $pluralModelLabel = 'Permintaan perubahan';

    protected static ?string $navigationIcon = 'heroicon-o-pencil-square';

    public static function bisaKelola(): bool
    {
        return auth()->user()?->bisaUbah() ?? false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->peran instanceof Peran;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function ringkasan(PermintaanPerubahan $p): string
    {
        $d = $p->data ?? [];
        $baris = [];
        foreach (['no_wa' => 'Nomor WA', 'alamat' => 'Alamat', 'nama' => 'Nama', 'hubungan' => 'Hubungan'] as $k => $label) {
            if (filled($d[$k] ?? null)) {
                $baris[] = "{$label}: {$d[$k]}";
            }
        }
        if ($p->target) {
            array_unshift($baris, "Anggota: {$p->target->nama}");
        }

        return implode("\n", $baris) ?: '-';
    }

    private static function jalankan(callable $aksi, string $judulGalat): bool
    {
        abort_unless(self::bisaKelola(), 403);

        try {
            $aksi(app(PermintaanPerubahanService::class), auth()->user());

            return true;
        } catch (PermintaanPerubahanException $e) {
            Notification::make()->danger()->title($judulGalat)->body($e->getMessage())->persistent()->send();

            return false;
        }
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::kartuHp(TabelPengurus::bawaan($table))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['anggota.kartuKeluarga.kepala', 'target']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TabelPengurus::nama('anggota.nama')->label('Anggota')->searchable(),
                TabelPengurus::sekunder(TextColumn::make('wilayah')->label('Wilayah')->state(fn (PermintaanPerubahan $record) => $record->anggota->labelWilayah())),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (JenisPerubahan $state) => $state->label()),
                TextColumn::make('perubahan')->label('Perubahan')->state(fn (PermintaanPerubahan $record) => self::ringkasan($record))->wrap(),
                TabelPengurus::sekunder(TextColumn::make('catatan')->label('Catatan anggota')->placeholder('-')->wrap()),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (StatusPermintaan $state) => $state->label())
                    ->color(fn (StatusPermintaan $state) => match ($state) {
                        StatusPermintaan::Menunggu => 'warning',
                        StatusPermintaan::Disetujui => 'success',
                        StatusPermintaan::Ditolak => 'danger',
                    }),
                TabelPengurus::sekunder(TextColumn::make('catatan_penanganan')->label('Catatan pengurus')->placeholder('-')->wrap()),
                TextColumn::make('created_at')->label('Diajukan')->dateTime('j M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')
                    ->options(collect(StatusPermintaan::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all())
                    ->default(StatusPermintaan::Menunggu->value),
            ])
            ->actions([
                Action::make('setujui')->label('Setujui')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (PermintaanPerubahan $record) => self::bisaKelola() && $record->status === StatusPermintaan::Menunggu)
                    ->requiresConfirmation()
                    ->modalDescription(fn (PermintaanPerubahan $record) => $record->mengubahNomorLogin()
                        ? 'Nomor login anggota ikut berubah. Pastikan nomor baru benar lewat chat WhatsApp.'
                        : 'Perubahan akan langsung diterapkan.')
                    ->action(function (PermintaanPerubahan $record) {
                        $ubahLogin = $record->mengubahNomorLogin();
                        if (self::jalankan(fn (PermintaanPerubahanService $svc, $user) => $svc->setujui($record, $user), 'Permintaan tidak dapat disetujui')) {
                            $n = Notification::make()->success()->title('Permintaan disetujui');
                            if ($ubahLogin) {
                                $n->warning()->title('Disetujui: verifikasi nomor baru lewat chat')
                                    ->body('Nomor login anggota sudah berubah. Hubungi nomor baru lewat WhatsApp untuk memastikan nomornya benar.')->persistent();
                            }
                            $n->send();
                        }
                    }),
                Action::make('tolak')->label('Tolak')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (PermintaanPerubahan $record) => self::bisaKelola() && $record->status === StatusPermintaan::Menunggu)
                    ->form([Textarea::make('catatan')->label('Alasan penolakan')->required()->maxLength(1000)])
                    ->action(function (PermintaanPerubahan $record, array $data) {
                        if (self::jalankan(fn (PermintaanPerubahanService $svc, $user) => $svc->tolak($record, $user, $data['catatan']), 'Permintaan tidak dapat ditolak')) {
                            Notification::make()->success()->title('Permintaan ditolak')->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPermintaanPerubahan::route('/')];
    }
}
