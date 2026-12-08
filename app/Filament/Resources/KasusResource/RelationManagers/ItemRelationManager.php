<?php

namespace App\Filament\Resources\KasusResource\RelationManagers;

use App\Enums\StatusKasus;
use App\Filament\Resources\KasusResource;
use App\Models\KasusItem;
use App\Services\KasusService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ItemRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Paket & Aset';

    protected static bool $isLazy = false;

    /** Pengubahan lewat aksi sendiri yang dijaga peran; relation manager tidak dipaksa baca-saja. */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    /** Dimemo per permintaan; dikosongkan setelah setiap aksi yang mengubah paket. */
    private ?array $kurangCache = null;

    private function svc(): KasusService
    {
        return app(KasusService::class);
    }

    private function bisaUbah(): bool
    {
        return (auth()->user()?->bisaUbah() ?? false) && $this->getOwnerRecord()->status !== StatusKasus::Ditutup;
    }

    private function bisaUbahItem(): bool
    {
        return $this->bisaUbah() && ! $this->svc()->sudahBerangkat($this->getOwnerRecord());
    }

    /** @return array<int, array> item_id => baris kekurangan */
    private function kekurangan(): array
    {
        return $this->kurangCache ??= collect($this->svc()->periksaKetersediaan($this->getOwnerRecord()))->keyBy('item_id')->all();
    }

    private function segarkan(): void
    {
        $this->kurangCache = null;
        $this->getOwnerRecord()->refresh();
        $this->dispatch('kasus-diubah');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn ($query) => $query->with(['aset', 'bahan'])->orderBy('id'))
            ->description(function () {
                $kurang = collect($this->kekurangan());

                return $kurang->isEmpty() ? null : 'Kekurangan: '.$kurang->map(fn ($r) => "{$r['nama']} butuh {$r['butuh']}, tersedia {$r['tersedia']}")->implode('; ').'. Pilih "Pinjam luar" atau kurangi jumlah.';
            })
            ->emptyStateHeading('Belum ada paket')
            ->emptyStateDescription('Tekan "Siapkan paket" untuk membuat daftar perlengkapan dari paket standar.')
            ->paginated(false)
            ->columns([
                TextColumn::make('nama')->label('Item')
                    ->state(fn (KasusItem $r) => $r->jenis === 'aset' ? $r->aset?->nama : $r->bahan?->nama)
                    ->description(fn (KasusItem $r) => ucfirst(str_replace('_', ' ', $r->tahap->value)).' · '.($r->jenis === 'aset' ? 'Aset' : 'Bahan')),
                TextColumn::make('jumlah_rencana')->label('Rencana')->numeric(),
                TextColumn::make('sumber')->label('Sumber')->badge()
                    ->formatStateUsing(fn ($state) => $state->value === 'pinjam_luar' ? 'Pinjam luar' : 'Gudang')
                    ->color(fn ($state) => $state->value === 'pinjam_luar' ? 'warning' : 'gray'),
                TextColumn::make('kekurangan')->label('Ketersediaan')->badge()->color('danger')
                    ->state(fn (KasusItem $r) => ($k = $this->kekurangan()[$r->id] ?? null) ? "Kekurangan (tersedia {$k['tersedia']})" : null),
                TextColumn::make('jumlah_dibawa')->label('Dibawa')->numeric()->visible(fn () => $this->svc()->sudahBerangkat($this->getOwnerRecord())),
                TextColumn::make('hasil')->label('Hasil')
                    ->state(fn (KasusItem $r) => match (true) {
                        $r->jenis === 'aset' && $r->jumlah_baik !== null => "Baik {$r->jumlah_baik} · Rusak {$r->jumlah_rusak} · Hilang {$r->jumlah_hilang}",
                        $r->jenis === 'bahan' && $r->jumlah_terpakai !== null => "Terpakai {$r->jumlah_terpakai}",
                        default => null,
                    })->placeholder('-'),
            ])
            ->headerActions([
                Action::make('siapkanPaket')->label('Siapkan paket')->icon('heroicon-o-archive-box')->size('lg')
                    ->visible(fn () => $this->bisaUbah() && ! $this->getOwnerRecord()->items()->exists())
                    ->action(function () {
                        $n = null;
                        if (KasusResource::jalankan(function () use (&$n) {
                            $n = $this->svc()->siapkanPaket($this->getOwnerRecord());
                        }, 'Paket gagal disiapkan')) {
                            $this->kurangCache = null;
                            Notification::make()->success()->title("Paket disiapkan: {$n} item")->send();
                        }
                    }),
                Action::make('berangkat')->label('Berangkat')->icon('heroicon-o-truck')->color('success')->size('xl')
                    ->visible(fn () => $this->bisaUbahItem() && $this->getOwnerRecord()->items()->exists())
                    ->requiresConfirmation()->modalHeading('Berangkat sekarang?')
                    ->modalDescription('Aset gudang dicatat terpakai dan jumlah dibawa dikunci. Paket tidak bisa diubah lagi.')
                    ->action(function () {
                        if (KasusResource::jalankan(fn () => $this->svc()->berangkat($this->getOwnerRecord()), 'Belum bisa berangkat')) {
                            $this->segarkan();
                            Notification::make()->success()->title('Berangkat dicatat')->send();
                        }
                    }),
            ])
            ->actions([
                Action::make('pinjamLuar')->label('Pinjam luar')->icon('heroicon-o-arrow-uturn-right')->color('warning')
                    ->visible(fn (KasusItem $record) => $this->bisaUbahItem() && isset($this->kekurangan()[$record->id]))
                    ->action(function (KasusItem $record) {
                        if (KasusResource::jalankan(fn () => $this->svc()->ubahItem($record, ['sumber' => 'pinjam_luar']), 'Gagal mengubah item')) {
                            $this->kurangCache = null;
                            Notification::make()->success()->title('Item dialihkan ke pinjam luar')->send();
                        }
                    }),
                Action::make('ubah')->label('Ubah')->icon('heroicon-o-pencil-square')
                    ->visible(fn () => $this->bisaUbahItem())
                    ->form([
                        TextInput::make('jumlah_rencana')->label('Jumlah rencana')->numeric()->integer()->minValue(0)->required(),
                        Select::make('sumber')->label('Sumber')->options(['gudang' => 'Gudang', 'pinjam_luar' => 'Pinjam luar'])->required(),
                    ])
                    ->fillForm(fn (KasusItem $record) => ['jumlah_rencana' => $record->jumlah_rencana, 'sumber' => $record->sumber->value])
                    ->action(function (array $data, KasusItem $record) {
                        if (KasusResource::jalankan(fn () => $this->svc()->ubahItem($record, $data), 'Gagal mengubah item')) {
                            $this->kurangCache = null;
                            Notification::make()->success()->title('Item diubah')->send();
                        }
                    }),
                Action::make('hapus')->label('Hapus')->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn () => $this->bisaUbahItem())
                    ->requiresConfirmation()
                    ->action(function (KasusItem $record) {
                        if (KasusResource::jalankan(fn () => $this->svc()->hapusItem($record), 'Gagal menghapus item')) {
                            $this->kurangCache = null;
                            Notification::make()->success()->title('Item dihapus')->send();
                        }
                    }),
            ]);
    }
}
