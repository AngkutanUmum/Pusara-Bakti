<?php

namespace App\Filament\Resources\AnggotaResource\RelationManagers;

use App\Filament\Resources\AnggotaResource;
use App\Models\Anggota;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/** Semua orang di KK yang sama. Ubah data lengkap lewat halaman anggota masing-masing. */
class SatuKkRelationManager extends RelationManager
{
    protected static string $relationship = 'satuKk';

    protected static ?string $title = 'Isi kartu keluarga';

    protected static ?string $modelLabel = 'anggota keluarga';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255)
                ->helperText('Orangnya sudah terdaftar? Pakai "Tambah anggota terdaftar" agar tidak dobel.'),
            Select::make('jenis_kelamin')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->required(),
            Select::make('hubungan')->label('Hubungan dengan kepala keluarga')->options(AnggotaResource::opsiHubungan(false))->required(),
        ]);
    }

    /** Hasil impor menjadikan semua orang kepala KK sendiri; aksi ini memindahkan orang itu ke KK ini. */
    private function aksiTambahTerdaftar(): Action
    {
        $kkId = fn () => $this->getOwnerRecord()->kartu_keluarga_id;

        return Action::make('tambahTerdaftar')->label('Tambah anggota terdaftar')->icon('heroicon-m-magnifying-glass')
            ->modalHeading('Tambah anggota terdaftar')
            ->modalDescription('Hanya orang yang masih sendirian di KK-nya. Tagihannya ikut pindah, alamat dan wilayahnya mengikuti KK ini, dan KK lamanya dihapus.')
            ->visible(fn () => $this->canCreate())
            ->form([
                Select::make('anggota_id')->label('Cari nama')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => self::cariTerdaftar($search, $kkId()))
                    ->getOptionLabelUsing(fn ($value) => Anggota::find($value)?->nama),
                Select::make('hubungan')->label('Hubungan dengan kepala keluarga')->options(AnggotaResource::opsiHubungan(false))->required(),
            ])
            ->action(function (array $data, Action $action) {
                try {
                    $orang = $this->getOwnerRecord()->kartuKeluarga->masukkan(Anggota::findOrFail($data['anggota_id']), $data['hubungan']);
                } catch (ValidationException $e) { // mis. orang itu baru saja diberi anggota keluarga lain
                    Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title("{$orang->nama} ditambahkan ke KK ini")->send();
            });
    }

    /** @return array<int, string> Orang hidup yang sendirian di KK lain, cocok dengan nama yang dicari. */
    public static function cariTerdaftar(string $search, int $kkId): array
    {
        return Anggota::query()
            ->where('nama', 'like', '%'.trim($search).'%')
            ->whereNull('tanggal_meninggal')
            ->where('kartu_keluarga_id', '!=', $kkId)
            ->whereHas('kartuKeluarga', fn ($kk) => $kk->has('anggota', '=', 1))
            ->orderBy('nama')->limit(20)->get()
            ->mapWithKeys(fn (Anggota $a) => [$a->id => trim("{$a->nama} — ".$a->labelWilayah(), ' —')])
            ->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('hubungan')->label('Hubungan')
                    ->formatStateUsing(fn ($state) => AnggotaResource::opsiHubungan()[$state] ?? $state),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Anggota $record) => $record->meninggal() ? 'Meninggal' : AnggotaResource::opsiStatus()[$record->status_keanggotaan->value])
                    ->color(fn (string $state) => $state === 'Aktif' ? 'success' : 'gray'),
            ])
            ->headerActions([CreateAction::make(), $this->aksiTambahTerdaftar()])
            ->actions([AnggotaResource::aksiHapus(DeleteAction::make())]);
    }
}
