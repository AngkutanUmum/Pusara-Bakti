<?php

namespace App\Filament\Resources;

use App\Enums\AkunKas;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasTransaksiResource\Pages;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Services\KasService;
use App\Services\LaporanService;
use App\Support\Rupiah;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use LogicException;

class KasTransaksiResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'uang_masuk';

    /** Satu resource kas, dua menu: daftar yang sama dengan filter jenis terpasang. */
    public static function getNavigationItems(): array
    {
        return collect(['masuk' => 'uang_masuk', 'keluar' => 'uang_keluar'])
            ->map(function (string $kunci, string $jenis) {
                $menu = __('menu_pengurus.item.'.$kunci);

                return NavigationItem::make($menu['label'])
                    ->group(__('menu_pengurus.grup.'.$menu['grup']))
                    // Tabler: move-back = uang datang, move = uang pergi.
                    ->icon($jenis === 'masuk' ? 'tabler-cash-banknote-move-back' : 'tabler-cash-banknote-move')
                    ->sort($menu['urutan'])
                    ->url(static::getUrl('index', ['tableFilters' => ['jenis' => ['value' => $jenis]]]))
                    ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteBaseName().'.*')
                        && (data_get(request()->query('tableFilters'), 'jenis.value') ?? 'masuk') === $jenis);
            })
            ->values()->all();
    }

    protected static ?string $model = KasTransaksi::class;

    protected static ?string $modelLabel = 'transaksi kas';

    protected static ?string $pluralModelLabel = 'Kas masuk dan keluar';

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    public static function form(Form $form): Form
    {
        // Baris Iuran hasil impor buku kas lama tetap bisa diubah; baris baru tidak boleh berkategori Iuran.
        $barisIuranImpor = fn (?KasTransaksi $record): bool => $record?->sumber !== null && $record->kategori?->nama === 'Iuran';
        // Baris hasil impor (mis. 'Uang Duka' buku kas lama) tetap bebas memakai kategori kasus seperti sebelumnya;
        // baris baru tidak boleh (uang duka/santunan/biaya bukan anggota dicatat dari halaman kasus).
        $barisImpor = fn (?KasTransaksi $record): bool => $record?->sumber !== null;
        $aturanArah = fn (Get $get, ?KasTransaksi $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record, $barisIuranImpor, $barisImpor) {
            $galat = app(KasService::class)->validasi(
                FormPengurus::angka($get('masuk')),
                FormPengurus::angka($get('keluar')),
                KasKategori::find($get('kas_kategori_id')),
                $record?->kode_pembayaran,
                $barisIuranImpor($record),
                $get('kasus_id') ?? $record?->kasus_id,
                $barisImpor($record),
            );
            if ($galat) {
                $fail($galat);
            }
        };

        return $form->schema([
            FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
            Select::make('kas_kategori_id')->label('Kategori')
                ->options(fn (?KasTransaksi $record) => KasKategori::orderBy('nama')
                    ->when(! $barisIuranImpor($record), fn ($q) => $q->where('nama', '!=', 'Iuran'))
                    // Uang duka boleh dari sini: dicatat lewat pembayaran kasus yang sama dengan halaman kasus.
                    ->when(! $barisImpor($record), fn ($q) => $q->whereNotIn('nama', array_diff(KasService::KATEGORI_KASUS, ['Uang Duka'])))
                    // Pemindahan antar akun hanya lewat pemindahan saldo lama, bukan transaksi biasa.
                    ->where('nama', '!=', 'Pemindahan Antar Akun')
                    // Uang duka hanya saat mencatat baru (lewat kasus); koreksi tidak bisa menjadikannya uang duka.
                    ->when($record !== null && ! $barisImpor($record), fn ($q) => $q->where('nama', '!=', 'Uang Duka'))
                    ->pluck('nama', 'id')->all())
                ->helperText('Tidak ada yang cocok? Tambahkan kategori baru dengan tombol +. Iuran dicatat lewat Catat pembayaran di menu Iuran dan tagihan; santunan dan biaya bukan anggota dari halaman kasus.')
                ->createOptionForm([
                    TextInput::make('nama')->label('Nama kategori')->required()->maxLength(100)
                        ->rule(fn () => function (string $attribute, $value, Closure $fail) {
                            if (KasKategori::cari((string) $value)) {
                                $fail('Kategori ini sudah ada. Pilih dari daftar.');
                            }
                        }),
                ])
                ->createOptionUsing(fn (array $data) => KasKategori::create(['nama' => trim($data['nama'])])->getKey())
                ->searchable()->required()->live(),
            Select::make('kasus_id')->label('Kasus')
                ->helperText('Uang duka kasus ini ditandai sudah dibayar, sama seperti tombol "Bayar uang duka" di halaman kasus.')
                ->visible(fn (Get $get) => KasKategori::find($get('kas_kategori_id'))?->nama === 'Uang Duka')
                ->hiddenOn('edit')
                ->options(fn () => Kasus::whereNotNull('almarhum_id')->where('uang_duka_nominal', '>', 0)
                    ->uangDukaBelumDibayar()
                    ->orderByDesc('tanggal_lapor')->get()
                    ->mapWithKeys(fn (Kasus $k) => [$k->id => "{$k->nomor} — {$k->nama_almarhum} (".Rupiah::format((int) $k->uang_duka_nominal).')'])->all())
                ->searchable()->required()->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    if ($k = Kasus::find($state)) {
                        $set('keluar', (int) $k->uang_duka_nominal);
                        $set('masuk', 0);
                        $set('uraian', "Uang duka {$k->nama_almarhum} ({$k->nomor})");
                    }
                }),
            Select::make('akun')->label('Akun kas')
                ->options(['bsi' => 'BSI', 'tunai' => 'Tunai'])->required(),
            TextInput::make('uraian')->label('Uraian')->required()->maxLength(255),
            FormPengurus::rupiah('masuk', 0)->label('Uang masuk')->default(0)->required()
                ->helperText('Boleh ditulis 1250000 atau 1.250.000. Isi 0 bila ini uang keluar.')
                ->rules([$aturanArah]),
            FormPengurus::rupiah('keluar', 0)->label('Uang keluar')->default(0)->required()
                // Uang duka selalu senilai nominal kasus; dikunci agar konfirmasi sama dengan yang dicatat.
                ->readOnly(fn (Get $get) => filled($get('kasus_id')))
                ->helperText('Boleh ditulis 1250000 atau 1.250.000. Isi 0 bila ini uang masuk.'),
            // Bukti hanya saat mencatat; koreksi kas tidak mengganti bukti.
            FormPengurus::bukti()->hiddenOn('edit'),
        ]);
    }

    /** @return array<string,int> saldo per akun yang ditampilkan (+ baris impor yang akunnya belum diisi) */
    private static function akunTampil(): array
    {
        return app(LaporanService::class)->saldoPerAkun(now());
    }

    public static function labelAkun(string $akun): string
    {
        return $akun === AkunKas::Bsi->value ? 'BSI' : ucfirst($akun);
    }

    public static function table(Table $table): Table
    {
        $kas = app(KasService::class);

        return TabelPengurus::bawaan($table)
            ->modifyQueryUsing(fn ($query) => $query->with('kategori'))
            ->description(fn () => 'Saldo saat ini: '.Rupiah::format($kas->saldo()).' ('
                .collect(self::akunTampil())->map(fn (int $saldo, string $akun) => self::labelAkun($akun).' '.Rupiah::format($saldo))->implode(', ').')')
            ->columns([
                TabelPengurus::tanggal('tanggal')->label('Tanggal')->sortable(),
                TextColumn::make('kategori.nama')->label('Kategori')->wrap(),
                TabelPengurus::nama('uraian')->label('Uraian')->searchable(),
                // Satu kolom bertanda: daftar dibuka per jenis (Uang masuk/keluar), dua kolom selalu menyisakan "Rp0".
                TabelPengurus::angka(TextColumn::make('jumlah')->label('Jumlah')->alignEnd())
                    ->state(fn (KasTransaksi $record) => $record->masuk > 0 ? (int) $record->masuk : -(int) $record->keluar)
                    ->formatStateUsing(fn (int $state) => ($state < 0 ? '−' : '+').Rupiah::format(abs($state)))
                    ->color(fn (int $state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('akun')->label('Akun')->badge()->placeholder('Belum diisi')
                    ->formatStateUsing(fn ($state) => strtoupper($state instanceof AkunKas ? $state->value : $state)),
                TabelPengurus::sekunder(TextColumn::make('kode_pembayaran')->label('Kode bayar')->placeholder('-')->searchable()),
                TabelPengurus::bukti(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')
                    ->options(['masuk' => 'Uang masuk', 'keluar' => 'Uang keluar'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'masuk' => $query->where('masuk', '>', 0),
                        'keluar' => $query->where('keluar', '>', 0),
                        default => $query,
                    }),
                TabelPengurus::filterTahun('tahun', 'tanggal', KasTransaksi::class, tanggal: true),
                SelectFilter::make('akun')->label('Akun')->options(['bsi' => 'BSI', 'tunai' => 'Tunai']),
                Filter::make('akun_kosong')->label('Akun belum diisi')->query(fn ($query) => $query->whereNull('akun')),
                SelectFilter::make('kas_kategori_id')->label('Kategori')
                    ->options(fn () => KasKategori::orderBy('nama')->pluck('nama', 'id')->all()),
                Filter::make('rentang_tanggal')
                    ->form([
                        DatePicker::make('dari')->label('Dari tanggal'),
                        DatePicker::make('sampai')->label('Sampai tanggal'),
                    ])
                    ->query(fn ($query, array $data) => $query
                        ->when($data['dari'] ?? null, fn ($q, $d) => $q->whereDate('tanggal', '>=', $d))
                        ->when($data['sampai'] ?? null, fn ($q, $d) => $q->whereDate('tanggal', '<=', $d))),
            ])
            ->actions([ActionGroup::make([
                Action::make('lengkapiAkun')->label('Lengkapi akun')->icon('heroicon-o-pencil-square')
                    ->visible(fn (KasTransaksi $record) => $record->akun === null && auth()->user()?->bisaKelolaKas())
                    ->form([Select::make('akun')->label('Akun kas')->options(['bsi' => 'BSI', 'tunai' => 'Tunai'])->required()])
                    ->action(fn (KasTransaksi $record, array $data) => app(KasService::class)->lengkapiAkun($record, AkunKas::from($data['akun']), auth()->user())),
                EditAction::make(),
                DeleteAction::make()->using(fn (KasTransaksi $record) => self::hapusLewatService($record)),
            ])->label('Kelola')->button()->size('sm')]) // satu tombol berlabel: tiga aksi sebaris membuat tabel terpotong di PC
            ->defaultSort('tanggal', 'desc');
    }

    /** Hapus (soft delete) lewat KasService::hapus; false (tanpa menghapus) bila butuh persetujuan atau ditolak. */
    /** Daftar kas pada menu asal baris ini (Uang masuk/keluar): tanpa filter di URL, sidebar selalu menyorot Uang masuk. */
    public static function urlDaftar(KasTransaksi $record): string
    {
        return static::getUrl('index', ['tableFilters' => ['jenis' => ['value' => $record->keluar > 0 ? 'keluar' : 'masuk']]]);
    }

    public static function hapusLewatService(KasTransaksi $record): bool
    {
        try {
            app(KasService::class)->hapus($record, auth()->user());

            return true;
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e, judul: 'Transaksi kas belum dihapus', awalan: '');
        } catch (LogicException $e) {
            Notification::make()->danger()->persistent()->title('Transaksi kas gagal dihapus')->body($e->getMessage())->send();
        }

        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKasTransaksi::route('/'),
            'create' => Pages\CreateKasTransaksi::route('/create'),
            'edit' => Pages\EditKasTransaksi::route('/{record}/edit'),
        ];
    }
}
