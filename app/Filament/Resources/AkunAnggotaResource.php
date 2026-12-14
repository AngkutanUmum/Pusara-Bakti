<?php

namespace App\Filament\Resources;

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Exceptions\AkunAnggotaException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\AkunAnggotaResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\AkunAnggota;
use App\Services\AkunAnggotaService;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pengelolaan akun panel anggota oleh pengurus. Pimpinan hanya melihat; tindakan hanya untuk bisaUbah(). */
class AkunAnggotaResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'akun_anggota';

    public static function getNavigationBadge(): ?string
    {
        return static::angkaLencana(AkunAnggota::where('status', StatusAkunAnggota::Menunggu->value)->count());
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static ?string $model = AkunAnggota::class;

    protected static ?string $slug = 'akun-anggota';

    protected static ?string $modelLabel = 'akun anggota';

    protected static ?string $pluralModelLabel = 'Akun anggota';

    protected static ?string $navigationIcon = 'heroicon-o-device-phone-mobile';

    public static function opsiStatus(): array
    {
        return [
            StatusAkunAnggota::Menunggu->value => 'Menunggu',
            StatusAkunAnggota::Aktif->value => 'Aktif',
            StatusAkunAnggota::Ditolak->value => 'Ditolak',
            StatusAkunAnggota::Diblokir->value => 'Diblokir',
        ];
    }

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

    /** Tampilkan sandi sementara sekali saja beserta tautan wa.me; sandi tidak disimpan polos di mana pun. */
    public static function kirimSandi(string $judul, array $hasil): void
    {
        Notification::make()->success()->title($judul)
            ->body("Sandi sementara: {$hasil['sandi']}\nCatat atau kirim sekarang. Sandi ini tidak akan ditampilkan lagi.")
            ->actions([NotificationAction::make('kirimWa')->label('Kirim lewat WhatsApp')->url($hasil['tautan'], shouldOpenInNewTab: true)->button()])
            ->persistent()->send();
    }

    /** Jalankan service; AkunAnggotaException menjadi notifikasi bahaya. */
    public static function jalankan(callable $aksi, string $judulGalat): mixed
    {
        abort_unless(self::bisaKelola(), 403);

        try {
            return $aksi(app(AkunAnggotaService::class), auth()->user());
        } catch (AkunAnggotaException $e) {
            Notification::make()->danger()->title($judulGalat)->body($e->getMessage())->persistent()->send();

            return null;
        }
    }

    private static function aksiStatus(string $nama, string $label, string $metode, string $warna, array $dariStatus, string $sukses): Action
    {
        return Action::make($nama)->label($label)->color($warna)->requiresConfirmation()
            ->visible(fn (AkunAnggota $record) => self::bisaKelola() && in_array($record->status, $dariStatus, true))
            ->action(function (AkunAnggota $record) use ($metode, $sukses, $label) {
                $ok = self::jalankan(function (AkunAnggotaService $svc, $user) use ($record, $metode) {
                    $svc->{$metode}($record, $user);

                    return true;
                }, "{$label} gagal");
                if ($ok) {
                    Notification::make()->success()->title($sukses)->send();
                }
            });
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::kartuHp(TabelPengurus::bawaan($table))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('anggota.kartuKeluarga.kepala'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TabelPengurus::nama('anggota.nama')->label('Nama')->searchable(),
                TextColumn::make('wilayah')->label('Wilayah')->state(fn ($record) => $record->anggota->labelWilayah()),
                // Alamat dipakai pengurus untuk memeriksa identitas pendaftar: tetap tampil, hanya disembunyikan di layar sempit.
                TextColumn::make('anggota.alamat')->label('Alamat')->placeholder('-')->wrap()->searchable()->visibleFrom('md'),
                TabelPengurus::cariNomorWa(TextColumn::make('anggota.no_wa')->label('Nomor WA')->placeholder('-')),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (StatusAkunAnggota $state) => self::opsiStatus()[$state->value])
                    ->color(fn (StatusAkunAnggota $state) => match ($state) {
                        StatusAkunAnggota::Menunggu => 'warning',
                        StatusAkunAnggota::Aktif => 'success',
                        StatusAkunAnggota::Ditolak, StatusAkunAnggota::Diblokir => 'danger',
                    }),
                TextColumn::make('minta_reset_pada')->label('Minta reset')->dateTime('j M Y H:i')->placeholder('-')->sortable(),
                TabelPengurus::sekunder(TextColumn::make('login_terakhir')->label('Masuk terakhir')->dateTime('j M Y H:i')->placeholder('-')),
                TabelPengurus::sekunder(TextColumn::make('created_at')->label('Daftar')->dateTime('j M Y H:i')->sortable()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(self::opsiStatus()),
            ])
            ->actions([
                ActionGroup::make([
                    self::aksiStatus('setujui', 'Setujui', 'setujui', 'success', [StatusAkunAnggota::Menunggu], 'Akun disetujui'),
                    self::aksiStatus('tolak', 'Tolak', 'tolak', 'danger', [StatusAkunAnggota::Menunggu], 'Pendaftaran ditolak'),
                    self::aksiStatus('aktifkanKembali', 'Aktifkan kembali', 'setujui', 'success', [StatusAkunAnggota::Ditolak, StatusAkunAnggota::Diblokir], 'Akun diaktifkan kembali'),
                    self::aksiStatus('blokir', 'Blokir', 'blokir', 'danger', [StatusAkunAnggota::Aktif, StatusAkunAnggota::Menunggu], 'Akun diblokir'),
                    Action::make('resetSandi')->label('Reset sandi')->icon('heroicon-o-key')->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Sandi sementara baru dibuat dan anggota wajib menggantinya saat masuk.')
                        ->visible(fn (AkunAnggota $record) => self::bisaKelola() && $record->status === StatusAkunAnggota::Aktif)
                        ->action(function (AkunAnggota $record) {
                            $hasil = self::jalankan(fn (AkunAnggotaService $svc, $user) => $svc->resetSandi($record, $user), 'Reset sandi gagal');
                            if ($hasil) {
                                self::kirimSandi('Sandi sementara dibuat', $hasil);
                            }
                        }),
                ])->label('Kelola')->button(), // bertuliskan kata, bukan ikon titik tiga tanpa nama
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAkunAnggota::route('/'),
        ];
    }
}
