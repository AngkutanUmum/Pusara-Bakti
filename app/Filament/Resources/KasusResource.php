<?php

namespace App\Filament\Resources;

use App\Enums\JenisAlmarhum;
use App\Enums\StatusAnggota;
use App\Enums\StatusKasus;
use App\Enums\StatusKeluarga;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasusResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Keluarga;
use App\Models\User;
use App\Services\KasusService;
use App\Support\Rupiah;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section as InfoSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class KasusResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'kasus';

    protected static ?string $model = Kasus::class;

    protected static ?string $modelLabel = 'Kasus';

    protected static ?string $pluralModelLabel = 'Kasus';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $recordTitleAttribute = 'nomor';

    public static function opsiJenis(): array
    {
        return [
            JenisAlmarhum::AnggotaUtama->value => 'Anggota utama',
            JenisAlmarhum::Keluarga->value => 'Anggota keluarga',
            JenisAlmarhum::BukanAnggota->value => 'Bukan anggota',
        ];
    }

    public static function opsiStatus(): array
    {
        return [
            'dilaporkan' => 'Dilaporkan',
            'pengurusan' => 'Pengurusan',
            'pengiriman' => 'Pengiriman',
            'dimakamkan' => 'Dimakamkan',
            'ditutup' => 'Ditutup',
        ];
    }

    /** Status berikut menurut urutan, tanpa Ditutup (penutupan lewat aksi tersendiri). */
    public static function statusBerikut(Kasus $kasus): ?StatusKasus
    {
        $berikut = StatusKasus::cases()[$kasus->status->urutan() + 1] ?? null;

        return $berikut === null || $berikut === StatusKasus::Ditutup ? null : $berikut;
    }

    public static function form(Form $form): Form
    {
        $bukanAnggota = fn ($get) => $get('jenis_almarhum') === JenisAlmarhum::BukanAnggota->value;
        $anggotaTerkait = fn ($get) => in_array($get('jenis_almarhum'), [JenisAlmarhum::AnggotaUtama->value, JenisAlmarhum::Keluarga->value], true);
        $terkunci = fn (string $operation) => $operation === 'edit';

        return $form->schema([
            Section::make('Almarhum')->schema([
                Select::make('jenis_almarhum')->label('Jenis almarhum')
                    ->options(self::opsiJenis())->required()->live()->disabled($terkunci)
                    ->afterStateUpdated(function ($set) {
                        $set('anggota_id', null);
                        $set('keluarga_id', null);
                    }),
                Select::make('anggota_id')->label('Anggota')
                    ->searchable()->live()->disabled($terkunci)
                    ->visible($anggotaTerkait)
                    ->required($anggotaTerkait)
                    ->getSearchResultsUsing(fn (string $search) => Anggota::where('status', '!=', StatusAnggota::Meninggal->value)
                        ->where('nama', 'like', "%{$search}%")->orderBy('nama')->limit(50)->pluck('nama', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => Anggota::find($value)?->nama)
                    ->afterStateUpdated(fn ($set) => $set('keluarga_id', null)),
                Select::make('keluarga_id')->label('Anggota keluarga')
                    ->visible(fn ($get) => $get('jenis_almarhum') === JenisAlmarhum::Keluarga->value)
                    ->required(fn ($get) => $get('jenis_almarhum') === JenisAlmarhum::Keluarga->value)
                    ->disabled($terkunci)
                    ->options(fn ($get) => Keluarga::where('anggota_id', $get('anggota_id'))
                        ->where('status', '!=', StatusKeluarga::Meninggal->value)->pluck('nama', 'id')->all()),
                TextInput::make('nama_almarhum')->label('Nama almarhum')
                    ->visible($bukanAnggota)->required($bukanAnggota)->maxLength(255),
                TextInput::make('alamat')->label('Alamat')
                    ->visible($bukanAnggota)->required($bukanAnggota)->maxLength(255),
                Select::make('wilayah_id')->label('Wilayah')
                    ->relationship('wilayah', 'nama')
                    ->getOptionLabelFromRecordUsing(fn ($record) => WilayahResource::labelWilayah($record))
                    ->searchable()->preload()->visible($bukanAnggota)->required($bukanAnggota),
                Select::make('jenis_kelamin')->label('Jenis kelamin')
                    ->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->required(),
                DatePicker::make('tanggal_meninggal')->label('Tanggal meninggal')->required()->maxDate(now()),
                DatePicker::make('tanggal_lapor')->label('Tanggal lapor')->default(now())->required(),
                TextInput::make('pelapor_nama')->label('Nama pelapor')->required()->maxLength(255),
                TextInput::make('pelapor_kontak')->label('Kontak pelapor')->tel()->required()->maxLength(255),
            ])->columns(2),

            Section::make('Asesmen')->schema([
                Select::make('lokasi_wafat')->label('Lokasi wafat')
                    ->options(['rumah' => 'Rumah', 'rs' => 'Rumah sakit', 'lainnya' => 'Lainnya'])->required(),
                Select::make('lokasi_pemandian')->label('Lokasi pemandian')
                    ->options(['rumah_duka' => 'Rumah duka', 'masjid' => 'Masjid', 'rs' => 'Rumah sakit', 'tidak_ada' => 'Tidak ada'])->required(),
                Select::make('makam_jenis')->label('Jenis makam')
                    ->options(['tpu_rekanan' => 'TPU rekanan', 'di_luar_tpu' => 'Di luar TPU'])->required(),
                TextInput::make('lokasi_makam')->label('Lokasi makam')->required()->maxLength(255),
                // Sakelar dikumpulkan di baris sendiri agar tidak berselang-seling dengan isian pilihan.
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Toggle::make('butuh_ambulans')->label('Butuh ambulans'),
                    Toggle::make('butuh_tandu')->label('Butuh tandu'),
                    Toggle::make('pb_memandikan')->label('Pusara Bakti memandikan')->default(true),
                    Toggle::make('pb_mengkafani')->label('Pusara Bakti mengkafani')->default(true),
                ])->columnSpanFull(),
            ])->columns(2),

            Section::make('Jadwal')->schema([
                DateTimePicker::make('jadwal_pemakaman')->label('Jadwal pemakaman'),
                Textarea::make('catatan')->label('Catatan')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            InfoSection::make('Almarhum')->schema([
                TextEntry::make('nomor')->label('Nomor'),
                TextEntry::make('nama_almarhum')->label('Nama almarhum'),
                TextEntry::make('jenis_almarhum')->label('Jenis')->formatStateUsing(fn ($state) => self::opsiJenis()[$state->value] ?? $state->value),
                TextEntry::make('wilayah.nama')->label('Wilayah')->placeholder('-'),
                TextEntry::make('alamat')->label('Alamat')->placeholder('-'),
                TextEntry::make('tanggal_meninggal')->label('Tanggal meninggal')->date('d M Y'),
                TextEntry::make('pelapor_nama')->label('Pelapor'),
                TextEntry::make('pelapor_kontak')->label('Kontak pelapor'),
                TextEntry::make('status_ekonomi')->label('Status ekonomi')
                    ->formatStateUsing(fn ($state) => $state->value === 'tidak_mampu' ? 'Tidak mampu' : 'Biasa'),
            ])->columns(['default' => 1, 'md' => 3]),
            InfoSection::make('Asesmen dan jadwal')->schema([
                TextEntry::make('lokasi_wafat')->label('Lokasi wafat')->formatStateUsing(fn ($state) => ['rumah' => 'Rumah', 'rs' => 'Rumah sakit', 'lainnya' => 'Lainnya'][$state->value]),
                TextEntry::make('makam_jenis')->label('Jenis makam')->formatStateUsing(fn ($state) => $state->value === 'tpu_rekanan' ? 'TPU rekanan' : 'Di luar TPU'),
                TextEntry::make('lokasi_makam')->label('Lokasi makam'),
                TextEntry::make('butuh_ambulans')->label('Butuh ambulans')->formatStateUsing(fn ($state) => $state ? 'Ya' : 'Tidak'),
                TextEntry::make('butuh_tandu')->label('Butuh tandu')->formatStateUsing(fn ($state) => $state ? 'Ya' : 'Tidak'),
                TextEntry::make('pb_memandikan')->label('PB memandikan')->formatStateUsing(fn ($state) => $state ? 'Ya' : 'Tidak'),
                TextEntry::make('pb_mengkafani')->label('PB mengkafani')->formatStateUsing(fn ($state) => $state ? 'Ya' : 'Tidak'),
                TextEntry::make('lokasi_pemandian')->label('Lokasi pemandian')
                    ->formatStateUsing(fn ($state) => ['rumah_duka' => 'Rumah duka', 'masjid' => 'Masjid', 'rs' => 'Rumah sakit', 'tidak_ada' => 'Tidak ada'][$state->value]),
                TextEntry::make('uang_duka_nominal')->label('Uang duka')->formatStateUsing(fn ($state) => Rupiah::format($state)),
                TextEntry::make('jadwal_pemakaman')->label('Jadwal pemakaman')->dateTime('d M Y H:i')->placeholder('-'),
                TextEntry::make('catatan')->label('Catatan')->placeholder('-'),
            ])->columns(['default' => 1, 'md' => 3]),
            InfoSection::make('Riwayat status')->schema([
                RepeatableEntry::make('statusLog')->label('')->schema([
                    TextEntry::make('waktu')->label('Waktu')->dateTime('d M Y H:i'),
                    TextEntry::make('status')->label('Status')->formatStateUsing(fn ($state) => self::opsiStatus()[$state->value] ?? $state->value),
                    TextEntry::make('user_id')->label('Oleh')->formatStateUsing(fn ($state) => User::find($state)?->name ?? '-'),
                    TextEntry::make('catatan')->label('Catatan')->placeholder('-'),
                ])->columns(['default' => 2, 'md' => 4]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('wilayah')->withExists(['kasTransaksi as uang_duka_ada' => fn ($q) => $q->whereHas('kategori', fn ($k) => $k->where('nama', 'Uang Duka'))]))
            ->defaultSort('tanggal_lapor', 'desc')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->searchable()->sortable(),
                TabelPengurus::nama('nama_almarhum')->label('Almarhum')->searchable()->description(fn (Kasus $record) => self::opsiJenis()[$record->jenis_almarhum->value]),
                TabelPengurus::sekunder(TextColumn::make('wilayah.nama')->label('Wilayah')),
                TabelPengurus::tanggal('tanggal_meninggal')->label('Tanggal')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => self::opsiStatus()[$state->value])
                    ->color(fn ($state) => match ($state) {
                        StatusKasus::Dilaporkan => 'warning',
                        StatusKasus::Pengurusan, StatusKasus::Pengiriman => 'info',
                        StatusKasus::Dimakamkan => 'success',
                        StatusKasus::Ditutup => 'gray',
                    }),
                TextColumn::make('uang_duka_penanda')->label('Uang duka')->badge()->color('danger')
                    ->state(fn (Kasus $record) => $record->jenis_almarhum !== JenisAlmarhum::BukanAnggota && ! $record->uang_duka_ada ? 'Belum dibayar' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(self::opsiStatus()),
                SelectFilter::make('wilayah_id')->label('Wilayah')->relationship('wilayah', 'nama'),
                TabelPengurus::filterTahun('tahun', 'tanggal_meninggal', Kasus::class, tanggal: true),
                Filter::make('uang_duka_belum_dibayar')->label('Uang duka belum dibayar')->toggle()
                    ->query(fn (Builder $query) => $query->where('jenis_almarhum', '!=', JenisAlmarhum::BukanAnggota->value)
                        ->whereDoesntHave('kasTransaksi', fn ($q) => $q->whereHas('kategori', fn ($k) => $k->where('nama', 'Uang Duka')))),
                Filter::make('belum_diperbarui')->label('Belum diperbarui lebih dari 3 hari')->toggle()
                    ->query(fn (Builder $query) => $query->belumDiperbarui(3)),
                Filter::make('tidak_mampu')->label('Tidak mampu')->toggle()
                    ->query(fn (Builder $query) => $query->where('status_ekonomi', 'tidak_mampu')),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()->failureNotification(null)->using(fn (Kasus $record) => self::hapusKasus($record)),
            ])
            ->recordUrl(fn (Kasus $record) => static::getUrl('view', ['record' => $record]));
    }

    /** Dipakai semua aksi hapus: lewat service, galat jadi notifikasi dan aksi dianggap gagal. */
    public static function hapusKasus(Kasus $record): bool
    {
        try {
            return app(KasusService::class)->hapus($record);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Kasus tidak bisa dihapus')->body(collect($e->errors())->flatten()->implode(' '))->persistent()->send();

            return false;
        }
    }

    /**
     * Jalankan aksi service: galat yang bisa diperbaiki pengguna (ValidationException) dan galat keadaan
     * (LogicException) jadi notifikasi bahaya yang memuat semua pesan, bukan 500. Mengembalikan true bila sukses.
     */
    public static function jalankan(callable $aksi, string $judulGalat): bool
    {
        try {
            $aksi();

            return true;
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e, judul: $judulGalat);

            return false;
        } catch (ValidationException $e) {
            $pesan = collect($e->errors())->flatten()->implode("\n");
        } catch (\LogicException|\InvalidArgumentException $e) {
            $pesan = $e->getMessage();
        }
        Notification::make()->danger()->title($judulGalat)->body($pesan)->persistent()->send();

        return false;
    }

    public static function getRelations(): array
    {
        return [
            KasusResource\RelationManagers\ItemRelationManager::class,
            KasusResource\RelationManagers\BiayaRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKasus::route('/'),
            'create' => Pages\CreateKasus::route('/create'),
            'view' => Pages\ViewKasus::route('/{record}'),
            'edit' => Pages\EditKasus::route('/{record}/edit'),
            'penutupan' => Pages\PenutupanKasus::route('/{record}/penutupan'),
        ];
    }
}
