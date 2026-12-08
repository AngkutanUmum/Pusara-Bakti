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
use App\Services\KasService;
use App\Support\Rupiah;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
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

    protected static ?string $modelLabel = 'Transaksi Kas';

    protected static ?string $pluralModelLabel = 'Kas Masuk dan Keluar';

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
                $record?->pembayaran_id,
                $barisIuranImpor($record),
                $record?->kasus_id,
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
                    ->when(! $barisImpor($record), fn ($q) => $q->whereNotIn('nama', KasService::KATEGORI_KASUS))
                    ->pluck('nama', 'id')->all())
                ->helperText('Iuran anggota dicatat lewat menu Pembayaran; uang duka, santunan, dan biaya pemakaman bukan anggota dicatat dari halaman kasus.')
                ->searchable()->required()->live(),
            Select::make('akun')->label('Akun kas')
                // Lama hanya untuk baris buku kas lama yang sudah ada; transaksi baru selalu BSI/Tunai.
                ->options(fn (?KasTransaksi $record) => ['bsi' => 'BSI', 'tunai' => 'Tunai']
                    + ($record?->akun === AkunKas::Lama ? ['lama' => 'Lama (buku kas lama)'] : []))->required(),
            TextInput::make('uraian')->label('Uraian')->required()->maxLength(255),
            FormPengurus::rupiah('masuk', 0)->label('Uang masuk')->default(0)->required()
                ->helperText('Boleh ditulis 1250000 atau 1.250.000. Isi 0 bila ini uang keluar.')
                ->rules([$aturanArah]),
            FormPengurus::rupiah('keluar', 0)->label('Uang keluar')->default(0)->required()
                ->helperText('Boleh ditulis 1250000 atau 1.250.000. Isi 0 bila ini uang masuk.'),
            // Bukti hanya saat mencatat; koreksi kas tidak mengganti bukti.
            FormPengurus::bukti()->hiddenOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $kas = app(KasService::class);

        return TabelPengurus::bawaan($table)
            ->modifyQueryUsing(fn ($query) => $query->with('kategori'))
            ->description(fn () => 'Saldo saat ini: '.Rupiah::format($kas->saldo())
                .' (BSI '.Rupiah::format($kas->saldo(AkunKas::Bsi))
                .', Tunai '.Rupiah::format($kas->saldo(AkunKas::Tunai))
                .', Lama '.Rupiah::format($kas->saldo(AkunKas::Lama)).')')
            ->columns([
                TabelPengurus::tanggal('tanggal')->label('Tanggal')->sortable(),
                TextColumn::make('kategori.nama')->label('Kategori'),
                TabelPengurus::nama('uraian')->label('Uraian')->searchable(),
                TabelPengurus::rupiah('masuk')->label('Masuk'),
                TabelPengurus::rupiah('keluar')->label('Keluar'),
                TextColumn::make('akun')->label('Akun')->badge()
                    ->formatStateUsing(fn ($state) => strtoupper($state instanceof AkunKas ? $state->value : $state)),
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
                SelectFilter::make('akun')->label('Akun')
                    ->options(['bsi' => 'BSI', 'tunai' => 'Tunai', 'lama' => 'Lama']),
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
            ->actions([EditAction::make(), DeleteAction::make()->using(fn (KasTransaksi $record) => self::hapusLewatService($record))])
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
