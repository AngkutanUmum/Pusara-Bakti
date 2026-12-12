<?php

namespace App\Filament\Resources\KasusResource\RelationManagers;

use App\Enums\StatusKasus;
use App\Enums\SumberItem;
use App\Filament\Resources\KasusResource;
use App\Models\Aset;
use App\Models\Bahan;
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

    protected static ?string $title = 'Perlengkapan';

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
            ->emptyStateHeading('Belum ada perlengkapan')
            ->emptyStateDescription('Tambahkan barang dengan tombol "Tambah barang". Aset gudang dicatat dipakai saat kasus masuk status Pengiriman.')
            ->paginated(false)
            ->columns([
                TextColumn::make('nama')->label('Barang')
                    ->state(fn (KasusItem $r) => $r->namaBarang())
                    ->description(fn (KasusItem $r) => $r->adalahAset() ? 'Aset' : 'Bahan'),
                TextColumn::make('jumlah')->label('Jumlah')->numeric(),
                TextColumn::make('sumber')->label('Sumber')->badge()
                    ->formatStateUsing(fn ($state) => $state->value === 'pinjam_luar' ? 'Pinjam luar' : 'Gudang')
                    ->color(fn ($state) => $state->value === 'pinjam_luar' ? 'warning' : 'gray'),
                TextColumn::make('kekurangan')->label('Ketersediaan')->badge()->color('danger')
                    ->state(fn (KasusItem $r) => ($k = $this->kekurangan()[$r->id] ?? null) ? "Kekurangan (tersedia {$k['tersedia']})" : null),
                TextColumn::make('hasil')->label('Penilaian')
                    ->state(fn (KasusItem $r) => match (true) {
                        ! $r->sudahDinilai() => null,
                        $r->adalahAset() => "Baik {$r->jumlahBaik()} · Rusak {$r->jumlah_rusak} · Hilang {$r->jumlah_hilang}",
                        default => "Terpakai {$r->jumlah_terpakai}",
                    })->placeholder('-'),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah barang')->icon('heroicon-o-plus')->size('lg')
                    ->visible(fn () => $this->bisaUbahItem())
                    ->form([
                        Select::make('barang')->label('Barang')->required()->searchable()
                            ->options(fn () => Aset::orderBy('nama')->pluck('nama', 'id')->mapWithKeys(fn ($n, $id) => ["aset:{$id}" => "{$n} (aset)"])
                                ->merge(Bahan::where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->mapWithKeys(fn ($n, $id) => ["bahan:{$id}" => "{$n} (bahan)"]))->all()),
                        TextInput::make('jumlah')->label('Jumlah')->numeric()->integer()->minValue(1)->required(),
                        Select::make('sumber')->label('Sumber')->options(['gudang' => 'Gudang', 'pinjam_luar' => 'Pinjam luar'])->default('gudang')->required(),
                    ])
                    ->action(function (array $data) {
                        if (KasusResource::jalankan(fn () => $this->svc()->tambahItem($this->getOwnerRecord(), $data['barang'], (int) $data['jumlah'], SumberItem::from($data['sumber'])), 'Barang gagal ditambahkan')) {
                            $this->kurangCache = null;
                            Notification::make()->success()->title('Barang ditambahkan')->send();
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
                        TextInput::make('jumlah')->label('Jumlah')->numeric()->integer()->minValue(1)->required(),
                        Select::make('sumber')->label('Sumber')->options(['gudang' => 'Gudang', 'pinjam_luar' => 'Pinjam luar'])->required(),
                    ])
                    ->fillForm(fn (KasusItem $record) => ['jumlah' => $record->jumlah, 'sumber' => $record->sumber->value])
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
