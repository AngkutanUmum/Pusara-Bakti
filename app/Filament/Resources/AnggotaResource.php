<?php

namespace App\Filament\Resources;

use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\AnggotaResource\Pages;
use App\Filament\Resources\AnggotaResource\RelationManagers\SatuKkRelationManager;
use App\Filament\Support\TabelPengurus;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Support\NomorWa;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AnggotaResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'anggota';

    protected static ?string $model = Anggota::class;

    protected static ?string $modelLabel = 'Anggota';

    protected static ?string $pluralModelLabel = 'Anggota';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    public static function getGloballySearchableAttributes(): array
    {
        return ['nama', 'legacy_name'];
    }

    /** @return array<string, string> */
    public static function opsiHubungan(bool $denganKepala = true): array
    {
        return ($denganKepala ? ['kepala' => 'Kepala keluarga'] : []) + [
            'istri' => 'Istri',
            'suami' => 'Suami',
            'anak' => 'Anak',
            'orang_tua' => 'Orang tua',
            'lainnya' => 'Lainnya',
        ];
    }

    /** Kepala KK baru = form tambah tanpa KK dipilih, atau record yang memang kepala. */
    private static function kepala(?Anggota $record, $get): bool
    {
        return $record ? $record->isKepala() : blank($get('kartu_keluarga_id'));
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(255),
            Select::make('jenis_kelamin')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->required(),
            Select::make('kartu_keluarga_id')->label('Kartu keluarga')
                ->helperText('Kosongkan untuk membuat KK baru dengan orang ini sebagai kepala keluarga.')
                ->searchable()->live()
                ->getSearchResultsUsing(fn (string $search) => Anggota::has('kepalaDari')->with('kartuKeluarga.kepala')
                    ->where('nama', 'like', "%{$search}%")->orderBy('nama')->limit(50)->get()
                    ->mapWithKeys(fn (Anggota $k) => [$k->kartu_keluarga_id => "{$k->nama} — {$k->labelWilayah()}"])->all())
                ->getOptionLabelUsing(fn ($value) => ($k = Anggota::with('kartuKeluarga')->has('kepalaDari')->where('kartu_keluarga_id', $value)->first()) ? "{$k->nama} — {$k->labelWilayah()}" : null)
                ->visibleOn('create'),
            Select::make('hubungan')->label('Hubungan dengan kepala keluarga')
                ->options(self::opsiHubungan(false))->required()
                ->visible(fn (?Anggota $record, $get) => ! self::kepala($record, $get)),
            Select::make('status_keanggotaan')->label('Status keanggotaan')
                ->options(self::opsiStatus())
                ->default(StatusAnggota::Aktif->value)->required(),
            TextInput::make('tahun_gabung')->label('Tahun gabung')->numeric()->minValue(2000)->maxValue(2100),
            TextInput::make('legacy_name')->label('Nama lama')->maxLength(255),
            TextInput::make('no_wa')->label('Nomor WhatsApp')->tel()->maxLength(20)
                ->helperText('Contoh: 0812-3456-789; disimpan sebagai +62…')
                ->rule(fn (?Anggota $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                    if (blank($value)) {
                        return;
                    }
                    $norm = NomorWa::normalisasi($value);
                    if ($norm === null) {
                        $fail('Nomor WhatsApp tidak valid.');
                    } elseif (Anggota::where('no_wa', $norm)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Nomor WhatsApp sudah dipakai anggota lain.');
                    } elseif (AkunAnggota::nomorDipakaiAnggotaAktifLain($norm, $record?->getKey())) {
                        $fail('Nomor WhatsApp masih dipakai akun anggota aktif lain.');
                    }
                })
                ->dehydrateStateUsing(fn (?string $state) => NomorWa::normalisasi($state)),
            Section::make('Alamat')
                ->description(fn (?Anggota $record, $get) => self::kepala($record, $get) ? null : 'Kosongkan bila sama dengan kepala keluarga.')
                ->schema([
                    TextInput::make('kawasan')->label('Kawasan')->maxLength(100)
                        ->datalist(fn () => array_values(Anggota::daftarKawasan()))
                        ->helperText('Mis. Duta Indah, Sigma, Cilepuk. Pilih dari saran bila kawasannya sudah ada.')
                        ->required(fn (?Anggota $record, $get) => self::kepala($record, $get))
                        ->live(onBlur: true)
                        ->dehydrateStateUsing(fn (?string $state) => Anggota::rapikanKawasan($state)),
                    TextInput::make('rw')->label('RW')->numeric()->minValue(1)->maxValue(999),
                    TextInput::make('rt')->label('RT')->numeric()->minValue(1)->maxValue(999),
                    Textarea::make('alamat')->label('Alamat')->columnSpanFull(),
                ])->columns(3),
            Textarea::make('catatan')->label('Catatan')->columnSpanFull(),
            Select::make('status_ekonomi')->label('Status ekonomi')
                ->helperText('Ditetapkan korwil atau ketua RT sebelum ada kejadian. Yang berlaku untuk tagihan dan kasus adalah milik kepala KK.')
                ->options(['biasa' => 'Biasa', 'tidak_mampu' => 'Tidak mampu'])
                ->default(StatusEkonomi::Biasa->value)->required(),
        ]);
    }

    /** Pesan konfirmasi untuk kawasan yang belum pernah dipakai; null bila kawasan sudah terdaftar atau kosong. */
    public static function pesanKawasanBaru(?string $kawasan): ?string
    {
        $rapi = Anggota::rapikanKawasan($kawasan);
        if ($rapi === null || in_array($rapi, Anggota::daftarKawasan(), true)) {
            return null;
        }
        $mirip = Anggota::kawasanMirip($rapi);

        return "Kawasan \"{$rapi}\" belum pernah dipakai.".($mirip ? " Mungkin maksud Anda: {$mirip}?" : '').' Lanjutkan membuat kawasan baru?';
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->modifyQueryUsing(fn ($query) => $query->with('kartuKeluarga.kepala'))
            ->columns([
                TabelPengurus::nama('nama')->label('Nama')
                    ->searchable(['nama', 'legacy_name'])->sortable(),
                TextColumn::make('hubungan')->label('Hubungan')
                    ->formatStateUsing(fn ($state) => self::opsiHubungan()[$state] ?? $state),
                TabelPengurus::sekunder(TextColumn::make('kartuKeluarga.kepala.nama')->label('Kepala KK')),
                TextColumn::make('wilayah')->label('Wilayah')->state(fn (Anggota $record) => $record->labelWilayah()),
                TextColumn::make('status_keanggotaan')->label('Status')->badge()
                    ->state(fn (Anggota $record) => $record->meninggal() ? 'Meninggal' : self::opsiStatus()[$record->status_keanggotaan->value]),
                TabelPengurus::sekunder(TextColumn::make('tahun_gabung')->label('Tahun gabung')->sortable()),
                TabelPengurus::sekunder(TabelPengurus::cariNomorWa(TextColumn::make('no_wa')->label('Nomor WA')->placeholder('-'))),
                TabelPengurus::sekunder(TextColumn::make('alamat')->label('Alamat')->searchable()->limit(60)->placeholder('-')),
                TextColumn::make('status_ekonomi')->label('Status ekonomi')->badge()
                    ->formatStateUsing(fn ($state) => ($state instanceof StatusEkonomi ? $state : StatusEkonomi::tryFrom((string) $state)) === StatusEkonomi::TidakMampu ? 'Tidak mampu' : 'Biasa')
                    ->color(fn ($state) => ($state instanceof StatusEkonomi ? $state->value : $state) === 'tidak_mampu' ? 'danger' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('kawasan')->label('Kawasan')
                    ->options(fn () => Anggota::daftarKawasan())
                    // Tanggungan tanpa kawasan sendiri ikut kawasan kepalanya.
                    ->query(fn ($query, array $data) => blank($data['value']) ? $query : $query->where(fn ($q) => $q
                        ->where('kawasan', $data['value'])
                        ->orWhere(fn ($q) => $q->whereNull('kawasan')
                            ->whereHas('kartuKeluarga.kepala', fn ($k) => $k->where('kawasan', $data['value']))))),
                SelectFilter::make('status_keanggotaan')->label('Status')->options(self::opsiStatus()),
                TabelPengurus::filterTahun('tahun_gabung', 'tahun_gabung', Anggota::class, 'Tahun gabung'),
                Filter::make('tidak_mampu')->label('Tidak mampu')
                    ->query(fn ($query) => $query->where('status_ekonomi', StatusEkonomi::TidakMampu->value)),
                Filter::make('tanpa_jenis_kelamin')->label('Jenis kelamin belum diisi')
                    ->query(fn ($query) => $query->whereNull('jenis_kelamin')),
            ])
            ->actions([
                EditAction::make(),
                self::aksiHapus(DeleteAction::make()),
            ])
            ->defaultSort('nama');
    }

    /**
     * Anggota yang sudah punya riwayat (tagihan, kasus, akun, kas) dikunci foreign key database: hapus ditolak
     * dengan pesan, bukan galat 500. Kepala KK yang masih berisi orang lain ditolak; kepala tunggal terhapus
     * bersama KK-nya. Hapus massal sengaja tidak ada (gagal di tengah jalan). Tombol tabel dan halaman ubah.
     */
    public static function aksiHapus(\Filament\Actions\DeleteAction|DeleteAction $aksi): \Filament\Actions\DeleteAction|DeleteAction
    {
        return $aksi->failureNotificationTitle('Anggota ini tidak bisa dihapus karena sudah punya tagihan atau kasus. Ubah statusnya menjadi Tidak aktif.')
            ->using(function (Anggota $record, $action): bool {
                $kk = $record->kartuKeluarga;
                if ($record->isKepala() && $kk->anggota()->whereKeyNot($record->id)->exists()) {
                    $action->failureNotificationTitle('Anggota ini kepala KK yang masih berisi anggota lain, jadi tidak bisa dihapus.');

                    return false;
                }
                try {
                    return DB::transaction(function () use ($record, $kk) {
                        $kepalaTunggal = $record->isKepala();
                        if ($kepalaTunggal) {
                            $kk->update(['kepala_id' => null]);
                        }
                        $record->delete();
                        if ($kepalaTunggal) {
                            $kk->delete();
                        }

                        return true;
                    });
                } catch (QueryException $e) {
                    if ($e->getCode() !== '23000') { // 23000 = pelanggaran integritas (foreign key)
                        throw $e;
                    }

                    return false;
                }
            });
    }

    /** @return array<string, string> */
    public static function opsiStatus(): array
    {
        return [
            'aktif' => 'Aktif',
            'tidak_aktif' => 'Tidak aktif',
        ];
    }

    public static function getRelations(): array
    {
        return [SatuKkRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAnggotas::route('/'),
            'create' => Pages\CreateAnggota::route('/create'),
            'edit' => Pages\EditAnggota::route('/{record}/edit'),
        ];
    }
}
