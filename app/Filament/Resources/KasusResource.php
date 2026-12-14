<?php

namespace App\Filament\Resources;

use App\Enums\StatusKasus;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasusResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\User;
use App\Services\KasusService;
use App\Support\Rupiah;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Fieldset;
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

    protected static ?string $modelLabel = 'kasus';

    protected static ?string $pluralModelLabel = 'Kasus';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $recordTitleAttribute = 'nomor';

    public static function opsiJenis(): array
    {
        return ['anggota' => 'Anggota', 'bukan_anggota' => 'Bukan anggota'];
    }

    public static function jenis(Kasus $k): string
    {
        return self::opsiJenis()[$k->bukanAnggota() ? 'bukan_anggota' : 'anggota'];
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

    private static function labelAlmarhum(Anggota $a): string
    {
        return $a->isKepala() ? "{$a->nama} — {$a->labelWilayah()}" : "{$a->nama} — KK {$a->kartuKeluarga?->kepala?->nama}";
    }

    public static function form(Form $form): Form
    {
        $bukanAnggota = fn ($get) => $get('jenis_almarhum') === 'bukan_anggota';
        $anggotaTerkait = fn ($get) => $get('jenis_almarhum') === 'anggota';
        $terkunci = fn (string $operation) => $operation === 'edit';

        return $form->schema([
            Section::make('Almarhum')->schema([
                // Pilihan bantu form saja (tidak disimpan): anggota = almarhum_id terisi, bukan anggota = kosong.
                Select::make('jenis_almarhum')->label('Jenis almarhum')
                    ->options(self::opsiJenis())->required()->live()->disabled($terkunci)->dehydrated(false)
                    ->afterStateHydrated(fn ($set, ?Kasus $record) => $record ? $set('jenis_almarhum', $record->bukanAnggota() ? 'bukan_anggota' : 'anggota') : null)
                    ->afterStateUpdated(fn ($set) => $set('almarhum_id', null)),
                Select::make('almarhum_id')->label('Almarhum')
                    ->helperText('Cari nama anggota (kepala KK maupun anggota keluarga).')
                    ->searchable()->live()->disabled($terkunci)
                    ->visible($anggotaTerkait)
                    ->required($anggotaTerkait)
                    ->getSearchResultsUsing(fn (string $search) => Anggota::with('kartuKeluarga.kepala')->whereNull('tanggal_meninggal')
                        ->where('nama', 'like', "%{$search}%")->orderBy('nama')->limit(50)->get()
                        ->mapWithKeys(fn (Anggota $a) => [$a->id => self::labelAlmarhum($a)])->all())
                    ->getOptionLabelUsing(fn ($value) => ($a = Anggota::find($value)) ? self::labelAlmarhum($a) : null),
                TextInput::make('nama_almarhum')->label('Nama almarhum')
                    ->visible($bukanAnggota)->required($bukanAnggota)->maxLength(255),
                TextInput::make('alamat')->label('Alamat')
                    ->visible($bukanAnggota)->required($bukanAnggota)->maxLength(255),
                TextInput::make('kawasan')->label('Kawasan')->maxLength(100)
                    ->datalist(fn () => array_values(Anggota::daftarKawasan()))
                    ->dehydrateStateUsing(fn (?string $state) => Anggota::rapikanKawasan($state))
                    ->visible($bukanAnggota),
                TextInput::make('rw')->label('RW')->numeric()->minValue(1)->maxValue(999)->visible($bukanAnggota),
                TextInput::make('rt')->label('RT')->numeric()->minValue(1)->maxValue(999)->visible($bukanAnggota),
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
            // Kasus baru: semua barang aktif dengan isian jumlah; kosong/0 = tidak dipakai (tidak disimpan).
            Section::make('Perlengkapan')
                ->description('Isi jumlah yang disiapkan dan dibawa. Ambulans dan tandu ikut otomatis bila dicentang di asesmen.')
                ->visibleOn('create')
                // Aset dan bahan bisa bernama sama (Gayung, Ember): dipisah per kelompok, bukan akhiran di setiap label.
                ->schema(fn () => [
                    Fieldset::make('Aset (dipinjam, kembali)')->columns(['default' => 1, 'sm' => 2, 'md' => 4, 'lg' => 4])
                        ->extraAttributes(['class' => 'isian-sejajar-bawah']) // label beda panjang: kotak isian tetap sebaris
                        ->schema(Aset::orderBy('nama')->get()->map(fn (Aset $a) => TextInput::make("barang.aset_{$a->id}")->label($a->nama)
                            ->numeric()->integer()->minValue(0)->placeholder('0'))->all()),
                    Fieldset::make('Bahan (habis pakai)')->columns(['default' => 1, 'sm' => 2, 'md' => 4, 'lg' => 4])
                        ->extraAttributes(['class' => 'isian-sejajar-bawah'])
                        ->schema(Bahan::where('aktif', true)->orderBy('nama')->get()->map(fn (Bahan $b) => TextInput::make("barang.bahan_{$b->id}")
                            ->label($b->nama.($b->satuan ? " ({$b->satuan})" : ''))->numeric()->integer()->minValue(0)->placeholder('0'))->all()),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            InfoSection::make('Almarhum')->schema([
                TextEntry::make('nomor')->label('Nomor'),
                TextEntry::make('nama_almarhum')->label('Nama almarhum'),
                TextEntry::make('jenis')->label('Jenis')->state(fn (Kasus $record) => self::jenis($record)),
                TextEntry::make('wilayah')->label('Wilayah')->state(fn (Kasus $record) => $record->labelWilayah()),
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
            InfoSection::make('Nominal ditetapkan dan yang terjadi di kas')->schema([
                TextEntry::make('nominal_vs_kas')->hiddenLabel()->listWithLineBreaks()
                    ->state(fn (Kasus $record) => collect($record->nominalVsKas())->map(fn (array $n, string $nama) => "{$nama}: ditetapkan ".Rupiah::format($n['ditetapkan'])
                        .', terjadi '.Rupiah::format($n['terjadi']).', selisih '.Rupiah::format($n['selisih']))->values()->all()),
            ]),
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
        return TabelPengurus::kartuHp(TabelPengurus::bawaan($table))
            ->modifyQueryUsing(fn (Builder $query) => $query->withExists(['kasTransaksi as uang_duka_ada' => fn ($q) => $q->whereHas('kategori', fn ($k) => $k->where('nama', 'Uang Duka'))]))
            ->defaultSort('tanggal_lapor', 'desc')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->searchable()->sortable(),
                TabelPengurus::nama('nama_almarhum')->label('Almarhum')->searchable()->description(fn (Kasus $record) => self::jenis($record)),
                TabelPengurus::sekunder(TextColumn::make('wilayah')->label('Wilayah')->state(fn (Kasus $record) => $record->labelWilayah())),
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
                    ->state(fn (Kasus $record) => ! $record->bukanAnggota() && ! $record->uang_duka_ada ? 'Belum dibayar' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(self::opsiStatus()),
                SelectFilter::make('kawasan')->label('Kawasan')->options(fn () => Kasus::query()->whereNotNull('kawasan')->distinct()->orderBy('kawasan')->pluck('kawasan', 'kawasan')->all()),
                TabelPengurus::filterTahun('tahun', 'tanggal_meninggal', Kasus::class, tanggal: true),
                Filter::make('uang_duka_belum_dibayar')->label('Uang duka belum dibayar')->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('almarhum_id')
                        ->whereDoesntHave('kasTransaksi', fn ($q) => $q->whereHas('kategori', fn ($k) => $k->where('nama', 'Uang Duka')))),
                Filter::make('belum_diperbarui')->label('Belum diperbarui lebih dari 3 hari')->toggle()
                    ->query(fn (Builder $query) => $query->belumDiperbarui(3)),
                Filter::make('tidak_mampu')->label('Tidak mampu')->toggle()
                    ->query(fn (Builder $query) => $query->where('status_ekonomi', 'tidak_mampu')),
            ])
            ->actions([
                TabelPengurus::aksiDesktop(ViewAction::make()),
                TabelPengurus::aksiDesktop(EditAction::make()),
                TabelPengurus::aksiDesktop(DeleteAction::make()->failureNotification(null)->using(fn (Kasus $record) => self::hapusKasus($record))),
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
